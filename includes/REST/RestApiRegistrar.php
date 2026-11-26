<?php
/**
 * REST route registrar.
 *
 * Who may call each route (namespace saue/v1):
 *
 * - Store management (add-on groups, templates, import/export, the
 *   WooCommerce Product Add-Ons importer, appearance, product/category
 *   lookup, field types): users with `manage_woocommerce`,
 *   checked by permissionManageStore().
 * - Order file download: users who can edit shop orders or manage
 *   WooCommerce (OrderUploadController::permissionViewOrderFiles()).
 * - Storefront, public on purpose (`__return_true`): a product's add-on
 *   groups, the price preview and the add-on validation. Shoppers call them
 *   from product pages without an account. They only read data, answer only
 *   for products a visitor can view (AddonsController::isProductViewable())
 *   and the two POST routes are rate-limited per IP inside their callbacks.
 * - Shopper file upload and removal, public on purpose: guests upload their
 *   files before checkout. UploadController::permissionShopperUpload()
 *   requires a valid REST nonce and applies a rate limit; a file can only be
 *   removed by the shopper session that uploaded it.
 *
 * @package SmartAddOns\Core\REST
 */

declare(strict_types=1);

namespace SmartAddOns\Core\REST;

use SmartAddOns\Core\Core\Container;
use SmartAddOns\Core\Utilities\RateLimiter;
use SmartAddOns\Core\REST\Controllers\AppearanceController;
use SmartAddOns\Core\REST\Controllers\AddonsController;
use SmartAddOns\Core\REST\Controllers\FieldTypesController;
use SmartAddOns\Core\REST\Controllers\LookupController;
use SmartAddOns\Core\REST\Controllers\PricePreviewController;
use SmartAddOns\Core\REST\Controllers\ProductAddonsImportController;
use SmartAddOns\Core\REST\Controllers\OrderUploadController;
use SmartAddOns\Core\REST\Controllers\UploadController;
use SmartAddOns\Core\REST\Controllers\ValidateAddonsController;

defined('ABSPATH') || exit;

class RestApiRegistrar {

    public const NAMESPACE = 'saue/v1';

    public function __construct(private Container $container) {}

    /**
     * permission_callback of every store-management route: the current user
     * must be able to manage WooCommerce.
     */
    public static function permissionManageStore(): bool {
        return current_user_can('manage_woocommerce');
    }

    /**
     * Store-manager capability check as a callable, shared with extension
     * routes (Dhyan Product Options Pro).
     */
    public static function canManage(): callable {
        return static fn (): bool => self::permissionManageStore();
    }

    /**
     * Lightweight per-IP throttle for anonymous endpoints, as a permission
     * callable. Returns a WP_Error (HTTP 429) once a caller exceeds the
     * limit. Kept for extension routes (Dhyan Product Options Pro); the core's own
     * public routes apply RateLimiter::restError() in their callbacks.
     */
    public static function rateLimited(string $bucket, int $limit, int $window_seconds): callable {
        return static function ($request = null) use ($bucket, $limit, $window_seconds) {
            return RateLimiter::restError($bucket, $limit, $window_seconds, is_object($request) ? $request : null) ?? true;
        };
    }

