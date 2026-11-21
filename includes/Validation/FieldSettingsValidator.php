<?php
/**
 * Text field validation rules stored in field settings.
 *
 * @package SmartAddOns\Core\Validation
 */

declare(strict_types=1);

namespace SmartAddOns\Core\Validation;

defined('ABSPATH') || exit;

class FieldSettingsValidator {

    private const TEXT_TYPES = ['text', 'textarea'];

    private const FILE_TYPE = 'file';

    private const DATE_TYPE = 'date';

    private const CUSTOM_PRICE_TYPE = 'custom_price';

    private const ALLOWED_FORMATS = ['none', 'email', 'numeric', 'decimal'];

    private const ALLOWED_UPLOAD_PRESETS = ['images', 'documents', 'images_documents', 'custom'];

    /**
     * @param array<string, mixed> $settings
     * @return array<string, mixed>
     */
    public function sanitize(array $settings, string $field_type): array {
        if ($field_type === self::FILE_TYPE) {
            return $this->sanitizeUploadSettings($settings);
        }

        if ($field_type === self::DATE_TYPE) {
            return $this->sanitizeDateSettings($settings);
        }

        if ($field_type === self::CUSTOM_PRICE_TYPE) {
            return $this->sanitizeCustomPriceSettings($settings);
        }

        if (! in_array($field_type, self::TEXT_TYPES, true)) {
            return [];
        }

        $validation = is_array($settings['validation'] ?? null) ? $settings['validation'] : $settings;
        $format     = sanitize_key((string) ($validation['format'] ?? 'none'));

        if (! in_array($format, self::ALLOWED_FORMATS, true)) {
            $format = 'none';
        }

        $min_length = isset($validation['min_length']) && $validation['min_length'] !== ''
            ? max(0, absint($validation['min_length']))
            : null;
        $max_length = isset($validation['max_length']) && $validation['max_length'] !== ''
            ? max(0, absint($validation['max_length']))
            : null;

        if ($min_length !== null && $max_length !== null && $min_length > $max_length) {
            $max_length = $min_length;
        }

        $pattern = sanitize_text_field((string) ($validation['pattern'] ?? ''));

        if ($pattern !== '' && @preg_match('#' . $pattern . '#u', '') === false) {
            $pattern = '';
        }

        return [
            'validation' => array_filter([
                'min_length' => $min_length,
                'max_length' => $max_length,
                'format'     => $format,
                'pattern'    => $pattern !== '' ? $pattern : null,
            ], static fn (mixed $value): bool => $value !== null && $value !== ''),
        ];
    }

    /**
     * @param array<string, mixed> $field
     */
    public function validate(mixed $value, array $field): ?string {
        $type = (string) ($field['type'] ?? '');

        if (! in_array($type, self::TEXT_TYPES, true)) {
            return null;
        }

        $text = (string) $value;

        if (trim($text) === '') {
            return null;
        }

        $settings   = is_array($field['settings'] ?? null) ? $field['settings'] : [];
        $validation = is_array($settings['validation'] ?? null) ? $settings['validation'] : [];

        if ($validation === []) {
            return null;
        }

        $label = (string) ($field['label'] ?? __('Field', 'dhyan-product-options'));
        $length = function_exists('mb_strlen') ? mb_strlen($text) : strlen($text);

        if (isset($validation['min_length']) && $length < (int) $validation['min_length']) {
            return sprintf(
                /* translators: 1: field label, 2: minimum characters */
                __('%1$s must be at least %2$d characters.', 'dhyan-product-options'),
                $label,
                (int) $validation['min_length']
            );
        }

        if (isset($validation['max_length']) && (int) $validation['max_length'] > 0 && $length > (int) $validation['max_length']) {
            return sprintf(
                /* translators: 1: field label, 2: maximum characters */
                __('%1$s must be no more than %2$d characters.', 'dhyan-product-options'),
                $label,
                (int) $validation['max_length']
            );
        }

        $format = (string) ($validation['format'] ?? 'none');

        if ($format === 'email' && ! is_email($text)) {
            return sprintf(
                /* translators: %s: field label */
                __('%s must be a valid email address.', 'dhyan-product-options'),
                $label
            );
        }

        if ($format === 'numeric' && ! preg_match('/^-?\d+$/', $text)) {
            return sprintf(
                /* translators: %s: field label */
                __('%s must be a whole number.', 'dhyan-product-options'),
                $label
            );
        }

        if ($format === 'decimal' && ! is_numeric($text)) {
            return sprintf(
                /* translators: %s: field label */
                __('%s must be a number.', 'dhyan-product-options'),
                $label
            );
        }

        $pattern = (string) ($validation['pattern'] ?? '');

        if ($pattern !== '' && @preg_match('#' . $pattern . '#u', $text) !== 1) {
            return sprintf(
                /* translators: %s: field label */
                __('%s format is invalid.', 'dhyan-product-options'),
                $label
            );
        }

        return null;
    }

