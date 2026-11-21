<?php
/**
 * Core pricing engine.
 *
 * @package SmartAddOns\Core\WooCommerce
 */

declare(strict_types=1);

namespace SmartAddOns\Core\WooCommerce;

use SmartAddOns\Core\Extensions\PriceTypes\PriceTypeRegistry;
use SmartAddOns\Core\Fields\FieldTypeRegistry;

defined('ABSPATH') || exit;

class PriceCalculator {

    /** @var array<int|string, mixed> */
    private array $current_selection = [];

    /** @var array<int, array<string, mixed>> */
    private array $current_fields = [];

    private PriceTypeRegistry $price_types;

    /**
     * Selections where a pricing rule exists for the chosen option but none
     * of its quantity tiers cover the current quantity — i.e. the addon
     * would otherwise be silently priced at $0. Reset on every calculate().
     *
     * @var list<array{field_id: int, label: string, min_quantity: int|null, max_quantity: int|null}>
     */
    private array $unresolved_quantity_pricing = [];

    /**
     * @param PriceTypeRegistry|null $price_types Defaults to the core types (fixed, percentage).
     */
    public function __construct(
        private ?FieldTypeRegistry $field_types = null,
        ?PriceTypeRegistry $price_types = null
    ) {
        $this->price_types = $price_types ?? PriceTypeRegistry::createDefault();
    }

    /**
     * @param array<string, mixed> $product_data
     * @param array<string, mixed> $selected_addons
     * @return array<string, mixed>
     */
    public function calculate(array $product_data, array $selected_addons, int $quantity = 1): array {
        $base_price   = (float) ($product_data['price'] ?? 0);
        $addons_total = 0.0;
        $breakdown    = [];

        $this->current_selection           = $selected_addons;
        $this->current_fields              = $this->indexFields($product_data['fields'] ?? []);
        $this->unresolved_quantity_pricing = [];

        foreach ($product_data['fields'] ?? [] as $field) {
            $field_id = (string) ($field['id'] ?? '');

            if (! isset($selected_addons[ $field_id ])) {
                continue;
            }

            $selected = $selected_addons[ $field_id ];

            foreach ($this->resolveFieldLines($field, $selected, $base_price, $quantity) as $line) {
                $addons_total += (float) $line['price'];
                $breakdown[]  = [
                    'label'           => $line['label'] . ': ' . $line['value'],
                    'price'           => number_format((float) $line['price'], 2, '.', ''),
                    'price_formatted' => $line['price_formatted'],
                ];
            }
        }

        $total = ($base_price * $quantity) + $addons_total;

        return [
            'base_price'   => number_format($base_price * $quantity, 2, '.', ''),
            'addons_total' => number_format($addons_total, 2, '.', ''),
            'total'        => number_format($total, 2, '.', ''),
            'breakdown'    => $breakdown,
            // Additive: existing callers reading only the keys above are unaffected.
            'quantity_pricing_errors' => $this->unresolved_quantity_pricing,
        ];
    }

    /**
     * @param array<string, mixed> $field
     * @return list<array{field_id: int, label: string, value: string, price: float, price_formatted: string}>
     */
    public function resolveFieldLines(array $field, mixed $selected, float $base_price, int $quantity = 1): array {
        $type = (string) ($field['type'] ?? 'text');

        if ($type === 'checkbox_group') {
            if (! is_array($selected) || $selected === []) {
                return [];
            }

            $lines = [];

            foreach ($selected as $option_value) {
                $line = $this->resolveSingleOptionLine($field, (string) $option_value, $base_price, $quantity);

                if ($line !== null) {
                    $lines[] = $line;
                }
            }

            return $lines;
        }

        $line = $this->resolveFieldLine($field, $selected, $base_price, $quantity);

        if ($line !== null) {
            return [$line];
        }

        // resolveFieldLine() returns null for any field with no pricing rules
        // at all (by design — most option-style fields without pricing have
        // nothing worth showing). That's wrong for personalization/data-
        // capture types: a text/textarea/date field is commonly configured
        // with no pricing rule at all, but its customer-entered value still
        // needs to reach the cart/checkout/order breakdown. Reuses the same
        // $0-priced fallback line shape already proven safe for `file`
        // (below) rather than inventing a new one. A field of any of these
        // types that DOES have a matching pricing rule never reaches this
        // line — resolveFieldLine() already returned a real, priced line
        // for it above, so existing pricing behavior is unchanged.
        if (in_array($type, ['file', 'text', 'textarea', 'date'], true) && $this->hasSelection($selected, $type)) {
            return [[
                'field_id'        => (int) ($field['id'] ?? 0),
                'label'           => (string) ($field['label'] ?? ''),
                'value'           => $this->formatSelectedValue($field, $selected),
                'price'           => 0.0,
                'price_formatted' => '',
            ]];
        }

        return [];
    }

