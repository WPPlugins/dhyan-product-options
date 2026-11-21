<?php
/**
 * Multi-select checkbox group field type.
 *
 * @package SmartAddOns\Core\Fields\Types
 */

declare(strict_types=1);

namespace SmartAddOns\Core\Fields\Types;

use SmartAddOns\Core\Fields\AbstractFieldType;
use SmartAddOns\Core\Fields\Contracts\ValidationResult;

defined('ABSPATH') || exit;

class CheckboxGroupFieldType extends AbstractFieldType {

    public function type(): string {
        return 'checkbox_group';
    }

    /**
     * @param array<string, mixed> $field
     */
    public function sanitize(mixed $value, array $field): mixed {
        if (! is_array($value)) {
            return [];
        }

        $clean = [];

        foreach ($value as $item) {
            $sanitized = sanitize_text_field((string) $item);

            if ($sanitized !== '') {
                $clean[] = $sanitized;
            }
        }

        return array_values(array_unique($clean));
    }

    /**
     * @param array<string, mixed> $field
     * @param array<string, mixed> $context
     */
    public function validate(mixed $value, array $field, array $context = []): ValidationResult {
        $selected = is_array($value) ? $value : [];
        $field_id = (string) ($field['id'] ?? '');
        $label    = (string) ($field['label'] ?? __('Field', 'dhyan-product-options'));

        if ($this->isRequired($field) && $selected === []) {
            return ValidationResult::invalid([
                $field_id => sprintf(
                    /* translators: %s: field label */
                    __('%s is required.', 'dhyan-product-options'),
                    $label
                ),
            ]);
        }

        foreach ($selected as $item) {
            $result = $this->validateOptionValue($item, $field);

            if (! $result->isValid()) {
                return $result;
            }
        }

        return ValidationResult::valid();
    }

    /**
     * @param array<string, mixed> $field
     */
    public function formatForCart(mixed $value, array $field): string {
        if (! is_array($value) || $value === []) {
            return '';
        }

        $labels = [];

        foreach ($value as $selected_value) {
            $selected_value = (string) $selected_value;

            foreach ($field['options'] ?? [] as $option) {
                if (! is_array($option)) {
                    continue;
                }

                if ((string) ($option['value'] ?? '') === $selected_value) {
                    $labels[] = (string) ($option['label'] ?? $selected_value);
                    break;
                }
            }
        }

        return $labels !== [] ? implode(', ', $labels) : implode(', ', array_map('strval', $value));
    }

    public function adminSchema(): array {
        return $this->baseAdminSchema(__('Checkboxes', 'dhyan-product-options'), true);
    }
}
