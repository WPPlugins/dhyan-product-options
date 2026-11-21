<?php
/**
 * Customer-defined price field type.
 *
 * @package SmartAddOns\Core\Fields\Types
 */

declare(strict_types=1);

namespace SmartAddOns\Core\Fields\Types;

use SmartAddOns\Core\Fields\AbstractFieldType;
use SmartAddOns\Core\Fields\Contracts\ValidationResult;

defined('ABSPATH') || exit;

class CustomPriceFieldType extends AbstractFieldType {

    public function type(): string {
        return 'custom_price';
    }

    /**
     * @param array<string, mixed> $field
     */
    public function sanitize(mixed $value, array $field): mixed {
        unset($field);

        $normalized = wc_format_decimal((string) $value);

        return $normalized === '' ? '' : $normalized;
    }

    /**
     * @param array<string, mixed> $field
     */
    public function formatForCart(mixed $value, array $field): string {
        unset($field);

        $amount = (float) $value;

        if ($amount <= 0) {
            return (string) $value;
        }

        return html_entity_decode(
            wp_strip_all_tags(wc_price($amount)),
            ENT_QUOTES | ENT_HTML5,
            'UTF-8'
        );
    }

    /**
     * @param array<string, mixed> $field
     * @param array<string, mixed> $context
     */
    public function validate(mixed $value, array $field, array $context = []): ValidationResult {
        unset($context);

        $required = $this->validateRequired($value, $field, $this->type());

        if (! $required->isValid()) {
            return $required;
        }

        $text = trim((string) $value);

        if ($text === '') {
            return ValidationResult::valid();
        }

        $field_id = (string) ($field['id'] ?? '');
        $label    = (string) ($field['label'] ?? __('Field', 'dhyan-product-options'));
        $amount   = (float) wc_format_decimal($text);

        if ($amount <= 0) {
            return ValidationResult::invalid([
                $field_id => sprintf(
                    /* translators: %s: field label */
                    __('%s must be a valid amount.', 'dhyan-product-options'),
                    $label
                ),
            ]);
        }

        $settings = is_array($field['settings']['custom_price'] ?? null) ? $field['settings']['custom_price'] : [];
        $bounds   = $this->resolveBounds($settings);

        if ($bounds['min'] !== null && $amount < $bounds['min']) {
            return ValidationResult::invalid([
                $field_id => sprintf(
                    /* translators: 1: field label, 2: minimum amount */
                    __('%1$s must be at least %2$s.', 'dhyan-product-options'),
                    $label,
                    $this->formatMoney($bounds['min'])
                ),
            ]);
        }

        if ($bounds['max'] !== null && $amount > $bounds['max']) {
            return ValidationResult::invalid([
                $field_id => sprintf(
                    /* translators: 1: field label, 2: maximum amount */
                    __('%1$s must be no more than %2$s.', 'dhyan-product-options'),
                    $label,
                    $this->formatMoney($bounds['max'])
                ),
            ]);
        }

        return ValidationResult::valid();
    }

    public function adminSchema(): array {
        return array_merge(
            $this->baseAdminSchema(__('Customer-defined price', 'dhyan-product-options')),
            [
                'supports_custom_price_settings' => true,
            ]
        );
    }

    /**
     * @param array<string, mixed> $settings
     * @return array{min: float|null, max: float|null}
     */
    private function resolveBounds(array $settings): array {
        $min = isset($settings['min_price']) && $settings['min_price'] !== ''
            ? (float) wc_format_decimal((string) $settings['min_price'])
            : null;
        $max = isset($settings['max_price']) && $settings['max_price'] !== ''
            ? (float) wc_format_decimal((string) $settings['max_price'])
            : null;

        return [
            'min' => $min,
            'max' => $max,
        ];
    }

    private function formatMoney(float $amount): string {
        return html_entity_decode(
            wp_strip_all_tags(wc_price($amount)),
            ENT_QUOTES | ENT_HTML5,
            'UTF-8'
        );
    }
}
