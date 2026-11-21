<?php
/**
 * Resolves uploaded add-on files attached to order line items.
 *
 * @package SmartAddOns\Core\Upload
 */

declare(strict_types=1);

namespace SmartAddOns\Core\Upload;

use WC_Order;
use WC_Order_Item_Product;

defined('ABSPATH') || exit;

class OrderUploadRepository {

    public function __construct(
        private UploadStorage $storage,
        private UploadTokenStore $token_store
    ) {}

    /**
     * Unlike getUpload() (used for the actual download stream, where a
     * missing file legitimately means "nothing to serve"), a missing file
     * here still needs to produce a row - silently omitting it made a
     * customer's upload disappear from the order with no trace once the
     * underlying file was gone (deleted from disk, cleaned up, or - on a
     * reset-on-a-schedule demo store - wiped), which reads to the admin as
     * "this customer never uploaded anything" when they actually did.
     *
     * @return list<array{
     *     field_id: int,
     *     label: string,
     *     original_name: string,
     *     stored_name: string,
     *     mime: string,
     *     size: int,
     *     token: string,
     *     path: string,
     *     available: bool,
     *     erased: bool
     * }>
     */
    public function getUploadsForItem(WC_Order_Item_Product $item): array {
        $uploads = [];

        foreach ($item->get_meta_data() as $meta) {
            $key = (string) ($meta->key ?? '');

            if (! str_starts_with($key, '_saue_upload_')) {
                continue;
            }

            $field_id = absint(substr($key, strlen('_saue_upload_')));

            if ($field_id <= 0) {
                continue;
            }

            $data = is_string($meta->value) ? json_decode($meta->value, true) : $meta->value;

            if (! is_array($data)) {
                continue;
            }

            $path      = $this->resolvePath($data);
            $available = $path !== '' && is_readable($path);

            $uploads[] = [
                'field_id'      => $field_id,
                'label'         => (string) ($data['label'] ?? ''),
                'original_name' => (string) ($data['original_name'] ?? ($available ? basename($path) : '')),
                'stored_name'   => (string) ($data['stored_name'] ?? ''),
                'mime'          => (string) ($data['mime'] ?? ''),
                'size'          => (int) ($data['size'] ?? ($available ? filesize($path) : 0)),
                'token'         => (string) ($data['token'] ?? ''),
                'path'          => $available ? $path : '',
                'available'     => $available,
                // Set when a personal-data erasure removed the file (PrivacyHooks).
                'erased'        => ! empty($data['erased']),
            ];
        }

        return $uploads;
    }

    public function getUpload(
        WC_Order $order,
        int $item_id,
        int $field_id
    ): ?array {
        $item = $order->get_item($item_id);

        if (! $item instanceof WC_Order_Item_Product) {
            return null;
        }

        if ((int) $order->get_id() !== (int) $item->get_order_id()) {
            return null;
        }

        $meta = $item->get_meta('_saue_upload_' . $field_id, true);

        return $this->resolveUploadMeta($meta, $field_id);
    }

    /**
     * @param mixed $meta_value
     * @return array{
     *     field_id: int,
     *     label: string,
     *     original_name: string,
     *     stored_name: string,
     *     mime: string,
     *     size: int,
     *     token: string,
     *     path: string
     * }|null
     */
    private function resolveUploadMeta(mixed $meta_value, int $field_id): ?array {
        $data = is_string($meta_value) ? json_decode($meta_value, true) : $meta_value;

        if (! is_array($data)) {
            return null;
        }

        $path = $this->resolvePath($data);

        if ($path === '' || ! is_readable($path)) {
            return null;
        }

        return [
            'field_id'      => $field_id,
            'label'         => (string) ($data['label'] ?? ''),
            'original_name' => (string) ($data['original_name'] ?? basename($path)),
            'stored_name'   => (string) ($data['stored_name'] ?? basename($path)),
            'mime'          => (string) ($data['mime'] ?? ''),
            'size'          => (int) ($data['size'] ?? filesize($path)),
            'token'         => (string) ($data['token'] ?? ''),
            'path'          => $path,
        ];
    }

    /**
     * @param array<string, mixed> $data
     */
    private function resolvePath(array $data): string {
        $stored_name = (string) ($data['stored_name'] ?? '');

        if ($stored_name !== '') {
            $path = $this->storage->resolveStoredPath($stored_name);

            if (is_readable($path)) {
                return $path;
            }
        }

        $token = (string) ($data['token'] ?? '');

        if ($token === '') {
            return '';
        }

        $token_data = $this->token_store->get($token);
        $path       = (string) ($token_data['path'] ?? '');

        if ($path !== '' && $this->storage->isPrivatePath($path) && is_readable($path)) {
            return $path;
        }

        return '';
    }
}
