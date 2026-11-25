<?php
/**
 * Detects the combined Dhyan Product Options 1.0.x plugin (D-14A §6 rows 8 and 11).
 *
 * The combined 1.0.x plugin (folder `smart-addons-upsell-engine`, version
 * below 2.0) runs the whole add-on runtime itself. If this core booted next
 * to it, both would apply add-on prices to the cart and the customer would
 * pay twice. While it is active the core stays idle; while it is installed
 * the core's uninstall keeps the shared `saue_*` tables.
 *
 * Dhyan Product Options Pro 2.x lives in the same folder with the same main file,
 * so the version header (or the `SAUE_VERSION` constant) tells them apart.
 *
 * @package SmartAddOns\Core\Core
 */

declare(strict_types=1);

namespace SmartAddOns\Core\Core;

defined('ABSPATH') || exit;

final class LegacyRuntime {

    /** Main file of the combined 1.0.x plugin and of Dhyan Product Options Pro. */
    public const MAIN_FILE = 'smart-addons-upsell-engine.php';

    /** First version of that folder that is Pro (needs this core). */
    public const PRO_FROM = '2.0.0';

    /**
     * Orchestrator class of every combined 1.0.x build (namespace before the
     * D-14A split). Pro 2.x and this core use other namespaces.
     */
    public const LEGACY_CLASS = 'SmartAddons\\UpsellEngine\\Core\\Plugin';

    /** Is the combined 1.0.x runtime loaded in this request? */
    public static function detected(): bool {
        return self::isLegacy(self::saueVersion(), class_exists(self::LEGACY_CLASS));
    }

    /**
     * SAUE_VERSION, set by Dhyan Product Options Pro (and by the combined
     * 1.0.x plugin), or null when neither is loaded. The admin uses it to
     * hide the "What Pro adds" information while Pro 2.x is active
     * (onboarding plan W5, 2026-11-25).
     */
    public static function saueVersion(): ?string {
        return defined('SAUE_VERSION') ? (string) constant('SAUE_VERSION') : null;
    }

    /**
     * @param string|null $saue_version       Value of SAUE_VERSION, null when undefined.
     * @param bool        $legacy_class_found Whether the 1.0.x orchestrator class can be loaded.
     */
    public static function isLegacy(?string $saue_version, bool $legacy_class_found): bool {
        if ($legacy_class_found) {
            return true;
        }

        return $saue_version !== null && self::isLegacyVersion($saue_version);
    }

    /** 1.0.0, 1.0.0-dev, 1.9.9 → true; 2.0.0-dev, 2.0.0 → false. */
    public static function isLegacyVersion(string $version): bool {
        return version_compare(self::release($version), self::PRO_FROM, '<');
    }

    /**
     * Which copies of the `smart-addons-upsell-engine.php` plugin are
     * installed (active or not), from get_plugins().
     *
     * @return array{legacy: bool, pro: bool}
     */
    public static function installed(): array {
        if (! function_exists('get_plugins') && defined('ABSPATH') && file_exists(ABSPATH . 'wp-admin/includes/plugin.php')) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }

        $plugins = function_exists('get_plugins') ? get_plugins() : [];
        $state   = self::installedFrom(is_array($plugins) ? $plugins : []);

        // A loaded legacy runtime counts as installed even if get_plugins()
        // could not see it (e.g. a must-use loader).
        $state['legacy'] = $state['legacy'] || self::detected();

        return $state;
    }

    /**
     * @param array<string, array<string, mixed>> $plugins get_plugins() result: basename => headers.
     * @return array{legacy: bool, pro: bool}
     */
    public static function installedFrom(array $plugins): array {
        $state = ['legacy' => false, 'pro' => false];

        foreach ($plugins as $basename => $headers) {
            if (basename((string) $basename) !== self::MAIN_FILE) {
                continue;
            }

            $version = is_array($headers) ? (string) ($headers['Version'] ?? '') : '';

            if ($version !== '' && ! self::isLegacyVersion($version)) {
                $state['pro'] = true;
            } else {
                // No readable version: assume the older plugin, so shared
                // data is kept rather than dropped.
                $state['legacy'] = true;
            }
        }

        return $state;
    }

    /**
     * Admin notice while the core stands aside (admin_notices callback).
     * Shown only on the Plugins screen and the Dhyan Product Options screens, to
     * users who can change plugins; it goes away once 1.0 is replaced.
     */
    public static function renderPausedNotice(): void {
        if (! current_user_can('activate_plugins') || ! self::onNoticeScreen()) {
            return;
        }

        echo '<div class="notice notice-warning"><p>'
            . esc_html__('Dhyan Product Options (free) is paused because Dhyan Product Options 1.0 is active. Your store keeps using Dhyan Product Options 1.0, so add-on prices are applied once. Update to Dhyan Product Options Pro 2.x to switch over. Nothing was changed.', 'dhyan-product-options')
            . '</p></div>';
    }

    /** The Plugins screen or a Dhyan Product Options screen (ids contain "saue"). */
    public static function onNoticeScreen(): bool {
        $screen = function_exists('get_current_screen') ? get_current_screen() : null;

        if (! is_object($screen) || ! isset($screen->id)) {
            return false;
        }

        $id = (string) $screen->id;

        return $id === 'plugins' || str_contains($id, 'saue');
    }

    /** 1.0.0-dev → 1.0.0, so development builds compare as their release. */
    private static function release(string $version): string {
        return (string) preg_replace('/-dev$/', '', trim($version));
    }
}
