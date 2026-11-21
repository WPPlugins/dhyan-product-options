<?php
/**
 * Structured error logging via WooCommerce's own logger.
 *
 * There was no logging abstraction anywhere in this plugin before this —
 * failed uploads, failed license API calls, and similar server-side errors
 * either bubbled up as a REST response the customer saw once, or were
 * silently swallowed (e.g. best-effort cleanup catches), with nothing left
 * behind for an admin to diagnose a recurring problem after the fact.
 * Routes through wc_get_logger() rather than a custom file/DB store: it's
 * zero extra dependency, respects WooCommerce's own log retention, and is
 * already visible in WooCommerce > Status > Logs, a place admins already
 * know to look.
 *
 * @package SmartAddOns\Core\Utilities
 */

declare(strict_types=1);

namespace SmartAddOns\Core\Utilities;

defined('ABSPATH') || exit;

class Logger {

    private const SOURCE = 'smart-addons-upsell-engine';

    /**
     * @param array<string, mixed> $context
     */
    public static function error(string $message, array $context = []): void {
        self::log('error', $message, $context);
    }

    /**
     * @param array<string, mixed> $context
     */
    public static function warning(string $message, array $context = []): void {
        self::log('warning', $message, $context);
    }

    /**
     * @param array<string, mixed> $context
     */
    public static function info(string $message, array $context = []): void {
        self::log('info', $message, $context);
    }

    /**
     * @param array<string, mixed> $context
     */
    private static function log(string $level, string $message, array $context): void {
        if (! function_exists('wc_get_logger')) {
            return;
        }

        $context['source'] = self::SOURCE;

        wc_get_logger()->log($level, $message, $context);
    }
}
