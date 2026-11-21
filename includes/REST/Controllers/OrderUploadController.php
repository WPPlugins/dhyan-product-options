<?php
/**
 * REST controller for order upload downloads.
 *
 * @package SmartAddOns\Core\REST\Controllers
 */

declare(strict_types=1);

namespace SmartAddOns\Core\REST\Controllers;

use SmartAddOns\Core\Core\Container;
use SmartAddOns\Core\Upload\OrderUploadDownloader;
use SmartAddOns\Core\Upload\OrderUploadRepository;
use WP_REST_Request;

defined('ABSPATH') || exit;

class OrderUploadController {

    public function __construct(private Container $container) {}

    /**
     * permission_callback of the order file download: users who can edit
     * shop orders or manage WooCommerce.
     */
    public function permissionViewOrderFiles(WP_REST_Request $request): bool {
        unset($request);

        return current_user_can('edit_shop_orders') || current_user_can('manage_woocommerce');
    }

    public function download(WP_REST_Request $request): void {
        $order_id = absint($request->get_param('order_id'));
        $item_id  = absint($request->get_param('item_id'));
        $field_id = absint($request->get_param('field_id'));

        if ($order_id <= 0 || $item_id <= 0 || $field_id <= 0) {
            wp_die(
                esc_html__('Invalid download request.', 'dhyan-product-options'),
                esc_html__('Download error', 'dhyan-product-options'),
                ['response' => 400]
            );
        }

        $order = wc_get_order($order_id);

        if (! $order) {
            wp_die(
                esc_html__('Order not found.', 'dhyan-product-options'),
                esc_html__('Download error', 'dhyan-product-options'),
                ['response' => 404]
            );
        }

        /** @var OrderUploadRepository $repository */
        $repository = $this->container->make(OrderUploadRepository::class);
        $upload     = $repository->getUpload($order, $item_id, $field_id);

        if ($upload === null) {
            wp_die(
                esc_html__('Upload not found for this order item.', 'dhyan-product-options'),
                esc_html__('Download error', 'dhyan-product-options'),
                ['response' => 404]
            );
        }

        /** @var OrderUploadDownloader $downloader */
        $downloader = $this->container->make(OrderUploadDownloader::class);
        $downloader->stream($upload, (bool) $request->get_param('inline'));
    }
}
