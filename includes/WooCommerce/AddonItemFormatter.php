<?php
/**
 * Formats add-on selections for cart, checkout, and order display.
 *
 * @package SmartAddOns\Core\WooCommerce
 */

declare(strict_types=1);

namespace SmartAddOns\Core\WooCommerce;

use SmartAddOns\Core\Addons\AddonRepository;

defined('ABSPATH') || exit;

class AddonItemFormatter {

    public function __construct(
        private AddonRepository $addon_repository,
        private PriceCalculator $price_calculator
    ) {}

    /**
     * @param array<int|string, mixed> $addons
     * @return array<int, array{key: string, value: string}>
     */
    public function formatCartItemData(
        int $product_id,
        array $addons,
        float $base_price = 0.0,
        int $quantity = 1
    ): array {
        $summary = $this->buildSummary($product_id, $addons, $base_price, $quantity);

        if ($summary['lines'] === []) {
            return [];
        }

        // No base price row here: cart/mini-cart/checkout review is the
        // customer's active shopping context - matches how WooCommerce's
        // own Product Add-Ons and Barn2's Product Options both handle this,
        // showing only the add-on deltas there and leaving the combined
        // total to the existing Price/Subtotal column, not a price
        // breakdown while someone is still deciding whether to buy.
        return $this->buildDisplayRows($summary, false);
    }

    /**
     * @param array<int|string, mixed> $addons
     * @return array<int, array{key: string, value: string}>
     */
    public function formatOrderMeta(
        int $product_id,
        array $addons,
        float $base_price = 0.0,
        int $quantity = 1
    ): array {
        $summary = $this->buildSummary($product_id, $addons, $base_price, $quantity);

        if ($summary['lines'] === []) {
            return [];
        }

        // This snapshot is saved once at checkout and reused everywhere an
        // order is read back (wp-admin order screen, order confirmation
        // email, My Account order history) - an itemized receipt is the
        // right place for the base price breakdown the cart intentionally
        // skips, the same way a paper invoice shows more line-item detail
        // than the shopping cart that produced it.
        return $this->buildDisplayRows($summary, true);
    }

    /**
     * One row per add-on field so WooCommerce Blocks mini-cart does not truncate
     * a single long value (it limits item_data to ~15 words).
     *
     * @param array{
     *     groups: array<int, array{name: string, lines: array<int, array<string, mixed>>}>,
     *     addons_total: float,
     *     addons_total_formatted: string,
     *     base_price: float,
     *     base_price_formatted: string
     * } $summary
     * @return array<int, array{key: string, value: string}>
     */
    private function buildDisplayRows(array $summary, bool $includeBasePrice): array {
        $rows = [];

        // Shown alongside "Add-ons subtotal" below so the two numbers add up
        // to the line's price without anyone having to subtract - otherwise
        // a store owner (or customer, in the order record) sees the addon
        // breakdown and a combined item price with no way to tell what
        // portion of it was the base product. Callers decide whether this
        // context should show it at all - see formatCartItemData() vs
        // formatOrderMeta() above.
        if ($includeBasePrice && (float) ($summary['base_price'] ?? 0) > 0) {
            $rows[] = [
                'key'   => __('Base price', 'dhyan-product-options'),
                'value' => (string) ($summary['base_price_formatted'] ?? ''),
            ];
        }

        foreach ($summary['groups'] as $group) {
            foreach ($group['lines'] as $line) {
                $label = (string) $line['label'];
                $key   = ($group['name'] ?? '') !== ''
                    ? (string) $group['name'] . ' — ' . $label
                    : $label;

                $rows[] = [
                    'key'   => $key,
                    'value' => $this->formatLineValue($line),
                ];
            }
        }

        if ((float) $summary['addons_total'] > 0) {
            $rows[] = [
                'key'   => __('Add-ons subtotal', 'dhyan-product-options'),
                'value' => $summary['addons_total_formatted'],
            ];
        }

        return $rows;
    }

    /**
     * @param array<int|string, mixed> $addons
     * @return array{
     *     groups: array<int, array{name: string, lines: array<int, array<string, mixed>>}>,
     *     lines: array<int, array<string, mixed>>,
     *     addons_total: float,
     *     addons_total_formatted: string,
     *     base_price: float,
     *     base_price_formatted: string
     * }
     */
    public function buildSummary(
        int $product_id,
        array $addons,
        float $base_price = 0.0,
        int $quantity = 1
    ): array {
        if ($base_price <= 0) {
            $product = wc_get_product($product_id);
            $base_price = $product instanceof \WC_Product ? (float) $product->get_price('edit') : 0.0;
        }

        $groups         = $this->addon_repository->getForProduct($product_id);
        $grouped        = [];
        $flat_lines     = [];
        $addons_total   = 0.0;

        foreach ($groups as $group) {
            $group_lines = [];

            foreach ($group['fields'] ?? [] as $field) {
                $field_id = (int) ($field['id'] ?? 0);

                if ($field_id <= 0) {
                    continue;
                }

                if (! isset($addons[ $field_id ]) && ! isset($addons[ (string) $field_id ])) {
                    continue;
                }

                $selected = $addons[ $field_id ] ?? $addons[ (string) $field_id ];
                $lines    = $this->price_calculator->resolveFieldLines($field, $selected, $base_price, $quantity);

                foreach ($lines as $line) {
                    $addons_total += (float) $line['price'];
                    $group_lines[] = $line;
                    $flat_lines[]  = $line;
                }
            }

            if ($group_lines !== []) {
                $grouped[] = [
                    'name'  => (string) ($group['name'] ?? ''),
                    'lines' => $group_lines,
                ];
            }
        }

        return [
            'groups'                 => $grouped,
            'lines'                  => $flat_lines,
            'addons_total'           => $addons_total,
            'addons_total_formatted' => $this->price_calculator->formatMoney($addons_total),
            'base_price'             => $base_price,
            'base_price_formatted'   => $this->price_calculator->formatMoney($base_price),
        ];
    }

    /**
     * @param array{
     *     groups: array<int, array{name: string, lines: array<int, array<string, mixed>>}>,
     *     addons_total: float,
     *     addons_total_formatted: string
     * } $summary
     */
    public function formatGroupedText(array $summary): string {
        $parts = [];

        foreach ($summary['groups'] as $index => $group) {
            if ($index > 0) {
                $parts[] = '';
            }

            if (($group['name'] ?? '') !== '') {
                $parts[] = (string) $group['name'];
            }

            foreach ($group['lines'] as $line) {
                $parts[] = '  ' . (string) $line['label'] . ': ' . $this->formatLineValue($line);
            }
        }

        if ((float) $summary['addons_total'] > 0) {
            if ($parts !== []) {
                $parts[] = '';
            }

            $parts[] = sprintf(
                /* translators: %s: formatted add-ons subtotal */
                __('Add-ons subtotal: %s', 'dhyan-product-options'),
                $summary['addons_total_formatted']
            );
        }

        return implode("\n", $parts);
    }

    /**
     * @param array<string, mixed> $line
     */
    private function formatLineValue(array $line): string {
        $value = (string) ($line['value'] ?? '');
        $price = (string) ($line['price_formatted'] ?? '');

        if ($price === '') {
            return $value;
        }

        return sprintf(
            /* translators: 1: selected value, 2: formatted price */
            __('%1$s (+%2$s)', 'dhyan-product-options'),
            $value,
            $price
        );
    }
}
