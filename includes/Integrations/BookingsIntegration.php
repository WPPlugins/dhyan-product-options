<?php
/**
 * WooCommerce Bookings compatibility hooks.
 *
 * @package SmartAddOns\Core\Integrations
 */

declare(strict_types=1);

namespace SmartAddOns\Core\Integrations;

defined('ABSPATH') || exit;

class BookingsIntegration {

    public function register(): void {
        add_action('saue_before_render_product_addons', [$this, 'beforeRender'], 10, 1);
    }

    public function beforeRender(int $product_id): void {
        /**
         * Allow booking products to inject context before add-ons render.
         *
         * @param int $product_id
         */
        do_action('saue_bookings_before_product_addons', $product_id);
    }
}
