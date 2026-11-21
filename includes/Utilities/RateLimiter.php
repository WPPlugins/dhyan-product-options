<?php
/**
 * Lightweight per-IP request throttling for anonymous public REST endpoints.
 *
 * @package SmartAddOns\Core\Utilities
 */

declare(strict_types=1);

namespace SmartAddOns\Core\Utilities;

defined('ABSPATH') || exit;

class RateLimiter {

    private const TRANSIENT_PREFIX = 'saue_rl_';

    /**
     * Decisions already made, per request object and bucket. WordPress calls
     * a route's permission_callback twice with the same WP_REST_Request (in
     * respond_to_request() and again in rest_send_allow_header()), so without
     * this every request counted twice and each limit was halved (D-14A S6.2).
     *
     * @var \WeakMap<object, array<string, bool>>|null
     */
    private static ?\WeakMap $decisions = null;

    /**
     * Checks and increments the counter for one request. Returns true once the
     * caller has exceeded `$limit` requests within the current `$window_seconds`.
     * With `$request`, a repeated check of the same request returns the first
     * decision without counting again; without it, every call counts.
     *
     * Uses a transient (not the object cache) so the count is enforced even on
     * sites without a persistent object cache — a single get/set per request,
     * no added latency beyond the existing transient store round trip.
     */
    public static function tooManyRequests(string $bucket, int $limit, int $window_seconds, ?object $request = null): bool {
        if ($request === null) {
            return self::count($bucket, $limit, $window_seconds);
        }

        self::$decisions ??= new \WeakMap();
        $decided = self::$decisions[$request] ?? [];

        if (! isset($decided[$bucket])) {
            $decided[$bucket]          = self::count($bucket, $limit, $window_seconds);
            self::$decisions[$request] = $decided;
        }

        return $decided[$bucket];
    }

    /**
     * The HTTP 429 error for a REST request over its limit, or null when the
     * request may go ahead. Counts the request (once per request object).
     */
    public static function restError(string $bucket, int $limit, int $window_seconds, ?object $request = null): ?\WP_Error {
        if (! self::tooManyRequests($bucket, $limit, $window_seconds, $request)) {
            return null;
        }

        return new \WP_Error(
            'saue_rate_limited',
            __('Too many requests. Please try again shortly.', 'dhyan-product-options'),
            ['status' => 429]
        );
    }

    private static function count(string $bucket, int $limit, int $window_seconds): bool {
        $ip = self::clientIp();

        if ($ip === '') {
            // Can't identify the caller (e.g. CLI/loopback request) — don't block.
            return false;
        }

        $key   = self::TRANSIENT_PREFIX . $bucket . '_' . md5($ip);
        $count = (int) get_transient($key);

        if ($count >= $limit) {
            return true;
        }

        set_transient($key, $count + 1, $window_seconds);

        return false;
    }

    private static function clientIp(): string {
        if (! isset($_SERVER['REMOTE_ADDR'])) {
            return '';
        }

        $ip = sanitize_text_field(wp_unslash((string) $_SERVER['REMOTE_ADDR']));

        return filter_var($ip, FILTER_VALIDATE_IP) !== false ? $ip : '';
    }
}
