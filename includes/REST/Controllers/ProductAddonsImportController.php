<?php
/**
 * REST routes of the WooCommerce Product Add-Ons importer
 * (saue/v1/importers/product-addons/scan and /run, manage_woocommerce).
 *
 * - GET  scan?part=globals            global groups, mapped; the last report.
 * - GET  scan?part=products&page=N    one page of products, mapped.
 * - POST run {part: globals, all_products: [source IDs]}
 * - POST run {part: products, page: N, set_exclude: bool}
 *
 * @package SmartAddOns\Core\REST\Controllers
 */

declare(strict_types=1);

namespace SmartAddOns\Core\REST\Controllers;

use SmartAddOns\Core\Core\Container;
use SmartAddOns\Core\Importers\ProductAddons\ProductAddonsImporter;
use WP_REST_Request;
use WP_REST_Response;

defined('ABSPATH') || exit;

class ProductAddonsImportController {

    public function __construct(private Container $container) {}

    public function scan(WP_REST_Request $request): WP_REST_Response {
        $importer = $this->importer();

        if (! $importer->isAvailable()) {
            return self::unavailable();
        }

        if (self::part($request) === 'products') {
            $result = $importer->scanProducts(self::page($request));
        } else {
            $result = $importer->scanGlobals();

            if ($result !== null) {
                $result['last_report'] = $importer->lastReport();
            }
        }

        return $result === null ? self::readFailed() : new WP_REST_Response($result, 200);
    }

    public function run(WP_REST_Request $request): WP_REST_Response {
        $importer = $this->importer();

        if (! $importer->isAvailable()) {
            return self::unavailable();
        }

        $params = (array) $request->get_json_params();

        if (self::part($request) === 'products') {
            $result = $importer->runProducts(self::page($request), ! empty($params['set_exclude']));
        } else {
            $ticked = is_array($params['all_products'] ?? null) ? array_values(array_filter(array_map('absint', $params['all_products']))) : [];
            $result = $importer->runGlobals($ticked);
        }

        return $result === null ? self::readFailed() : new WP_REST_Response($result, 200);
    }

    private function importer(): ProductAddonsImporter {
        return $this->container->make(ProductAddonsImporter::class);
    }

    private static function part(WP_REST_Request $request): string {
        return sanitize_key((string) $request->get_param('part')) === 'products' ? 'products' : 'globals';
    }

    private static function page(WP_REST_Request $request): int {
        return max(1, absint($request->get_param('page') ?? 1));
    }

    private static function unavailable(): WP_REST_Response {
        return new WP_REST_Response([
            'code'    => 'saue_pao_unavailable',
            'message' => __('To import from WooCommerce Product Add-Ons, keep it active (version 6.9.0 or newer) until the import is done.', 'dhyan-product-options'),
        ], 404);
    }

    private static function readFailed(): WP_REST_Response {
        return new WP_REST_Response([
            'code'    => 'saue_pao_read_failed',
            'message' => __('WooCommerce Product Add-Ons did not answer. Nothing was changed; try again.', 'dhyan-product-options'),
        ], 502);
    }
}
