<?php
/**
 * Date picker field type.
 *
 * @package SmartAddOns\Core\Fields\Types
 */

declare(strict_types=1);

namespace SmartAddOns\Core\Fields\Types;

use SmartAddOns\Core\Fields\AbstractFieldType;
use SmartAddOns\Core\Fields\Contracts\ValidationResult;

defined('ABSPATH') || exit;

class DateFieldType extends AbstractFieldType {

    public function type(): string {
        return 'date';
    }

    /**
     * @param array<string, mixed> $field
     */
    public function sanitize(mixed $value, array $field): mixed {
        unset($field);

        $value = sanitize_text_field((string) $value);

        if ($value === '') {
            return '';
        }

        return $this->normalizeDate($value) ?? '';
    }

    /**
     * @param array<string, mixed> $field
     */
    public function formatForCart(mixed $value, array $field): string {
        unset($field);

        $normalized = $this->normalizeDate((string) $value);

        if ($normalized === null) {
            return (string) $value;
        }

        $timestamp = strtotime($normalized . ' 00:00:00');

        if ($timestamp === false) {
            return $normalized;
        }

        return wp_date(get_option('date_format', 'F j, Y'), $timestamp);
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
        $normalized = $this->normalizeDate($text);

        if ($normalized === null) {
            return ValidationResult::invalid([
                $field_id => sprintf(
                    /* translators: %s: field label */
                    __('%s must be a valid date.', 'dhyan-product-options'),
                    $label
                ),
            ]);
        }

        $settings = is_array($field['settings']['date'] ?? null) ? $field['settings']['date'] : [];
        $min_date = $this->normalizeDate((string) ($settings['min_date'] ?? ''));
        $max_date = $this->normalizeDate((string) ($settings['max_date'] ?? ''));

        if ($min_date !== null && $normalized < $min_date) {
            return ValidationResult::invalid([
                $field_id => sprintf(
                    /* translators: 1: field label, 2: earliest allowed date */
                    __('%1$s must be on or after %2$s.', 'dhyan-product-options'),
                    $label,
                    $this->formatDateForMessage($min_date)
                ),
            ]);
        }

        if ($max_date !== null && $normalized > $max_date) {
            return ValidationResult::invalid([
                $field_id => sprintf(
                    /* translators: 1: field label, 2: latest allowed date */
                    __('%1$s must be on or before %2$s.', 'dhyan-product-options'),
                    $label,
                    $this->formatDateForMessage($max_date)
                ),
            ]);
        }

        return ValidationResult::valid();
    }

    public function adminSchema(): array {
        return array_merge(
            $this->baseAdminSchema(__('Date', 'dhyan-product-options')),
            [
                'supports_date_settings' => true,
            ]
        );
    }

    private function normalizeDate(string $value): ?string {
        $value = trim($value);

        if ($value === '') {
            return null;
        }

        $date = \DateTimeImmutable::createFromFormat('Y-m-d', $value);

        if ($date === false) {
            return null;
        }

        $errors = \DateTimeImmutable::getLastErrors();

        if (is_array($errors) && ($errors['warning_count'] > 0 || $errors['error_count'] > 0)) {
            return null;
        }

        return $date->format('Y-m-d');
    }

    private function formatDateForMessage(string $iso_date): string {
        $timestamp = strtotime($iso_date . ' 00:00:00');

        if ($timestamp === false) {
            return $iso_date;
        }

        return wp_date(get_option('date_format', 'F j, Y'), $timestamp);
    }
}
