<?php
/**
 * Admin order screen UI for customer file uploads.
 *
 * @package SmartAddOns\Core\Admin
 */

declare(strict_types=1);

namespace SmartAddOns\Core\Admin;

use SmartAddOns\Core\Upload\OrderUploadDownloader;
use SmartAddOns\Core\Upload\OrderUploadRepository;
use SmartAddOns\Core\Utilities\TemplateLoader;
use WC_Order_Item_Product;

defined('ABSPATH') || exit;

class OrderUploadDisplay {

    public function __construct(private OrderUploadRepository $repository) {}

    public function renderOrderItemUploads(int $item_id, $item, $product): void {
        unset($product);

        if (! $item instanceof WC_Order_Item_Product) {
            return;
        }

        $uploads = $this->repository->getUploadsForItem($item);

        if ($uploads === []) {
            return;
        }

        $order_id = (int) $item->get_order_id();

        $rows = array_map(
            function (array $upload) use ($order_id, $item_id): array {
                $field_id  = (int) ($upload['field_id'] ?? 0);
                $available = ! empty($upload['available']);
                $mime      = (string) ($upload['mime'] ?? '');

                if (! $available) {
                    return array_merge($upload, [
                        'size_label'   => '',
                        'download_url' => '',
                        'view_url'     => '',
                    ]);
                }

                $is_previewable = OrderUploadDownloader::isInlineSafe($mime);

                return array_merge($upload, [
                    'size_label'   => size_format(max(0, (int) ($upload['size'] ?? 0))),
                    'download_url' => $this->fileUrl($order_id, $item_id, $field_id, false),
                    // Empty (not just omitted) when the mime type can't be
                    // safely rendered in-browser, so the template can key
                    // its "View" link off a simple truthiness check.
                    'view_url'     => $is_previewable ? $this->fileUrl($order_id, $item_id, $field_id, true) : '',
                ]);
            },
            $uploads
        );

        TemplateLoader::render('order-uploads.php', ['uploads' => $rows]);
    }

    public function enqueueAssets(string $hook): void {
        if (! in_array($hook, ['post.php', 'woocommerce_page_wc-orders'], true)) {
            return;
        }

        $screen = function_exists('get_current_screen') ? get_current_screen() : null;

        if ($screen === null) {
            return;
        }

        $is_order_screen = $screen->id === 'shop_order'
            || $screen->id === 'woocommerce_page_wc-orders';

        if (! $is_order_screen) {
            return;
        }

        wp_enqueue_style(
            'saue-order-uploads',
            SAUE_CORE_URL . 'assets/admin-order-uploads.css',
            [],
            SAUE_CORE_VERSION
        );
    }

    private function fileUrl(int $order_id, int $item_id, int $field_id, bool $inline): string {
        $url = rest_url(
            sprintf(
                'saue/v1/orders/%1$d/items/%2$d/uploads/%3$d/download',
                $order_id,
                $item_id,
                $field_id
            )
        );

        if ($inline) {
            $url = add_query_arg('inline', '1', $url);
        }

        return wp_nonce_url($url, 'wp_rest');
    }
}
