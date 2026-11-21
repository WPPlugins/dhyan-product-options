<?php
/**
 * Database query helper for the plugin's own `saue_*` tables.
 *
 * WordPress has no API for custom tables, so the calls below go through
 * $wpdb directly (insert/update/delete with formats, reads with prepare()).
 * Caching is done one level up: the storefront's add-on lookup is cached
 * in AddonRepository (Cache::remember) and cleared by AddonCacheInvalidator
 * on every write; admin screens read fresh data on purpose.
 *
 * @package SmartAddOns\Core\Database
 */

declare(strict_types=1);

namespace SmartAddOns\Core\Database;

defined('ABSPATH') || exit;

class QueryBuilder {

    public function table(string $name): string {
        global $wpdb;

        return $wpdb->prefix . 'saue_' . $name;
    }

    /**
     * @param array<string, mixed> $data
     * @param list<string>|null $formats Optional explicit %s/%d/%f per column
     *     (same order as $data), passed straight through to $wpdb->insert().
     *     Omit to let wpdb infer types from PHP value types, as before —
     *     inference is safe against SQL injection either way (wpdb still
     *     escapes), it just occasionally casts an edge-case value (e.g. a
     *     numeric string meant to stay a string) to the wrong column type.
     */
    public function insert(string $table, array $data, ?array $formats = null): int {
        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- the plugin's own tables; storefront lookups are cached in AddonRepository (Cache::remember) and cleared by AddonCacheInvalidator.
        $wpdb->insert($this->table($table), $data, $formats);

        return (int) $wpdb->insert_id;
    }

    /**
     * @param array<string, mixed> $data
     * @param array<string, mixed> $where
     * @param list<string>|null $formats Optional explicit %s/%d/%f per $data column — see insert().
     */
    public function update(string $table, array $data, array $where, ?array $formats = null): bool {
        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own tables; storefront lookups are cached in AddonRepository (Cache::remember) and cleared by AddonCacheInvalidator.
        return false !== $wpdb->update($this->table($table), $data, $where, $formats);
    }

    /**
     * @return array<int, object>|null
     */
    public function getResults(string $sql, array $args = []): ?array {
        global $wpdb;

        if ($args !== []) {
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- $sql is the caller's query with %d/%s placeholders, prepared here; every caller verified in D-14A §20.8 (S6.3).
            $prepared = $wpdb->prepare($sql, ...$args);
            if (! is_string($prepared)) {
                return null;
            }
            $sql = $prepared;
        }

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $sql is prepared above, or constant SQL with a table() name when $args is empty; every caller verified in D-14A §20.8 (S6.3).
        $results = $wpdb->get_results($sql);

        return is_array($results) ? $results : null;
    }

    public function getRow(string $sql, array $args = []): ?object {
        global $wpdb;

        if ($args !== []) {
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- $sql is the caller's query with %d/%s placeholders, prepared here; every caller verified in D-14A §20.8 (S6.3).
            $prepared = $wpdb->prepare($sql, ...$args);
            if (! is_string($prepared)) {
                return null;
            }
            $sql = $prepared;
        }

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $sql is prepared above, or constant SQL with a table() name when $args is empty; every caller verified in D-14A §20.8 (S6.3).
        $row = $wpdb->get_row($sql);

        return is_object($row) ? $row : null;
    }

    public function getVar(string $sql, array $args = []): mixed {
        global $wpdb;

        if ($args !== []) {
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- $sql is the caller's query with %d/%s placeholders, prepared here; every caller verified in D-14A §20.8 (S6.3).
            $prepared = $wpdb->prepare($sql, ...$args);
            if (! is_string($prepared)) {
                return null;
            }
            $sql = $prepared;
        }

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $sql is prepared above, or constant SQL with a table() name when $args is empty; every caller verified in D-14A §20.8 (S6.3).
        return $wpdb->get_var($sql);
    }

    public function delete(string $table, array $where): bool {
        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own tables; storefront lookups are cached in AddonRepository (Cache::remember) and cleared by AddonCacheInvalidator.
        return false !== $wpdb->delete($this->table($table), $where);
    }
}
