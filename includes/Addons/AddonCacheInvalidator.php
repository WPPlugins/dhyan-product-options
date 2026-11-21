<?php
/**
 * Targeted add-on cache invalidation.
 *
 * @package SmartAddOns\Core\Addons
 */

declare(strict_types=1);

namespace SmartAddOns\Core\Addons;

use SmartAddOns\Core\Database\QueryBuilder;
use SmartAddOns\Core\Utilities\Cache;

defined('ABSPATH') || exit;

class AddonCacheInvalidator {

    private const GLOBAL_VERSION_KEY = 'global_version';

    public static function productCacheKey(int $product_id): string {
        return 'addons:' . $product_id . ':v' . self::globalVersion();
    }

    public static function globalVersion(): int {
        $version = Cache::get(self::GLOBAL_VERSION_KEY);

        return $version !== false ? (int) $version : 1;
    }

    public static function bumpGlobalVersion(): void {
        Cache::set(self::GLOBAL_VERSION_KEY, self::globalVersion() + 1, WEEK_IN_SECONDS);
    }

    public static function invalidateGroup(QueryBuilder $db, int $group_id): void {
        $assignments = self::fetchAssignments($db, $group_id);

        if ($assignments === []) {
            $groups_table = $db->table('addon_groups');
            $scope        = $db->getVar(
                "SELECT scope FROM {$groups_table} WHERE id = %d",
                [$group_id]
            );

            if ((string) $scope === 'global') {
                self::bumpGlobalVersion();
            }

            return;
        }

        self::invalidateAssignments($assignments);
    }

    /**
     * @param array<int, array<string, mixed>> $assignments
     */
    public static function invalidateAssignments(array $assignments): void {
        if ($assignments === []) {
            self::bumpGlobalVersion();

            return;
        }

        $has_global  = false;
        $product_ids = [];

        foreach ($assignments as $assignment) {
            $type = (string) ($assignment['target_type'] ?? 'global');

            if ($type === 'global') {
                $has_global = true;
                continue;
            }

            if ($type === 'product' && ! empty($assignment['target_id'])) {
                $product_ids[] = (int) $assignment['target_id'];
                continue;
            }

            if ($type === 'category' && ! empty($assignment['target_id'])) {
                $product_ids = array_merge(
                    $product_ids,
                    self::productIdsForCategory((int) $assignment['target_id'])
                );
            }
        }

        foreach (array_values(array_unique(array_filter($product_ids))) as $product_id) {
            self::deleteProductCache($product_id);
        }

        if ($has_global) {
            self::bumpGlobalVersion();
        }
    }

    public static function invalidateProduct(int $product_id): void {
        if ($product_id <= 0) {
            return;
        }

        self::deleteProductCache($product_id);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private static function fetchAssignments(QueryBuilder $db, int $group_id): array {
        $assignments_table = $db->table('assignments');
        $rows              = $db->getResults(
            "SELECT target_type, target_id FROM {$assignments_table} WHERE group_id = %d",
            [$group_id]
        ) ?? [];

        return array_map(
            static fn (object $row): array => [
                'target_type' => (string) ($row->target_type ?? 'global'),
                'target_id'   => $row->target_id !== null ? (int) $row->target_id : null,
            ],
            $rows
        );
    }

    /**
     * @return list<int>
     */
    private static function productIdsForCategory(int $category_id): array {
        if ($category_id <= 0) {
            return [];
        }

        $query = new \WP_Query([
            'post_type'              => 'product',
            'post_status'            => 'publish',
            'fields'                 => 'ids',
            'posts_per_page'         => -1,
            'no_found_rows'          => true,
            'update_post_meta_cache' => false,
            'update_post_term_cache' => false,
            // Runs only when a category-scoped group is saved, duplicated, imported or deleted (admin); ids only, to clear those products' caches.
            // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
            'tax_query'              => [
                [
                    'taxonomy' => 'product_cat',
                    'field'    => 'term_id',
                    'terms'    => [$category_id],
                ],
            ],
        ]);

        if (! is_array($query->posts)) {
            return [];
        }

        return array_values(array_map('intval', $query->posts));
    }

    private static function deleteProductCache(int $product_id): void {
        Cache::delete(self::productCacheKey($product_id));
        Cache::delete('addons:' . $product_id);
    }
}
