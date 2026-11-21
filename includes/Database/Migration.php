<?php
/**
 * Database migration runner.
 *
 * @package SmartAddOns\Core\Database
 */

declare(strict_types=1);

namespace SmartAddOns\Core\Database;

defined('ABSPATH') || exit;

class Migration {

    public const VERSION = '1.4.0';

    public function __construct(private QueryBuilder $db) {}

    public function run(): void {
        // Cheap up front: an options read (autoloaded, served from WP's own
        // in-memory alloptions cache) instead of unconditionally pulling in
        // wp-admin/includes/upgrade.php on every single request. This method
        // used to run on every page load - including the storefront, cart,
        // and checkout - via Plugin::boot() on plugins_loaded, which is not
        // gated to is_admin(). Checking the version first means the real
        // work (and the require_once) only happens on the handful of
        // requests that land right after a version bump, not every one.
        $current = get_option('saue_db_version', '0.0.0');

        if (version_compare($current, self::VERSION, '>=')) {
            return;
        }

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';

        if (version_compare($current, '1.0.0', '<')) {
            $this->createTables();
        }

        if (version_compare($current, '1.1.0', '<')) {
            $this->migrate110();
        }

        if (version_compare($current, '1.2.0', '<')) {
            $this->migrate120();
        }

        if (version_compare($current, '1.3.0', '<')) {
            $this->migrate130();
        }

        if (version_compare($current, '1.4.0', '<')) {
            $this->migrate140();
        }

        update_option('saue_db_version', self::VERSION);
    }

    /**
     * A/B attribution: analytics events carry the test and variant the
     * shopper saw (addon_view / addon_select / ab_conversion).
     */
    private function migrate140(): void {
        global $wpdb;

        $events = $this->db->table('analytics_events');

        // Schema upgrade of the plugin's own table, once per version (no cache).
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        if ($wpdb->get_var($wpdb->prepare('SHOW COLUMNS FROM %i LIKE %s', $events, 'ab_test_id')) === null) {
            // Adds columns to the plugin's own table.
            // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange
            $wpdb->query(
                $wpdb->prepare(
                    'ALTER TABLE %i
                     ADD COLUMN ab_test_id bigint(20) unsigned NULL AFTER user_id,
                     ADD COLUMN ab_variant varchar(1) NULL AFTER ab_test_id,
                     ADD KEY idx_ab_test (ab_test_id, ab_variant, event_type)',
                    $events
                )
            );
            // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange
        }
    }

