<?php
/**
 * Transient-backed store for secure upload tokens.
 *
 * @package SmartAddOns\Core\Upload
 */

declare(strict_types=1);

namespace SmartAddOns\Core\Upload;

defined('ABSPATH') || exit;

class UploadTokenStore {

    private const TRANSIENT_PREFIX = 'saue_upload_';

    private const TTL = DAY_IN_SECONDS;

    private const CLAIMED_TTL = MONTH_IN_SECONDS;

    /**
     * Statuses of an order that has not gone through: a block checkout
     * draft, or a placed order whose payment is pending or failed. The
     * shopper's cart still holds the items and may check out again, so a
     * token claimed by such an order stays usable by that cart (D-14A S6.6
     * fix: early upload-token claim).
     */
    public const UNPAID_ORDER_STATUSES = ['checkout-draft', 'pending', 'failed'];

    /** @var \Closure(int): string Order ID => status without the wc- prefix, '' when there is no such order. */
    private \Closure $order_status;

    public function __construct(?\Closure $order_status = null) {
        $this->order_status = $order_status ?? static function (int $order_id): string {
            $order = function_exists('wc_get_order') ? wc_get_order($order_id) : false;

            return $order instanceof \WC_Order ? (string) $order->get_status() : '';
        };
    }

    /**
     * @param array<string, mixed> $data
     */
    public function create(array $data): string {
        $token = wp_generate_uuid4();
        $data['token'] = $token;

        set_transient(self::TRANSIENT_PREFIX . $token, $data, self::TTL);

        return $token;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function get(string $token): ?array {
        if ($token === '') {
            return null;
        }

        $data = get_transient(self::TRANSIENT_PREFIX . $token);

        return is_array($data) ? $data : null;
    }

    public function delete(string $token): bool {
        if ($token === '') {
            return false;
        }

        return delete_transient(self::TRANSIENT_PREFIX . $token);
    }

    /**
     * Marks the token as used by a placed order. A token already claimed by
     * another order can be claimed again only while that order is unpaid
     * (the shopper is checking out the same cart again).
     */
    public function claim(string $token, int $order_id): bool {
        $data     = $this->get($token);
        $order_id = max(0, $order_id);

        if ($data === null) {
            return false;
        }

        if (! empty($data['claimed'])
            && (int) ($data['order_id'] ?? 0) !== $order_id
            && ! $this->claimedByUnpaidOrder($data)
        ) {
            return false;
        }

        $data['claimed']  = true;
        $data['order_id'] = $order_id;

        set_transient(self::TRANSIENT_PREFIX . $token, $data, self::CLAIMED_TTL);

        return true;
    }

    public function validateForField(string $token, int $field_id, string $session_id): bool {
        $data = $this->get($token);

        if ($data === null) {
            return false;
        }

        if (! empty($data['claimed']) && ! $this->claimedByUnpaidOrder($data)) {
            return false;
        }

        if ((int) ($data['field_id'] ?? 0) !== $field_id) {
            return false;
        }

        if ((string) ($data['session_id'] ?? '') !== $session_id) {
            return false;
        }

        $path = (string) ($data['path'] ?? '');

        return $path !== '' && is_readable($path);
    }

    /**
     * @param array<string, mixed> $data
     */
    private function claimedByUnpaidOrder(array $data): bool {
        $order_id = (int) ($data['order_id'] ?? 0);

        return $order_id > 0 && in_array(($this->order_status)($order_id), self::UNPAID_ORDER_STATUSES, true);
    }
}
