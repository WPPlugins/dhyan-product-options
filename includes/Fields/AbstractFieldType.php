<?php
/**
 * Base implementation shared by add-on field types.
 *
 * @package SmartAddOns\Core\Fields
 */

declare(strict_types=1);

namespace SmartAddOns\Core\Fields;

use SmartAddOns\Core\Fields\Contracts\FieldTypeInterface;
use SmartAddOns\Core\Fields\Contracts\ValidationResult;

defined('ABSPATH') || exit;

abstract class AbstractFieldType implements FieldTypeInterface {

    /**
     * @param array<string, mixed> $field
     * @param array<string, mixed> $context
     */
    protected function validateInputRules(mixed $value, array $field, array $context = []): ValidationResult {
        unset($context);

        $validator = new \SmartAddOns\Core\Validation\FieldSettingsValidator();
        $message   = $validator->validate($value, $field);

        if ($message === null) {
            return ValidationResult::valid();
        }

        return ValidationResult::invalid([
            (string) ($field['id'] ?? '') => $message,
        ]);
    }

    /**
     * @param array<string, mixed> $field
     * @param array<string, mixed> $context
     */
    public function validate(mixed $value, array $field, array $context = []): ValidationResult {
        return ValidationResult::valid();
    }

    /**
     * @param array<string, mixed> $field
     */
    public function formatForDisplay(mixed $value, array $field): string {
        return $this->formatForCart($value, $field);
    }

    /**
     * @return array<string, mixed>
     */
    protected function baseAdminSchema(string $label, bool $supports_options = false): array {
        return [
            'label'            => $label,
            'supports_options' => $supports_options,
            'supports_pricing' => true,
            'component'        => $this->type(),
        ];
    }

    protected function isTruthy(mixed $value): bool {
        if (is_bool($value)) {
            return $value;
        }

        $normalized = strtolower(trim((string) $value));

        return ! in_array($normalized, ['', '0', 'false', 'no', 'off'], true);
    }

    /**
     * @param array<string, mixed> $field
     */
    protected function isRequired(array $field): bool {
        if (! empty($field['required'])) {
            return true;
        }

        $settings = $field['settings'] ?? [];

        return is_array($settings) && ! empty($settings['required']);
    }

    /**
     * @param array<string, mixed> $field
     */
    protected function validateRequired(mixed $value, array $field, string $type): ValidationResult {
        if (! $this->isRequired($field)) {
            return ValidationResult::valid();
        }

        $field_id = (string) ($field['id'] ?? '');
        $label    = (string) ($field['label'] ?? __('Field', 'dhyan-product-options'));

        if ($type === 'checkbox') {
            if (! $this->isTruthy($value)) {
                return ValidationResult::invalid([
                    $field_id => sprintf(
                        /* translators: %s: field label */
                        __('%s is required.', 'dhyan-product-options'),
                        $label
                    ),
                ]);
            }

            return ValidationResult::valid();
        }

        if (trim((string) $value) === '') {
            return ValidationResult::invalid([
                $field_id => sprintf(
                    /* translators: %s: field label */
                    __('%s is required.', 'dhyan-product-options'),
                    $label
                ),
            ]);
        }

        return ValidationResult::valid();
    }

    /**
     * @param array<string, mixed> $field
     */
    protected function validateOptionValue(mixed $value, array $field): ValidationResult {
        $selected = trim((string) $value);

        if ($selected === '') {
            return ValidationResult::valid();
        }

        $allowed = [];

        foreach ($field['options'] ?? [] as $option) {
            if (! is_array($option)) {
                continue;
            }

            $allowed[] = (string) ($option['value'] ?? '');
        }

        if ($allowed !== [] && ! in_array($selected, $allowed, true)) {
            $field_id = (string) ($field['id'] ?? '');
            $label    = (string) ($field['label'] ?? __('Field', 'dhyan-product-options'));

            return ValidationResult::invalid([
                $field_id => sprintf(
                    /* translators: %s: field label */
                    __('Invalid option selected for %s.', 'dhyan-product-options'),
                    $label
                ),
            ]);
        }

        return ValidationResult::valid();
    }
}
