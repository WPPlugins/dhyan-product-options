<?php
/**
 * REST controller for secure add-on file uploads.
 *
 * @package SmartAddOns\Core\REST\Controllers
 */

declare(strict_types=1);

namespace SmartAddOns\Core\REST\Controllers;

use SmartAddOns\Core\Addons\AddonRepository;
use SmartAddOns\Core\Core\Container;
use SmartAddOns\Core\Upload\UploadSession;
use SmartAddOns\Core\Upload\UploadStorage;
use SmartAddOns\Core\Upload\UploadTokenStore;
use SmartAddOns\Core\Upload\UploadValidator;
use SmartAddOns\Core\Utilities\Logger;
use SmartAddOns\Core\Utilities\RateLimiter;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

defined('ABSPATH') || exit;

class UploadController {

    public function __construct(private Container $container) {}

    /**
     * permission_callback of POST /upload and DELETE /upload/{token}.
     *
     * Public on purpose: shoppers, usually guests, upload their files on the
     * product page before checkout, so no capability can be required.
     * Instead the request must carry a valid `wp_rest` nonce from the page
     * (WordPress itself checks the REST nonce only for logged-in users), and
     * each IP may make 15 upload or delete calls a minute: an upload costs
     * disk I/O and file checks, so it is limited like the other public
     * routes. The callbacks then tie every file to the shopper session that
     * uploaded it; another session cannot remove it.
     */
    public function permissionShopperUpload(WP_REST_Request $request): bool|WP_Error {
        $nonce = isset($_SERVER['HTTP_X_WP_NONCE'])
            ? sanitize_text_field(wp_unslash((string) $_SERVER['HTTP_X_WP_NONCE']))
            : '';

        if (wp_verify_nonce($nonce, 'wp_rest') === false) {
            return false;
        }

        return RateLimiter::restError('file_upload', 15, 60, $request) ?? true;
    }

    public function upload(WP_REST_Request $request): WP_REST_Response {
        $field_id   = absint($request->get_param('field_id'));
        $product_id = absint($request->get_param('product_id'));
        // Never trust the client-sent session_id: it comes from page HTML that
        // caches share between guests. See UploadSession.
        $session_id = UploadSession::currentId();

        if ($field_id <= 0 || $product_id <= 0 || $session_id === '') {
            return new WP_REST_Response(['message' => __('Invalid upload request.', 'dhyan-product-options')], 422);
        }

        // Guests may only upload for a product they can see on the storefront.
        // Drafts, private (for guests), pending and trashed products get the
        // same 404 as a missing ID (see AddonsController::isProductViewable()).
        if (! AddonsController::isProductViewable($product_id)) {
            return new WP_REST_Response(['message' => __('Product not found.', 'dhyan-product-options')], 404);
        }

        $field = $this->findField($product_id, $field_id);

        if ($field === null || (string) ($field['type'] ?? '') !== 'file') {
            return new WP_REST_Response(['message' => __('Invalid upload field.', 'dhyan-product-options')], 404);
        }

        $files = $request->get_file_params();
        $file  = is_array($files['file'] ?? null) ? $files['file'] : null;

        if ($file === null) {
            return new WP_REST_Response(['message' => __('No file was uploaded.', 'dhyan-product-options')], 400);
        }

        /** @var UploadValidator $validator */
        $validator = $this->container->make(UploadValidator::class);
        $message   = $validator->validate($file, $field);

        if ($message !== null) {
            return new WP_REST_Response(['message' => $message], 422);
        }

        /** @var UploadStorage $storage */
        $storage = $this->container->make(UploadStorage::class);

        try {
            $stored = $storage->store($file);
        } catch (\RuntimeException $exception) {
            // Previously silent server-side (the customer saw a one-off error
            // response and nothing else survived it) — a recurring cause here
            // (disk full, permissions, private dir not writable) had no way
            // to surface to an admin short of customers reporting it manually.
            Logger::error(
                'File upload storage failed: ' . $exception->getMessage(),
                ['field_id' => $field_id, 'product_id' => $product_id]
            );

            return new WP_REST_Response(['message' => $exception->getMessage()], 500);
        }

        /** @var UploadTokenStore $tokens */
        $tokens = $this->container->make(UploadTokenStore::class);
        $token  = $tokens->create([
            'field_id'      => $field_id,
            'product_id'    => $product_id,
            'session_id'    => $session_id,
            'path'          => $stored['path'],
            'stored_name'   => $stored['stored_name'],
            'original_name' => $stored['original_name'],
            'mime'          => $stored['mime'],
            'size'          => $stored['size'],
            'created_at'    => time(),
            'claimed'       => false,
            'order_id'      => 0,
        ]);

        return new WP_REST_Response(
            [
                'token'         => $token,
                'filename'      => $stored['original_name'],
                'size'          => (int) $stored['size'],
                'size_formatted'=> size_format((int) $stored['size']),
            ],
            201
        );
    }

    public function delete(WP_REST_Request $request): WP_REST_Response {
        $token      = sanitize_text_field((string) $request->get_param('token'));
        $field_id   = absint($request->get_param('field_id'));
        $session_id = UploadSession::currentId();

        if ($token === '' || $field_id <= 0 || $session_id === '') {
            return new WP_REST_Response(['message' => __('Invalid delete request.', 'dhyan-product-options')], 422);
        }

        /** @var UploadTokenStore $tokens */
        $tokens = $this->container->make(UploadTokenStore::class);
        $data   = $tokens->get($token);

        if ($data === null) {
            return new WP_REST_Response(['deleted' => true], 200);
        }

        if ((int) ($data['field_id'] ?? 0) !== $field_id || (string) ($data['session_id'] ?? '') !== $session_id) {
            return new WP_REST_Response(['message' => __('Upload not found.', 'dhyan-product-options')], 404);
        }

        if (! empty($data['claimed'])) {
            return new WP_REST_Response(['message' => __('Upload cannot be removed.', 'dhyan-product-options')], 403);
        }

        /** @var UploadStorage $storage */
        $storage = $this->container->make(UploadStorage::class);
        $storage->deleteFile((string) ($data['path'] ?? ''));
        $tokens->delete($token);

        return new WP_REST_Response(['deleted' => true], 200);
    }

    /**
     * @return array<string, mixed>|null
     */
    private function findField(int $product_id, int $field_id): ?array {
        /** @var AddonRepository $repository */
        $repository = $this->container->make(AddonRepository::class);

        foreach ($repository->getForProduct($product_id) as $group) {
            foreach ($group['fields'] ?? [] as $field) {
                if (! is_array($field)) {
                    continue;
                }

                if ((int) ($field['id'] ?? 0) === $field_id) {
                    return $field;
                }
            }
        }

        return null;
    }
}
