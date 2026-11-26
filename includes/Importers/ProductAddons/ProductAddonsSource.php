<?php
/**
 * Reads WooCommerce Product Add-Ons through its own REST API v2, inside
 * WordPress, while that extension is active.
 *
 * Read-only by construction: every request this class sends is a GET to the
 * extension's routes or to the core products route (importer plan §4.2,
 * §4.5, owner decision 2). Requests run as the signed-in store manager
 * through rest_do_request(), so no keys are involved.
 *
 * Routes (verified against the extension's REST reference 2026-11-25):
 * - GET wc-product-add-ons/v2/global-add-ons: global groups (id, name,
 *   priority, restrict_to_categories, fields).
 * - GET wc/v3/products?context=edit: each product's own `addons` and
 *   `exclude_global_add_ons` (edit context leaves the global groups out).
 *
 * @package SmartAddOns\Core\Importers\ProductAddons
 */

declare(strict_types=1);

namespace SmartAddOns\Core\Importers\ProductAddons;

defined('ABSPATH') || exit;

final class ProductAddonsSource {

    /** The only HTTP method this reader ever sends. */
    public const METHOD = 'GET';

    public const GLOBAL_ROUTE = '/wc-product-add-ons/v2/global-add-ons';

    public const PRODUCTS_ROUTE = '/wc/v3/products';

    /** Products per request, driven page by page by the admin screen. */
    public const PRODUCTS_PER_PAGE = 50;

    private const GLOBALS_PER_PAGE = 100;

    /** Safety stop for a listing that ignores `page`. */
    private const MAX_GLOBAL_PAGES = 50;

    /** The extension's main file inside its folder (WooCommerce.com package name). */
    private const PLUGIN_FILE = 'woocommerce-product-addons.php';

    /** @var callable(string, string, array<string, mixed>): array{status: int, data: mixed, headers: array<string, mixed>} */
    private $dispatch;

    /** @var callable(): list<string> */
    private $routes;

    /**
     * @param (callable(string, string, array<string, mixed>): array{status: int, data: mixed, headers: array<string, mixed>})|null $dispatch
     *        Sends one request (method, route, query); defaults to rest_do_request().
     * @param (callable(): list<string>)|null $routes Registered REST routes; defaults to the REST server's list.
     */
    public function __construct(?callable $dispatch = null, ?callable $routes = null) {
        $this->dispatch = $dispatch ?? [self::class, 'dispatchInternal'];
        $this->routes   = $routes ?? [self::class, 'registeredRoutes'];
    }

    /**
     * Whether the extension (6.9.0 or newer) has registered its REST API v2.
     */
    public function isAvailable(): bool {
        $routes = ($this->routes)();

        return in_array(self::GLOBAL_ROUTE, $routes, true) && in_array(self::PRODUCTS_ROUTE, $routes, true);
    }

    /**
     * Cheap check for the admin screen (no REST server needed): is the
     * extension's plugin active? The scan confirms the REST routes.
     */
    public static function extensionActive(): bool {
        if (class_exists('WC_Product_Addons', false)) {
            return true;
        }

        $active = function_exists('get_option') ? (array) get_option('active_plugins', []) : [];

        if (function_exists('get_site_option') && function_exists('is_multisite') && is_multisite()) {
            $active = array_merge($active, array_keys((array) get_site_option('active_sitewide_plugins', [])));
        }

        foreach ($active as $plugin) {
            if (is_string($plugin) && basename($plugin) === self::PLUGIN_FILE) {
                return true;
            }
        }

        return false;
    }

    /**
     * Every global group. The listing is asked for page by page and stops on
     * a short page, on a page it has already seen (a listing that ignores
     * `page`) or at the server's X-WP-TotalPages.
     *
     * @return list<array<string, mixed>>|null Null when the extension answered with an error.
     */
    public function globalGroups(): ?array {
        $groups = [];
        $seen   = [];

        for ($page = 1; $page <= self::MAX_GLOBAL_PAGES; ++$page) {
            $response = $this->get(self::GLOBAL_ROUTE, ['per_page' => self::GLOBALS_PER_PAGE, 'page' => $page]);

            if ($response['status'] !== 200 || ! is_array($response['data'])) {
                if ($page === 1) {
                    return null;
                }

                break;
            }

            $new = 0;

            foreach ($response['data'] as $group) {
                if (! is_array($group)) {
                    continue;
                }

                $id = absint($group['id'] ?? 0);

                if ($id > 0 && isset($seen[ $id ])) {
                    continue;
                }

                $seen[ $id ] = true;
                $groups[]    = $group;
                ++$new;
            }

            $total_pages = self::headerInt($response['headers'], 'X-WP-TotalPages');

            if ($new === 0 || count($response['data']) < self::GLOBALS_PER_PAGE || ($total_pages > 0 && $page >= $total_pages)) {
                break;
            }
        }

        return $groups;
    }

    /**
     * One page of products, any status but trash, with their own add-ons.
     *
     * @return array{items: list<array<string, mixed>>, total: int, total_pages: int}|null Null on an error answer.
     */
    public function productsPage(int $page): ?array {
        $page     = max(1, $page);
        $response = $this->get(self::PRODUCTS_ROUTE, [
            'context'  => 'edit',
            'status'   => 'any',
            'per_page' => self::PRODUCTS_PER_PAGE,
            'page'     => $page,
            'orderby'  => 'id',
            'order'    => 'asc',
        ]);

        if ($response['status'] !== 200 || ! is_array($response['data'])) {
            return null;
        }

        $items = [];

        foreach ($response['data'] as $product) {
            if (is_array($product) && (string) ($product['status'] ?? '') !== 'trash') {
                $items[] = $product;
            }
        }

        $total       = self::headerInt($response['headers'], 'X-WP-Total');
        $total_pages = self::headerInt($response['headers'], 'X-WP-TotalPages');

        return [
            'items'       => $items,
            'total'       => $total > 0 ? $total : count($items),
            'total_pages' => $total_pages > 0 ? $total_pages : 1,
        ];
    }

    /**
     * @param array<string, mixed> $query
     * @return array{status: int, data: mixed, headers: array<string, mixed>}
     */
    private function get(string $route, array $query): array {
        $response = ($this->dispatch)(self::METHOD, $route, $query);

        return [
            'status'  => (int) ($response['status'] ?? 0),
            'data'    => $response['data'] ?? null,
            'headers' => is_array($response['headers'] ?? null) ? $response['headers'] : [],
        ];
    }

    /**
     * @param array<string, mixed> $headers
     */
    private static function headerInt(array $headers, string $name): int {
        foreach ($headers as $key => $value) {
            if (strcasecmp((string) $key, $name) === 0) {
                return absint(is_array($value) ? reset($value) : $value);
            }
        }

        return 0;
    }

    /**
     * @param array<string, mixed> $query
     * @return array{status: int, data: mixed, headers: array<string, mixed>}
     */
    public static function dispatchInternal(string $method, string $route, array $query): array {
        $request = new \WP_REST_Request($method, $route);
        $request->set_query_params($query);

        $response = rest_do_request($request);
        $server   = rest_get_server();

        return [
            'status'  => (int) $response->get_status(),
            'data'    => $server->response_to_data($response, false),
            'headers' => $response->get_headers(),
        ];
    }

    /**
     * @return list<string>
     */
    public static function registeredRoutes(): array {
        if (! function_exists('rest_get_server')) {
            return [];
        }

        return array_map('strval', array_keys(rest_get_server()->get_routes()));
    }
}