    /**
     * @param array<string, mixed> $field
     * @return array{field_id: int, label: string, value: string, price: float, price_formatted: string}|null
     */
    public function resolveFieldLine(array $field, mixed $selected, float $base_price, int $quantity = 1): ?array {
        $field_id = (int) ($field['id'] ?? 0);
        $pricing  = $field['pricing'] ?? [];
        $type     = (string) ($field['type'] ?? 'text');

        if ($type === 'custom_price') {
            return $this->resolveCustomPriceLine($field, $selected, $quantity);
        }

        if ($field_id <= 0 || $pricing === [] || $type === 'checkbox_group') {
            return null;
        }

        if (! $this->hasSelection($selected, $type)) {
            return null;
        }

        if (in_array($type, ['radio', 'dropdown', 'image_select'], true)) {
            return $this->resolveSingleOptionLine($field, (string) $selected, $base_price, $quantity);
        }

        $out_of_range_rule = null;

        foreach ($pricing as $rule) {
            $option_value = $rule['option_value'] ?? null;

            if (! $this->optionMatches($selected, $option_value, $type)) {
                continue;
            }

            if (! $this->quantityRulesApply($rule, $quantity)) {
                $out_of_range_rule ??= $rule;
                continue;
            }

            $unit_price = $this->calculateRulePrice($base_price, $rule, $quantity);
            $line_price = $unit_price * $this->quantityMultiplier($rule, $quantity);

            return [
                'field_id'        => $field_id,
                'label'           => (string) ($field['label'] ?? ''),
                'value'           => $this->formatSelectedValue($field, $selected),
                'price'           => $line_price,
                'price_formatted' => $this->formatMoney($line_price),
            ];
        }

        if ($out_of_range_rule !== null) {
            $this->recordUnresolvedQuantityPricing($field_id, $field, $out_of_range_rule);
        }

        return null;
    }

    /**
     * @param array<string, mixed> $field
     * @return array{field_id: int, label: string, value: string, price: float, price_formatted: string}|null
     */
    private function resolveCustomPriceLine(array $field, mixed $selected, int $quantity): ?array {
        $field_id = (int) ($field['id'] ?? 0);
        $amount   = (float) wc_format_decimal((string) $selected);

        if ($field_id <= 0 || $amount <= 0) {
            return null;
        }

        $rule = is_array($field['pricing'][0] ?? null)
            ? $field['pricing'][0]
            : ['quantity_mode' => 'per_quantity'];

        $line_price = $amount * $this->quantityMultiplier($rule, $quantity);

        return [
            'field_id'        => $field_id,
            'label'           => (string) ($field['label'] ?? ''),
            'value'           => $this->formatMoney($amount),
            'price'           => $line_price,
            'price_formatted' => $this->formatMoney($line_price),
        ];
    }

    /**
     * @param array<string, mixed> $field
     * @return array{field_id: int, label: string, value: string, price: float, price_formatted: string}|null
     */
    private function resolveSingleOptionLine(
        array $field,
        string $option_value,
        float $base_price,
        int $quantity
    ): ?array {
        $field_id = (int) ($field['id'] ?? 0);
        $pricing  = $field['pricing'] ?? [];

        if ($field_id <= 0 || $option_value === '' || $pricing === []) {
            return null;
        }

        $out_of_range_rule = null;

        foreach ($pricing as $rule) {
            if ((string) ($rule['option_value'] ?? '') !== $option_value) {
                continue;
            }

            if (! $this->quantityRulesApply($rule, $quantity)) {
                // A rule exists for this exact option but not this quantity —
                // keep looking, another tier for the same option may match.
                $out_of_range_rule ??= $rule;
                continue;
            }

            $unit_price = $this->calculateRulePrice($base_price, $rule, $quantity);
            $line_price = $unit_price * $this->quantityMultiplier($rule, $quantity);

            return [
                'field_id'        => $field_id,
                'label'           => (string) ($field['label'] ?? ''),
                'value'           => $this->formatOptionLabel($field, $option_value),
                'price'           => $line_price,
                'price_formatted' => $this->formatMoney($line_price),
            ];
        }

        if ($out_of_range_rule !== null) {
            $this->recordUnresolvedQuantityPricing($field_id, $field, $out_of_range_rule);
        }

        return null;
    }