    private function migrate130(): void {
        global $wpdb;

        $groups  = $this->db->table('addon_groups');
        $pricing = $this->db->table('pricing_rules');

        // Schema upgrades of the plugin's own tables, once per version (no cache).
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        if ($wpdb->get_var($wpdb->prepare('SHOW COLUMNS FROM %i LIKE %s', $groups, 'settings_json')) === null) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- adds a column to the plugin's own table.
            $wpdb->query($wpdb->prepare('ALTER TABLE %i ADD COLUMN settings_json longtext NULL AFTER scope', $groups));
        }

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        if ($wpdb->get_var($wpdb->prepare('SHOW COLUMNS FROM %i LIKE %s', $pricing, 'formula')) === null) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- adds a column to the plugin's own table.
            $wpdb->query($wpdb->prepare('ALTER TABLE %i ADD COLUMN formula varchar(500) NULL AFTER price', $pricing));
        }
    }

    private function migrate120(): void {
        global $wpdb;

        $charset = $wpdb->get_charset_collate();
        $pricing = $this->db->table('pricing_rules');

        dbDelta(
            "CREATE TABLE {$pricing} (
                id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
                field_id bigint(20) unsigned NOT NULL,
                option_value varchar(255) NULL,
                pricing_type varchar(20) NOT NULL DEFAULT 'fixed',
                quantity_mode varchar(20) NOT NULL DEFAULT 'per_quantity',
                price decimal(19,4) NOT NULL DEFAULT 0.0000,
                min_quantity smallint NOT NULL DEFAULT 1,
                max_quantity smallint NULL,
                created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                KEY idx_field_option (field_id, option_value)
            ) {$charset};"
        );
    }

    private function migrate110(): void {
        global $wpdb;

        $charset  = $wpdb->get_charset_collate();
        $ab_tests = $this->db->table('ab_tests');

        dbDelta(
            "CREATE TABLE {$ab_tests} (
                id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
                name varchar(255) NOT NULL,
                group_a_id bigint(20) unsigned NOT NULL,
                group_b_id bigint(20) unsigned NOT NULL,
                traffic_split smallint NOT NULL DEFAULT 50,
                status varchar(20) NOT NULL DEFAULT 'active',
                winner_group_id bigint(20) unsigned NULL,
                created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                KEY idx_status (status),
                KEY idx_groups (group_a_id, group_b_id)
            ) {$charset};"
        );
    }

    private function createTables(): void {
        global $wpdb;

        $charset = $wpdb->get_charset_collate();

        $groups = $this->db->table('addon_groups');
        $fields = $this->db->table('addon_fields');
        $pricing = $this->db->table('pricing_rules');
        $conditions = $this->db->table('conditions');
        $condition_rules = $this->db->table('condition_rules');
        $assignments = $this->db->table('assignments');
        $analytics_events = $this->db->table('analytics_events');
        $analytics_daily = $this->db->table('analytics_daily');
        $license = $this->db->table('license');

        dbDelta(
            "CREATE TABLE {$groups} (
                id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
                name varchar(255) NOT NULL,
                description text NULL,
                priority smallint NOT NULL DEFAULT 10,
                status varchar(20) NOT NULL DEFAULT 'active',
                scope varchar(20) NOT NULL DEFAULT 'product',
                created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                KEY idx_status_scope (status, scope),
                KEY idx_priority (priority)
            ) {$charset};"
        );

        dbDelta(
            "CREATE TABLE {$fields} (
                id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
                group_id bigint(20) unsigned NOT NULL,
                name varchar(255) NOT NULL,
                label varchar(255) NOT NULL,
                type varchar(20) NOT NULL,
                description text NULL,
                placeholder varchar(255) NULL,
                required tinyint(1) NOT NULL DEFAULT 0,
                sort_order smallint NOT NULL DEFAULT 0,
                status varchar(20) NOT NULL DEFAULT 'active',
                options_json longtext NULL,
                settings_json longtext NULL,
                created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                KEY idx_group_status (group_id, status),
                KEY idx_sort (sort_order)
            ) {$charset};"
        );

        dbDelta(
            "CREATE TABLE {$pricing} (
                id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
                field_id bigint(20) unsigned NOT NULL,
                option_value varchar(255) NULL,
                pricing_type varchar(20) NOT NULL DEFAULT 'fixed',
                quantity_mode varchar(20) NOT NULL DEFAULT 'per_quantity',
                price decimal(19,4) NOT NULL DEFAULT 0.0000,
                min_quantity smallint NOT NULL DEFAULT 1,
                max_quantity smallint NULL,
                created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                KEY idx_field_option (field_id, option_value)
            ) {$charset};"
        );

        dbDelta(
            "CREATE TABLE {$conditions} (
                id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
                entity_type varchar(20) NOT NULL,
                entity_id bigint(20) unsigned NOT NULL,
                logic_operator varchar(10) NOT NULL DEFAULT 'AND',
                action varchar(20) NOT NULL DEFAULT 'show',
                created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                KEY idx_entity (entity_type, entity_id)
            ) {$charset};"
        );

        dbDelta(
            "CREATE TABLE {$condition_rules} (
                id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
                condition_id bigint(20) unsigned NOT NULL,
                subject_type varchar(30) NOT NULL,
                subject_id bigint(20) unsigned NULL,
                operator varchar(30) NOT NULL,
                value varchar(500) NOT NULL,
                sort_order smallint NOT NULL DEFAULT 0,
                PRIMARY KEY (id),
                KEY idx_condition (condition_id)
            ) {$charset};"
        );

        dbDelta(
            "CREATE TABLE {$assignments} (
                id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
                group_id bigint(20) unsigned NOT NULL,
                target_type varchar(20) NOT NULL,
                target_id bigint(20) unsigned NULL,
                priority smallint NOT NULL DEFAULT 10,
                created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                UNIQUE KEY uq_group_target (group_id, target_type, target_id),
                KEY idx_target (target_type, target_id)
            ) {$charset};"
        );

        dbDelta(
            "CREATE TABLE {$analytics_events} (
                id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
                event_type varchar(30) NOT NULL,
                product_id bigint(20) unsigned NOT NULL,
                group_id bigint(20) unsigned NULL,
                field_id bigint(20) unsigned NULL,
                option_value varchar(255) NULL,
                order_id bigint(20) unsigned NULL,
                revenue decimal(19,4) NULL,
                session_id varchar(64) NULL,
                user_id bigint(20) unsigned NULL,
                created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                KEY idx_event_product (event_type, product_id),
                KEY idx_event_date (created_at),
                KEY idx_field_conversion (field_id, event_type),
                KEY idx_order (order_id)
            ) {$charset};"
        );

        dbDelta(
            "CREATE TABLE {$analytics_daily} (
                id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
                date date NOT NULL,
                product_id bigint(20) unsigned NOT NULL,
                field_id bigint(20) unsigned NOT NULL,
                views int unsigned NOT NULL DEFAULT 0,
                selections int unsigned NOT NULL DEFAULT 0,
                conversions int unsigned NOT NULL DEFAULT 0,
                revenue decimal(19,4) NOT NULL DEFAULT 0.0000,
                created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                UNIQUE KEY uq_date_product_field (date, product_id, field_id),
                KEY idx_date (date),
                KEY idx_product (product_id),
                KEY idx_revenue (revenue)
            ) {$charset};"
        );

        dbDelta(
            "CREATE TABLE {$license} (
                id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
                license_key varchar(255) NOT NULL,
                domain varchar(255) NOT NULL,
                plan varchar(50) NOT NULL DEFAULT 'starter',
                status varchar(20) NOT NULL DEFAULT 'invalid',
                features_json longtext NULL,
                expires_at datetime NULL,
                last_checked datetime NULL,
                token text NULL,
                created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                UNIQUE KEY uq_license_key (license_key)
            ) {$charset};"
        );
    }
}
