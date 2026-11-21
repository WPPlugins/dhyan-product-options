<?php
/**
 * Price preview REST controller.
 *
 * @package SmartAddOns\Core\REST\Controllers
 */

declare(strict_types=1);

namespace SmartAddOns\Core\REST\Controllers;

use SmartAddOns\Core\Addons\AddonRepository;
use SmartAddOns\Core\Core\Container;
use SmartAddOns\Core\Rules\RuleEngine;
use SmartAddOns\Core\Utilities\RateLimiter;
use SmartAddOns\Core\WooCommerce\PriceCalculator;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

defined('ABSPATH') || exit;

class PricePreviewController {

    /** Price previews one IP may request per RATE_WINDOW seconds. */
    public const RATE_LIMIT = 60;

    public const RATE_WINDOW = 60;

    public function __construct(private Container $container) {}

    /**
     * POST /price-preview. The route is public (shoppers on product pages),
     * so the per-IP rate limit is applied here.
     */
    public function preview(WP_REST_Request $request): WP_REST_Response|WP_Error {
        $limited = RateLimiter::restError('price_preview', self::RATE_LIMIT, self::RATE_WINDOW, $request);

        if ($limited !== null) {
            return $limited;
        }

        $params = $request->get_json_params();

        if (! is_array($params) || $params === []) {
            $params = $request->get_params();
        }

        // Never trust client-reported money fields — server recomputes all pricing.
        unset(
            $params['total'],
            $params['addons_total'],
            $params['base_price'],
            $params['subtotal'],
            $params['price']
        );

        $product_id   = absint($params['product_id'] ?? 0);
        $variation_id = absint($params['variation_id'] ?? 0);
        $quantity     = max(1, absint($params['quantity'] ?? 1));
        $addons       = $params['addons'] ?? [];

        if (! is_array($addons)) {
            $addons = [];
        }

        // Same visibility rule as GET /addons/product/{id}: drafts, private
        // products a visitor cannot read, and variations of another product
        // answer like a missing product (D-14A S6.1 F3).
        if (! AddonsController::isProductViewable($product_id)
            || ($variation_id > 0 && ! AddonsController::isVariationOfViewableProduct($variation_id, $product_id))) {
            return new WP_REST_Response(['message' => __('Product not found.', 'dhyan-product-options')], 404);
        }

        $lookup_id = $variation_id > 0 ? $variation_id : $product_id;
        $product   = wc_get_product($lookup_id);

        if (! $product) {
            return new WP_REST_Response(['message' => __('Product not found.', 'dhyan-product-options')], 404);
        }

        $groups = $this->container->make(AddonRepository::class)->getForProduct($product_id);
        $rule_engine = $this->container->make(RuleEngine::class);
        $visible_groups = $rule_engine->filterVisibleGroups($groups, $addons);
        $all_fields_by_id = $rule_engine->indexFields($groups);
        $fields = [];

        foreach ($visible_groups as $group) {
            foreach ($group['fields'] ?? [] as $field) {
                $fields[] = $field;
            }
        }

        $filtered_addons = [];

        foreach ($addons as $field_id => $value) {
            $id = (int) $field_id;

            if ($id <= 0 || ! isset($all_fields_by_id[ $id ])) {
                continue;
            }

            if ($rule_engine->shouldShowField($all_fields_by_id[ $id ], $addons, $all_fields_by_id)) {
                $filtered_addons[ $id ] = $value;
            }
        }

        $result = $this->container->make(PriceCalculator::class)->calculate(
            [
                'price'  => (float) $product->get_price(),
                'fields' => $fields,
            ],
            $filtered_addons,
            $quantity
        );

        return new WP_REST_Response($result, 200);
    }
}
