<?php
/**
 * Plugin Name:       Dhyan Product Options for WooCommerce
 * Plugin URI:        https://dhyansoftware.com/smart-addons/
 * Description:       Add custom product options to WooCommerce products: text, dropdowns, checkboxes, image swatches, dates and file uploads, with conditional logic, fixed or percentage prices and a live price preview on the product page.
 * Version:           1.0.0
 * Requires at least: 6.9
 * Requires PHP:      8.1
 * Author:            Dhyan Software
 * Author URI:        https://profiles.wordpress.org/dhyansoftware/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       dhyan-product-options
 * WC requires at least: 10.9
 * WC tested up to:      11.2.1
 * Requires Plugins:  woocommerce
 *
 * @package SmartAddOns\Core
 */

declare(strict_types=1);

defined('ABSPATH') || exit;

// Core constants (D-14A §5.3, §13.1). SAUE_CORE_API goes up only on a
// breaking change to the extension API (Extensions\ExtensionApi::VERSION).
// The SAUE_* constants without CORE belong to Dhyan Product Options Pro and to the
// combined 1.0.0 plugin; this plugin never defines them (Core\LegacyRuntime
// reads one of them only to recognise the combined plugin).

// A second copy of this plugin (another folder) is already loaded: stand
// aside entirely so the add-on runtime never runs twice (D-14A S4).
if (defined('SAUE_CORE_VERSION')) {
    add_action(
        'admin_notices',
        static function (): void {
            // Plugins screen only: that is where the other copy is removed.
            $screen = function_exists('get_current_screen') ? get_current_screen() : null;

            if (! current_user_can('activate_plugins') || ! $screen || $screen->id !== 'plugins') {
                return;
            }

            echo '<div class="notice notice-error"><p>'
                . esc_html__('Two copies of Dhyan Product Options are active. Only the first one runs. Deactivate and delete the other copy on the Plugins screen.', 'dhyan-product-options')
                . '</p></div>';
        }
    );
    return;
}

define('SAUE_CORE_VERSION', '1.0.0');
define('SAUE_CORE_API', 1);
define('SAUE_CORE_FILE', __FILE__);
define('SAUE_CORE_DIR', plugin_dir_path(__FILE__));
define('SAUE_CORE_URL', plugin_dir_url(__FILE__));
define('SAUE_CORE_BASE', plugin_basename(__FILE__));

if (file_exists(SAUE_CORE_DIR . 'vendor/autoload.php')) {
    require_once SAUE_CORE_DIR . 'vendor/autoload.php';
}

add_action(
    'before_woocommerce_init',
    static function (): void {
        if (! class_exists(\Automattic\WooCommerce\Utilities\FeaturesUtil::class)) {
            return;
        }

        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility(
            'custom_order_tables',
            __FILE__,
            true
        );

        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility(
            'cart_checkout_blocks',
            __FILE__,
            true
        );
    }
);

add_action(
    'plugins_loaded',
    static function (): void {
        if (! class_exists('WooCommerce')) {
            add_action(
                'admin_notices',
                static function (): void {
                    // Plugins screen only, for users who can activate
                    // WooCommerce. `Requires Plugins: woocommerce` normally
                    // prevents this state; this covers WooCommerce being
                    // removed without deactivating this plugin first.
                    $screen = function_exists('get_current_screen') ? get_current_screen() : null;

                    if (! current_user_can('activate_plugins') || ! $screen || $screen->id !== 'plugins') {
                        return;
                    }

                    echo '<div class="notice notice-error"><p>'
                        . esc_html__('Dhyan Product Options requires WooCommerce to be active.', 'dhyan-product-options')
                        . '</p></div>';
                }
            );
            return;
        }

        // The combined Dhyan Product Options 1.0.x plugin runs the whole add-on
        // runtime itself. Booting next to it would apply every add-on price
        // twice, so the core stays idle until it is replaced by Pro 2.x
        // (D-14A §6 row 8). Nothing is registered and no data is touched.
        if (\SmartAddOns\Core\Core\LegacyRuntime::detected()) {
            add_action('admin_notices', [\SmartAddOns\Core\Core\LegacyRuntime::class, 'renderPausedNotice']);
            return;
        }

        // Fires `saue_core_loaded` for extensions (Dhyan Product Options Pro).
        \SmartAddOns\Core\Core\Plugin::getInstance()->boot();
    },
    10
);

register_activation_hook(__FILE__, [\SmartAddOns\Core\Core\Installer::class, 'activate']);
register_deactivation_hook(__FILE__, [\SmartAddOns\Core\Core\Installer::class, 'deactivate']);