    /**
     * Core routes. A/B test, analytics, license and AI routes are registered
     * by the Pro module (Pro\ProRestRoutes).
     */
    public function registerRoutes(): void {
        $namespace = self::NAMESPACE;

        $addons       = new AddonsController($this->container);
        $price        = new PricePreviewController($this->container);
        $lookup       = new LookupController();
        $field_types  = new FieldTypesController($this->container);
        $validate     = new ValidateAddonsController($this->container);
        $upload       = new UploadController($this->container);
        $order_upload = new OrderUploadController($this->container);
        $appearance   = new AppearanceController($this->container);
        $pao_import   = new ProductAddonsImportController($this->container);

        $id_arg = ['id' => self::idArg()];

        // ── Store management: manage_woocommerce ─────────────────────────

        register_rest_route($namespace, '/appearance', [
            ['methods' => 'GET', 'callback' => [$appearance, 'get'], 'permission_callback' => [self::class, 'permissionManageStore']],
            ['methods' => 'PUT,PATCH', 'callback' => [$appearance, 'update'], 'permission_callback' => [self::class, 'permissionManageStore']],
        ]);

        register_rest_route($namespace, '/addons', [
            ['methods' => 'GET', 'callback' => [$addons, 'index'], 'permission_callback' => [self::class, 'permissionManageStore']],
            ['methods' => 'POST', 'callback' => [$addons, 'create'], 'permission_callback' => [self::class, 'permissionManageStore']],
        ]);

        register_rest_route($namespace, '/addons/import', [
            ['methods' => 'POST', 'callback' => [$addons, 'import'], 'permission_callback' => [self::class, 'permissionManageStore']],
        ]);

        register_rest_route($namespace, '/addons/(?P<id>\d+)/export', [
            ['methods' => 'GET', 'callback' => [$addons, 'export'], 'permission_callback' => [self::class, 'permissionManageStore'], 'args' => $id_arg],
        ]);

        register_rest_route($namespace, '/addons/templates', [
            ['methods' => 'GET', 'callback' => [$addons, 'templates'], 'permission_callback' => [self::class, 'permissionManageStore']],
        ]);

        register_rest_route($namespace, '/addons/(?P<id>\d+)/template', [
            ['methods' => 'POST', 'callback' => [$addons, 'saveTemplate'], 'permission_callback' => [self::class, 'permissionManageStore'], 'args' => $id_arg],
        ]);

        register_rest_route($namespace, '/addons/templates/(?P<id>\d+)/create', [
            ['methods' => 'POST', 'callback' => [$addons, 'createFromTemplate'], 'permission_callback' => [self::class, 'permissionManageStore'], 'args' => $id_arg],
        ]);

        register_rest_route($namespace, '/addons/(?P<id>\d+)/duplicate', [
            ['methods' => 'POST', 'callback' => [$addons, 'duplicate'], 'permission_callback' => [self::class, 'permissionManageStore'], 'args' => $id_arg],
        ]);

        register_rest_route($namespace, '/addons/(?P<id>\d+)', [
            ['methods' => 'GET', 'callback' => [$addons, 'show'], 'permission_callback' => [self::class, 'permissionManageStore'], 'args' => $id_arg],
            ['methods' => 'PUT,PATCH', 'callback' => [$addons, 'update'], 'permission_callback' => [self::class, 'permissionManageStore'], 'args' => $id_arg],
            ['methods' => 'DELETE', 'callback' => [$addons, 'delete'], 'permission_callback' => [self::class, 'permissionManageStore'], 'args' => $id_arg],
        ]);

        register_rest_route($namespace, '/lookup/products', [
            ['methods' => 'GET', 'callback' => [$lookup, 'products'], 'permission_callback' => [self::class, 'permissionManageStore']],
        ]);

        register_rest_route($namespace, '/lookup/categories', [
            ['methods' => 'GET', 'callback' => [$lookup, 'categories'], 'permission_callback' => [self::class, 'permissionManageStore']],
        ]);

        register_rest_route($namespace, '/field-types', [
            ['methods' => 'GET', 'callback' => [$field_types, 'index'], 'permission_callback' => [self::class, 'permissionManageStore']],
        ]);

        // Import from WooCommerce Product Add-Ons: scan reads only; run
        // writes drafts (importer plan §4).
        $part_arg = [
            'type'              => 'string',
            'enum'              => ['globals', 'products'],
            'default'           => 'globals',
            'validate_callback' => 'rest_validate_request_arg',
        ];
        $page_arg = [
            'type'              => 'integer',
            'minimum'           => 1,
            'default'           => 1,
            'validate_callback' => 'rest_validate_request_arg',
            'sanitize_callback' => 'absint',
        ];

        register_rest_route($namespace, '/importers/product-addons/scan', [
            ['methods' => 'GET', 'callback' => [$pao_import, 'scan'], 'permission_callback' => [self::class, 'permissionManageStore'], 'args' => ['part' => $part_arg, 'page' => $page_arg]],
        ]);

        register_rest_route($namespace, '/importers/product-addons/run', [
            ['methods' => 'POST', 'callback' => [$pao_import, 'run'], 'permission_callback' => [self::class, 'permissionManageStore'], 'args' => ['part' => $part_arg, 'page' => $page_arg]],
        ]);

        // ── Order files: edit_shop_orders or manage_woocommerce ──────────

        register_rest_route(
            $namespace,
            '/orders/(?P<order_id>\d+)/items/(?P<item_id>\d+)/uploads/(?P<field_id>\d+)/download',
            [
                [
                    'methods'             => 'GET',
                    'callback'            => [$order_upload, 'download'],
                    'permission_callback' => [$order_upload, 'permissionViewOrderFiles'],
                    'args'                => [
                        'order_id' => self::idArg(),
                        'item_id'  => self::idArg(),
                        'field_id' => self::idArg(),
                    ],
                ],
            ]
        );

        // ── Storefront: public on purpose (see the class comment) ────────

        register_rest_route($namespace, '/addons/product/(?P<product_id>\d+)', [
            [
                'methods'             => 'GET',
                'callback'            => [$addons, 'forProduct'],
                // Public: read-only add-on groups of a product a visitor can view.
                'permission_callback' => '__return_true',
                'args'                => ['product_id' => self::idArg()],
            ],
        ]);

        register_rest_route($namespace, '/price-preview', [
            [
                'methods'             => 'POST',
                'callback'            => [$price, 'preview'],
                // Public: prices only, for a product a visitor can view; rate-limited in preview().
                'permission_callback' => '__return_true',
                'args'                => [
                    'product_id' => [
                        'required'          => true,
                        'type'              => 'integer',
                        'sanitize_callback' => 'absint',
                    ],
                    'quantity'   => [
                        'type'              => 'integer',
                        'default'           => 1,
                        'sanitize_callback' => 'absint',
                    ],
                    'addons'     => [
                        'type'    => 'object',
                        'default' => [],
                    ],
                ],
            ],
        ]);

        register_rest_route($namespace, '/validate-addons', [
            [
                'methods'             => 'POST',
                'callback'            => [$validate, 'validate'],
                // Public: checks a shopper's choices, stores nothing; rate-limited in validate().
                'permission_callback' => '__return_true',
                'args'                => [
                    'product_id' => [
                        'required'          => true,
                        'type'              => 'integer',
                        'sanitize_callback' => 'absint',
                    ],
                    'addons'     => [
                        'type'    => 'object',
                        'default' => [],
                    ],
                ],
            ],
        ]);

        // ── Shopper uploads: REST nonce + rate limit (see the class comment) ─

        register_rest_route($namespace, '/upload', [
            [
                'methods'             => 'POST',
                'callback'            => [$upload, 'upload'],
                'permission_callback' => [$upload, 'permissionShopperUpload'],
            ],
        ]);

        register_rest_route($namespace, '/upload/(?P<token>[a-f0-9-]+)', [
            [
                'methods'             => 'DELETE',
                'callback'            => [$upload, 'delete'],
                'permission_callback' => [$upload, 'permissionShopperUpload'],
                'args'                => [
                    'token' => [
                        'type'              => 'string',
                        'pattern'           => '^[a-f0-9-]{1,64}$',
                        'required'          => true,
                        'validate_callback' => 'rest_validate_request_arg',
                        'sanitize_callback' => 'sanitize_text_field',
                    ],
                ],
            ],
        ]);
    }

    /**
     * A positive integer ID from the route URL (the URL pattern already
     * requires digits, so it is always present).
     *
     * @return array<string, mixed>
     */
    private static function idArg(): array {
        return [
            'type'              => 'integer',
            'minimum'           => 1,
            'validate_callback' => 'rest_validate_request_arg',
            'sanitize_callback' => 'absint',
        ];
    }
}
