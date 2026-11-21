<?php
/**
 * REST controller for add-on validation.
 *
 * @package SmartAddOns\Core\REST\Controllers
 */

declare(strict_types=1);

namespace SmartAddOns\Core\REST\Controllers;

use SmartAddOns\Core\Core\Container;
use SmartAddOns\Core\Utilities\RateLimiter;
use SmartAddOns\Core\Validation\CartValidationService;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

defined('ABSPATH') || exit;

class ValidateAddonsController {

    /** Validation calls one IP may make per RATE_WINDOW seconds. */
    public const RATE_LIMIT = 30;

    public const RATE_WINDOW = 60;

    public function __construct(private Container $container) {}

    /**
     * POST /validate-addons. The route is public (shoppers on product
     * pages), so the per-IP rate limit is applied here.
     */
    public function validate(WP_REST_Request $request): WP_REST_Response|WP_Error {
        $limited = RateLimiter::restError('validate_addons', self::RATE_LIMIT, self::RATE_WINDOW, $request);

        if ($limited !== null) {
            return $limited;
        }

        $params     = $request->get_json_params();
        $product_id = absint(is_array($params) ? ($params['product_id'] ?? 0) : 0);
        $addons     = is_array($params) ? ($params['addons'] ?? []) : [];
        $quantity   = max(1, absint(is_array($params) ? ($params['quantity'] ?? 1) : 1));

        if (! is_array($addons)) {
            $addons = [];
        }

        if ($product_id <= 0) {
            return new WP_REST_Response(['message' => __('Product ID is required.', 'dhyan-product-options')], 422);
        }

        // Same visibility rule as GET /addons/product/{id} (D-14A S6.1 F3).
        if (! AddonsController::isProductViewable($product_id)) {
            return new WP_REST_Response(['message' => __('Product not found.', 'dhyan-product-options')], 404);
        }

        $validation = $this->container->make(CartValidationService::class);
        $result     = $validation->validate(
            $product_id,
            $addons,
            0,
            $quantity,
            $validation->sanitizeContext(is_array($params) ? ($params['saue_ab'] ?? []) : [])
        );

        return new WP_REST_Response(
            [
                'valid'  => $result->isValid(),
                'errors' => $result->errors(),
            ],
            $result->isValid() ? 200 : 422
        );
    }
}
