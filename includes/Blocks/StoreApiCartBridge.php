<?php
/**
 * Passes add-on selections through WooCommerce Store API add-to-cart requests.
 *
 * @package SmartAddOns\Core\Blocks
 */

declare(strict_types=1);

namespace SmartAddOns\Core\Blocks;

use Automattic\WooCommerce\StoreApi\Exceptions\RouteException;
use SmartAddOns\Core\Validation\CartValidationService;
use WP_REST_Request;

defined('ABSPATH') || exit;

class StoreApiCartBridge {

    public function __construct(private CartValidationService $cart_validation) {}

    public function register(): void {
        add_filter('woocommerce_store_api_add_to_cart_data', [$this, 'attachAddonData'], 10, 2);
    }

    /**
     * @param array<string, mixed> $add_to_cart_data
     * @return array<string, mixed>
     */
    public function attachAddonData(array $add_to_cart_data, WP_REST_Request $request): array {
        $addons         = $request->get_param('saue_addons');
        $ab_assignments = $this->cart_validation->sanitizeContext($request->get_param('saue_ab'));
        $has_addons     = is_array($addons) && $addons !== [];
        $lookup_id   = absint($add_to_cart_data['id'] ?? 0);
        $product     = wc_get_product($lookup_id);
        $product_id  = $lookup_id;
        $variation_id = 0;

        if ($product instanceof \WC_Product_Variation) {
            $variation_id = $lookup_id;
            $product_id   = (int) $product->get_parent_id();
        }

        if (! $has_addons) {
            // Variant shown, no add-on chosen: still attribute the order.
            $tagged = $product_id > 0
                ? $this->cart_validation->abAssignments($product_id, $ab_assignments)
                : [];

            if ($tagged !== []) {
                $add_to_cart_data['cart_item_data']['saue_ab'] = $tagged;
            }

            return $add_to_cart_data;
        }

        if ($product_id <= 0) {
            throw new RouteException(
                'saue_invalid_product',
                esc_html__('Invalid product for add-on selections.', 'dhyan-product-options'),
                400
            );
        }

        $quantity = max(1, absint($request->get_param('quantity')));
        $result   = $this->cart_validation->validate($product_id, $addons, $variation_id, $quantity, $ab_assignments);

        if (! $result->isValid()) {
            $message = implode(' ', array_map('strval', $result->errors()));

            throw new RouteException(
                'saue_invalid_addons',
                esc_html($message !== '' ? $message : __('Add-on validation failed.', 'dhyan-product-options')),
                400
            );
        }

        $add_to_cart_data['cart_item_data']['saue_addons'] = $this->cart_validation->sanitizeSubmission(
            $product_id,
            $addons,
            $ab_assignments
        );

        $tagged = $this->cart_validation->abAssignments($product_id, $ab_assignments, $addons);

        if ($tagged !== []) {
            $add_to_cart_data['cart_item_data']['saue_ab'] = $tagged;
        }

        return $add_to_cart_data;
    }
}