    /**
     * @param array<string, mixed> $settings
     * @return array<string, mixed>
     */
    private function sanitizeCustomPriceSettings(array $settings): array {
        $custom_price = is_array($settings['custom_price'] ?? null) ? $settings['custom_price'] : $settings;
        $min_price    = $this->sanitizeMoneyLimit($custom_price['min_price'] ?? null);
        $max_price    = $this->sanitizeMoneyLimit($custom_price['max_price'] ?? null);

        if ($min_price !== null && $max_price !== null && $min_price > $max_price) {
            $max_price = $min_price;
        }

        return [
            'custom_price' => array_filter([
                'min_price' => $min_price,
                'max_price' => $max_price,
            ], static fn (mixed $value): bool => $value !== null && $value !== ''),
        ];
    }

    private function sanitizeMoneyLimit(mixed $value): ?string {
        if ($value === null || $value === '') {
            return null;
        }

        $normalized = wc_format_decimal((string) $value);

        return $normalized === '' || (float) $normalized < 0 ? null : $normalized;
    }

    /**
     * @param array<string, mixed> $settings
     * @return array<string, mixed>
     */
    private function sanitizeDateSettings(array $settings): array {
        $date     = is_array($settings['date'] ?? null) ? $settings['date'] : $settings;
        $min_date = $this->sanitizeIsoDate((string) ($date['min_date'] ?? ''));
        $max_date = $this->sanitizeIsoDate((string) ($date['max_date'] ?? ''));

        if ($min_date !== null && $max_date !== null && $min_date > $max_date) {
            $max_date = $min_date;
        }

        return [
            'date' => array_filter([
                'min_date' => $min_date,
                'max_date' => $max_date,
            ], static fn (mixed $value): bool => $value !== null && $value !== ''),
        ];
    }

    private function sanitizeIsoDate(string $value): ?string {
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

    /**
     * @param array<string, mixed> $settings
     * @return array<string, mixed>
     */
    private function sanitizeUploadSettings(array $settings): array {
        $upload = is_array($settings['upload'] ?? null) ? $settings['upload'] : $settings;
        $preset = sanitize_key((string) ($upload['allowed_preset'] ?? 'images_documents'));

        if (! in_array($preset, self::ALLOWED_UPLOAD_PRESETS, true)) {
            $preset = 'images_documents';
        }

        $max_size_mb = isset($upload['max_size_mb']) ? absint($upload['max_size_mb']) : 5;
        $max_size_mb = max(1, min(50, $max_size_mb));

        $extensions = [];

        if ($preset === 'custom' && is_array($upload['extensions'] ?? null)) {
            foreach ($upload['extensions'] as $extension) {
                $normalized = strtolower(ltrim(sanitize_key((string) $extension), '.'));

                if ($normalized !== '' && preg_match('/^[a-z0-9]{1,8}$/', $normalized) === 1) {
                    $extensions[] = $normalized;
                }
            }

            $extensions = array_values(array_unique($extensions));
        }

        return [
            'upload' => array_filter([
                'max_size_mb'     => $max_size_mb,
                'allowed_preset'  => $preset,
                'extensions'      => $extensions !== [] ? $extensions : null,
            ], static fn (mixed $value): bool => $value !== null && $value !== []),
        ];
    }
}
