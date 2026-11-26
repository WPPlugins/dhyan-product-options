<?php
/**
 * Activation, deactivation, and uninstall routines.
 *
 * @package SmartAddOns\Core\Core
 */

declare(strict_types=1);

namespace SmartAddOns\Core\Core;

use SmartAddOns\Core\Database\Migration;
use SmartAddOns\Core\Upload\UploadCleanup;
use SmartAddOns\Core\Upload\UploadStorage;

defined('ABSPATH') || exit;

class Installer {

    public static function activate(): void {
        if (! class_exists('WooCommerce')) {
            deactivate_plugins(SAUE_CORE_BASE);
            wp_die(
                esc_html__('Dhyan Product Options requires WooCommerce to be active.', 'dhyan-product-options'),
                esc_html__('Plugin Activation Error', 'dhyan-product-options'),
                ['back_link' => true]
            );
        }

        self::ensureAutoloader();

        // Next to the combined 1.0.x plugin the core stays idle and leaves
        // the shared tables to that plugin (D-14A §6 row 8). The migration
        // runs on the first boot after the combined plugin is replaced.
        if (LegacyRuntime::detected()) {
            return;
        }

        $migration = new Migration(new \SmartAddOns\Core\Database\QueryBuilder());
        $migration->run();

        add_option('saue_version', SAUE_CORE_VERSION);
        add_option('saue_db_version', Migration::VERSION);

        (new UploadStorage())->ensurePrivateDirectory();
    }

    /**
     * Stops the daily upload cleanup (scheduled again on the next boot). The
     * licence heartbeat cron is the Pro module's (Pro\Lifecycle::deactivate()).
     */
    public static function deactivate(): void {
        UploadCleanup::unschedule();
    }

    /**
     * Drops the add-on tables and options, only when the merchant asked for
     * it. Licence state is cleared by Pro\Lifecycle::uninstall() first.
     *
     * Owner decision A (D-14A S4, 2026-10-18): while the combined 1.0.x
     * plugin is installed it uses the same tables, so nothing is dropped.
     * The empty licence table is dropped only when Pro is not installed
     * (Pro uninstall drops it otherwise).
     */
    public static function uninstall(): void {
        UploadCleanup::unschedule();

        $remove_data = (bool) get_option('saue_remove_data_on_uninstall', false);

        if (! $remove_data) {
            return;
        }

        $installed = LegacyRuntime::installed();

        if ($installed['legacy']) {
            return;
        }

        global $wpdb;

        if (! $installed['pro']) {
            self::dropLicenceTableIfEmpty();
        }

        $tables = [
            $wpdb->prefix . 'saue_addon_groups',
            $wpdb->prefix . 'saue_addon_fields',
            $wpdb->prefix . 'saue_pricing_rules',
            $wpdb->prefix . 'saue_conditions',
            $wpdb->prefix . 'saue_condition_rules',
            $wpdb->prefix . 'saue_assignments',
            $wpdb->prefix . 'saue_analytics_events',
            $wpdb->prefix . 'saue_analytics_daily',
        ];

        foreach ($tables as $table) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- uninstall with "remove data" on drops the plugin's own tables.
            $wpdb->query($wpdb->prepare('DROP TABLE IF EXISTS %i', $table));
        }

        delete_option('saue_version');
        delete_option('saue_db_version');
        delete_option('saue_wpml_strings_registered');
        // WooCommerce Product Add-Ons importer: what it created, last report.
        delete_option('saue_pao_import_map');
        delete_option('saue_pao_import_report');
        delete_option('saue_remove_data_on_uninstall');
    }

    /**
     * The core migration creates `saue_license` (the core owns all schema,
     * D-14A §5.2) but only Pro writes to it. A table with rows is kept.
     */
    private static function dropLicenceTableIfEmpty(): void {
        global $wpdb;

        $table = $wpdb->prefix . 'saue_license';

        // Uninstall only, once (no cache): the plugin's own licence table.
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) !== $table) {
            return;
        }

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        if ((int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM %i', $table)) === 0) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- drops the plugin's own empty table on uninstall.
            $wpdb->query($wpdb->prepare('DROP TABLE IF EXISTS %i', $table));
        }
    }

    private static function ensureAutoloader(): void {
        if (file_exists(SAUE_CORE_DIR . 'vendor/autoload.php')) {
            require_once SAUE_CORE_DIR . 'vendor/autoload.php';
        }
    }
}
