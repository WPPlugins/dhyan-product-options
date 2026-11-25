<?php
/**
 * Conditional frontend asset loader.
 *
 * @package SmartAddOns\Core\Frontend
 */

declare(strict_types=1);

namespace SmartAddOns\Core\Frontend;

use SmartAddOns\Core\Addons\AddonRepository;
use SmartAddOns\Core\Appearance\AppearanceCssGenerator;
use SmartAddOns\Core\Appearance\AppearanceSettings;
use SmartAddOns\Core\Core\Container;

defined('ABSPATH') || exit;

class AssetLoader {

    public function __construct(private Container $container) {}

    /**
     * Cache-busting version for the storefront stylesheet.
     *
     * `assets/style-frontend.css` is copied into place after the webpack build,
     * so the build's version hash (which covers the script) does not change when
     * only the stylesheet changes. Browsers and page caches then keep serving
     * the old file under the same URL (D-18 finding F7 check, 2026-11-25). The
     * file's own content hash is added so any change to it changes the URL.
     *
     * @param string $base Version used for the script (build hash or plugin version).
     * @param string $file Absolute path of the stylesheet.
     */
    public static function styleVersion(string $base, string $file): string {
        $hash = is_readable($file) ? md5_file($file) : false;

        return $hash === false ? $base : $base . '-' . substr($hash, 0, 8);
    }

    public function enqueueFrontendAssets(): void {
        if (! function_exists('WC')) {
            return;
        }

        // Fallback deps if asset.php is missing; production builds must use asset.php.
        $deps       = ['wp-element', 'wp-api-fetch', 'wp-hooks', 'wp-i18n'];
        $version    = SAUE_CORE_VERSION;
        $asset_file = SAUE_CORE_DIR . 'assets/frontend.asset.php';

        if (file_exists($asset_file)) {
            /** @var array{dependencies?: list<string>, version?: string} $asset */
            $asset   = include $asset_file;
            $deps    = $asset['dependencies'] ?? $deps;
            $version = $asset['version'] ?? $version;
        }

        // Loaded site-wide so mini-cart drawer add-on rows are styled on every page.
        wp_enqueue_style(
            'saue-frontend',
            SAUE_CORE_URL . 'assets/style-frontend.css',
            [],
            self::styleVersion($version, SAUE_CORE_DIR . 'assets/style-frontend.css')
        );

        wp_add_inline_style(
            'saue-frontend',
            AppearanceCssGenerator::render(AppearanceSettings::get())
        );

        wp_style_add_data('saue-frontend', 'rtl', 'replace');

        if (! is_product()) {
            return;
        }

        $product_id = get_the_ID();

        if (! $product_id) {
            return;
        }

        $addons = $this->container->make(AddonRepository::class)->getForProduct((int) $product_id);

        if ($addons === []) {
            return;
        }

        // Do not use defer/async: this bundle depends on wp-* packages that ship
        // after-inline scripts (nonce middleware, i18n). Delaying the tree lets
        // those inlines run before `wp` exists (ReferenceError: wp is not defined).
        wp_enqueue_script(
            'saue-frontend',
            SAUE_CORE_URL . 'assets/frontend.js',
            $this->scriptDependencies($deps),
            $version,
            true
        );

        // Shopper-facing strings (validation, upload, price summary) are
        // translated from the language pack's JSON file for this handle.
        wp_set_script_translations('saue-frontend', 'dhyan-product-options');

        $product = wc_get_product((int) $product_id);

        // Dual storefront clients:
        // - Public (price-preview, analytics): raw fetch via restUrl, no X-WP-Nonce.
        // - Authenticated (upload): wp-api-fetch nonce middleware.
        // Keep apiUrl/nonce as compatibility metadata for integrators / upload auth.
        $data = [
            'productId'     => (int) $product_id,
            'addonGroups'   => $addons,
            'currency'      => get_woocommerce_currency_symbol(),
            'nonce'         => wp_create_nonce('wp_rest'),
            'apiUrl'        => rest_url('saue/v1/'),
            'restUrl'       => esc_url_raw(rest_url()),
            'sessionId'     => $this->resolveSessionId(),
            'maxUploadSize' => size_format(wp_max_upload_size()),
            'isVariable'    => $product instanceof \WC_Product && $product->is_type('variable'),
            'isBlockTheme'  => wp_is_block_theme(),
            'usesBlockCart' => $this->usesBlockCartFlow(),
        ];

        /**
         * Storefront script data (`SAUE_DATA`). Extensions add the keys their
         * storefront bundle reads (Pro: the visitor's roles, for role visibility).
         *
         * @param array<string, mixed> $data
         * @param int                  $product_id
         */
        $data = (array) apply_filters('saue_frontend_script_data', $data, (int) $product_id);

        wp_localize_script('saue-frontend', 'SAUE_DATA', $data);
    }

    /**
     * Script handles the storefront app loads after. Extensions add the
     * bundle that registers their behaviour on the app's JS hooks (D-14A S3b:
     * the Pro storefront bundle), so it runs before the app mounts whatever
     * the page's script loading or optimisation does. Applied only when the
     * app itself is enqueued.
     *
     * @param list<string> $deps Dependencies from frontend.asset.php.
     * @return list<string>
     */
    public function scriptDependencies(array $deps): array {
        /**
         * Script handles the Dhyan Product Options storefront app depends on.
         *
         * @param list<string> $deps
         */
        $deps = (array) apply_filters('saue_frontend_script_dependencies', $deps);

        return array_values(array_unique(array_filter($deps, 'is_string')));
    }

    private function resolveSessionId(): string {
        if (! function_exists('WC') || ! WC()->session) {
            return wp_generate_uuid4();
        }

        if (! WC()->session->has_session()) {
            WC()->session->set_customer_session_cookie(true);
        }

        return (string) WC()->session->get_customer_id();
    }

    private function usesBlockCartFlow(): bool {
        if (! wp_is_block_theme()) {
            return false;
        }

        return 'yes' !== get_option('woocommerce_cart_redirect_after_add');
    }
}