    /**
     * @param array<string, mixed> $field
     */
    public function formatSelectedValue(array $field, mixed $selected): string {
        if (is_array($selected)) {
            if ((string) ($field['type'] ?? '') === 'checkbox_group') {
                return $this->formatCheckboxGroupLabels($field, $selected);
            }

            return implode(', ', array_map('strval', $selected));
        }

        $type = (string) ($field['type'] ?? 'text');

        if ($type === 'checkbox') {
            return $this->isTruthySelection($selected) ? __('Yes', 'dhyan-product-options') : __('No', 'dhyan-product-options');
        }

        if (in_array($type, ['radio', 'dropdown', 'image_select'], true)) {
            return $this->formatOptionLabel($field, (string) $selected);
        }

        if ($type === 'custom_price') {
            $amount = (float) wc_format_decimal((string) $selected);

            return $amount > 0 ? $this->formatMoney($amount) : (string) $selected;
        }

        if ($type === 'file' && $this->field_types !== null) {
            $field_type = $this->field_types->get('file');

            if ($field_type !== null) {
                return $field_type->formatForCart($selected, $field);
            }
        }

        return (string) $selected;
    }

    /**
     * @param array<string, mixed> $field
     * @param array<int, mixed> $selected
     */
    private function formatCheckboxGroupLabels(array $field, array $selected): string {
        $labels = [];

        foreach ($selected as $value) {
            $label = $this->formatOptionLabel($field, (string) $value);

            if ($label !== '') {
                $labels[] = $label;
            }
        }

        return $labels !== [] ? implode(', ', $labels) : implode(', ', array_map('strval', $selected));
    }

    /**
     * @param array<string, mixed> $field
     */
    private function formatOptionLabel(array $field, string $selected_value): string {
        foreach ($field['options'] ?? [] as $option) {
            if (! is_array($option)) {
                continue;
            }

            if ((string) ($option['value'] ?? '') === $selected_value) {
                return (string) ($option['label'] ?? $selected_value);
            }
        }

        return $selected_value;
    }

    public function formatMoney(float $amount): string {
        if (function_exists('get_woocommerce_currency_symbol')) {
            $decimals     = function_exists('wc_get_price_decimals') ? wc_get_price_decimals() : 2;
            $decimal_sep  = function_exists('wc_get_price_decimal_separator') ? wc_get_price_decimal_separator() : '.';
            $thousand_sep = function_exists('wc_get_price_thousand_separator') ? wc_get_price_thousand_separator() : ',';

            return $this->currencySymbol() . number_format($amount, $decimals, $decimal_sep, $thousand_sep);
        }

        return number_format($amount, 2, '.', '');
    }

    public function currencySymbol(): string {
        if (! function_exists('get_woocommerce_currency_symbol')) {
            return '$';
        }

        return html_entity_decode(
            (string) get_woocommerce_currency_symbol(),
            ENT_QUOTES | ENT_HTML5,
            'UTF-8'
        );
    }

