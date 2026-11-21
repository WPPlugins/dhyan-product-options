<?php
/**
 * WordPress object cache abstraction.
 *
 * @package SmartAddOns\Core\Utilities
 */

declare(strict_types=1);

namespace SmartAddOns\Core\Utilities;

defined('ABSPATH') || exit;

class Cache {

    private const GROUP = 'saue';

    public static function get(string $key): mixed {
        return wp_cache_get($key, self::GROUP);
    }

    public static function set(string $key, mixed $value, int $ttl = 3600): bool {
        return wp_cache_set($key, $value, self::GROUP, $ttl);
    }

    public static function delete(string $key): bool {
        return wp_cache_delete($key, self::GROUP);
    }

    public static function flushGroup(): void {
        if (function_exists('wp_cache_flush_group')) {
            wp_cache_flush_group(self::GROUP);

            return;
        }

        wp_cache_flush();
    }

    public static function remember(string $key, int $ttl, callable $callback): mixed {
        $cached = self::get($key);

        if ($cached !== false) {
            return $cached;
        }

        $value = $callback();
        self::set($key, $value, $ttl);

        return $value;
    }
}
