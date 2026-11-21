<?php
/**
 * Which stored upload files are still referenced by an order.
 *
 * @package SmartAddOns\Core\Upload
 */

declare(strict_types=1);

namespace SmartAddOns\Core\Upload;

use SmartAddOns\Core\Database\QueryBuilder;

defined('ABSPATH') || exit;

class OrderUploadReferences {

    private const BATCH = 1000;

    public function __construct(private QueryBuilder $query, private UploadTokenStore $tokens) {}

    /**
     * Name stems (the 32 random hex characters store() gives every file) of
     * all files referenced by any order item, in any order status - trashed
     * orders keep their items, so they keep their files. Checkout writes one
     * `_saue_upload_{field_id}` item meta per file (CheckoutHooks); order
     * items live in the same WooCommerce tables with posts storage and HPOS.
     *
     * Returns null when the answer is not certain - a database error, or a
     * reference whose file cannot be identified - so the caller deletes
     * nothing (D-14A S6.1 F2).
     *
     * @return array<string, true>|null
     */
    public function storedNameStems(): ?array {
        global $wpdb;

        $table   = $wpdb->prefix . 'woocommerce_order_itemmeta';
        $stems   = [];
        $last_id = 0;

        do {
            $rows = $this->query->getResults(
                "SELECT meta_id, meta_value FROM {$table} WHERE meta_key LIKE %s AND meta_id > %d ORDER BY meta_id ASC LIMIT %d",
                [$wpdb->esc_like('_saue_upload_') . '%', $last_id, self::BATCH]
            );

            if ($rows === null) {
                return null;
            }

            foreach ($rows as $row) {
                $last_id = max($last_id, (int) ($row->meta_id ?? 0));
                $found   = $this->stemsIn((string) ($row->meta_value ?? ''));

                if ($found === null) {
                    return null;
                }

                $stems += $found;
            }
        } while (count($rows) === self::BATCH);

        return $stems;
    }

    /**
     * @return array<string, true>|null
     */
    private function stemsIn(string $meta_value): ?array {
        $data   = json_decode($meta_value, true);
        $stored = is_array($data) ? (string) ($data['stored_name'] ?? '') : '';

        // store() has always recorded stored_name. A reference without one
        // can only be followed through its upload token.
        if ($stored === '' && is_array($data) && (string) ($data['token'] ?? '') !== '') {
            $stored = basename((string) ($this->tokens->get((string) $data['token'])['path'] ?? ''));
        }

        $stem = UploadCleanup::stem($stored);

        if ($stem !== '') {
            return [$stem => true];
        }

        // Not JSON as written by checkout: keep every stored name it mentions.
        if (preg_match_all('/(?<![0-9a-f])[0-9a-f]{32}(?![0-9a-f])/', $meta_value, $matches) > 0) {
            return array_fill_keys($matches[0], true);
        }

        return null;
    }
}