    public function parseMoney(string $formatted): float {
        if ($formatted === '') {
            return 0.0;
        }

        $decoded      = html_entity_decode($formatted, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $normalized   = wp_strip_all_tags($decoded);
        $decimal_sep  = function_exists('wc_get_price_decimal_separator') ? wc_get_price_decimal_separator() : '.';
        $thousand_sep = function_exists('wc_get_price_thousand_separator') ? wc_get_price_thousand_separator() : ',';
        $normalized   = str_replace($thousand_sep, '', $normalized);
        $normalized   = str_replace($decimal_sep, '.', $normalized);
        $normalized   = preg_replace('/[^\d.\-]/', '', $normalized) ?? '';

        return (float) wc_format_decimal($normalized);
    }

    /**
     * @param array<string, mixed> $rule
     */
    private function quantityMultiplier(array $rule, int $quantity): int {
        if ((string) ($rule['quantity_mode'] ?? 'per_quantity') === 'flat') {
            return 1;
        }

        return max(1, $quantity);
    }

    /**
     * @param array<string, mixed> $rule
     */
    private function calculateRulePrice(float $base_price, array $rule, int $quantity = 1): float {
        return $this->price_types->forRule($rule)->amount(
            $rule,
            $base_price,
            $quantity,
            fn (): array => $this->buildFormulaVariables($base_price, $quantity)
        );
    }

    /**
     * @param array<string, mixed> $field
     * @param array<string, mixed> $rule
     */
    private function recordUnresolvedQuantityPricing(int $field_id, array $field, array $rule): void {
        $min = isset($rule['min_quantity']) ? max(1, (int) $rule['min_quantity']) : null;
        $max = isset($rule['max_quantity']) && $rule['max_quantity'] !== null && $rule['max_quantity'] !== ''
            ? (int) $rule['max_quantity']
            : null;

        $this->unresolved_quantity_pricing[] = [
            'field_id'     => $field_id,
            'label'        => (string) ($field['label'] ?? ''),
            'min_quantity' => $min,
            'max_quantity' => $max,
        ];
    }

    /**
     * @param array<string, mixed> $rule
     */
    private function quantityRulesApply(array $rule, int $quantity): bool {
        $min = max(1, (int) ($rule['min_quantity'] ?? 1));

        if ($quantity < $min) {
            return false;
        }

        $max = $rule['max_quantity'] ?? null;

        if ($max !== null && $max !== '' && $quantity > (int) $max) {
            return false;
        }

        return true;
    }

    /**
     * @return array<string, float>
     */
    private function buildFormulaVariables(float $base_price, int $quantity): array {
        $variables = [
            'base' => $base_price,
            'qty'  => (float) max(1, $quantity),
        ];

        foreach ($this->current_fields as $field_id => $field) {
            $selected = $this->current_selection[ $field_id ] ?? $this->current_selection[ (string) $field_id ] ?? null;
            $variables[ 'field:' . $field_id ] = $this->numericSelectionValue($field, $selected);
        }

        return $variables;
    }

    /**
     * @param array<string, mixed> $field
     */
    private function numericSelectionValue(array $field, mixed $selected): float {
        $type = (string) ($field['type'] ?? '');

        if ($type === 'custom_price') {
            return max(0.0, (float) wc_format_decimal((string) $selected));
        }

        if ($type === 'checkbox') {
            return $this->isTruthySelection($selected) ? 1.0 : 0.0;
        }

        if (is_numeric($selected)) {
            return (float) $selected;
        }

        return 0.0;
    }

    /**
     * @param array<int, array<string, mixed>> $fields
     * @return array<int, array<string, mixed>>
     */
    private function indexFields(array $fields): array {
        $indexed = [];

        foreach ($fields as $field) {
            $field_id = (int) ($field['id'] ?? 0);

            if ($field_id > 0) {
                $indexed[ $field_id ] = $field;
            }
        }

        return $indexed;
    }

    private function hasSelection(mixed $selected, string $type): bool {
        if ($type === 'checkbox') {
            return $this->isTruthySelection($selected);
        }

        if ($type === 'checkbox_group') {
            return is_array($selected) && $selected !== [];
        }

        if ($type === 'custom_price') {
            return (float) wc_format_decimal((string) $selected) > 0;
        }

        if (is_array($selected)) {
            return $selected !== [];
        }

        return trim((string) $selected) !== '';
    }

    private function isTruthySelection(mixed $value): bool {
        if (is_bool($value)) {
            return $value;
        }

        $normalized = strtolower(trim((string) $value));

        return ! in_array($normalized, ['', '0', 'false', 'no', 'off'], true);
    }

    private function optionMatches(mixed $selected, ?string $option_value, string $type): bool {
        if ($option_value === null || $option_value === '') {
            return $this->hasSelection($selected, $type);
        }

        if ($type === 'checkbox') {
            return $this->isTruthySelection($selected);
        }

        return (string) $selected === $option_value;
    }
}
