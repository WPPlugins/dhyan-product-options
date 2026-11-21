<?php
/**
 * Cleans setting values this site cannot interpret (D-14A S4, decision C).
 *
 * Group settings and price rows that belong to an extension which is not
 * active here (for example Dhyan Product Options Pro's role and date visibility) are
 * kept so nothing is lost. On save they come from the stored group, never
 * from the request. On import they come from the file, so they are reduced
 * to plain data: sanitized keys, sanitized text, numbers, booleans, a small
 * nesting depth and a size cap.
 *
 * @package SmartAddOns\Core\Addons
 */

declare(strict_types=1);

namespace SmartAddOns\Core\Addons;

defined('ABSPATH') || exit;

final class UnknownValueSanitizer {

    public const MAX_DEPTH = 4;

    /** Largest JSON size kept for one unknown setting, in bytes. */
    public const MAX_BYTES = 8192;

    /** Longest price type key the `pricing_rules.pricing_type` column holds. */
    public const MAX_TYPE_LENGTH = 20;

    /**
     * @return mixed Null when nothing usable is left.
     */
    public static function clean(mixed $value, int $depth = 0): mixed {
        if ($depth > self::MAX_DEPTH) {
            return null;
        }

        if (is_bool($value) || is_int($value)) {
            return $value;
        }

        if (is_float($value)) {
            return is_finite($value) ? $value : null;
        }

        if (is_string($value)) {
            return sanitize_text_field($value);
        }

        if (! is_array($value)) {
            return null;
        }

        $clean = [];

        foreach ($value as $key => $item) {
            if (! is_int($key)) {
                $key = sanitize_key((string) $key);

                if ($key === '') {
                    continue;
                }
            }

            $item = self::clean($item, $depth + 1);

            if ($item !== null) {
                $clean[ $key ] = $item;
            }
        }

        return $clean;
    }

    /**
     * One unknown setting from an import file, or null when it is empty,
     * malformed or too large to keep.
     */
    public static function cleanSetting(mixed $value): mixed {
        $value = self::clean($value);

        if ($value === null) {
            return null;
        }

        $json = wp_json_encode($value);

        return is_string($json) && strlen($json) <= self::MAX_BYTES ? $value : null;
    }

    /** A price type key that fits the column, or '' when unusable. */
    public static function priceTypeKey(mixed $type): string {
        $key = sanitize_key((string) (is_scalar($type) ? $type : ''));

        return strlen($key) <= self::MAX_TYPE_LENGTH ? $key : '';
    }

    /** True when any leaf of $value is non-empty (a value that restricts or changes something). */
    public static function hasContent(mixed $value): bool {
        if (is_array($value)) {
            foreach ($value as $item) {
                if (self::hasContent($item)) {
                    return true;
                }
            }

            return false;
        }

        return ! ($value === null || $value === false || $value === '' || $value === 0 || $value === 0.0);
    }
}
