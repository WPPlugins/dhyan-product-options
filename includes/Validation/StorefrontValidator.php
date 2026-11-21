<?php
/**
 * Storefront field sanitization and validation.
 *
 * @package SmartAddOns\Core\Validation
 */

declare(strict_types=1);

namespace SmartAddOns\Core\Validation;

use SmartAddOns\Core\Fields\Contracts\ValidationResult;
use SmartAddOns\Core\Fields\FieldTypeRegistry;

defined('ABSPATH') || exit;

class StorefrontValidator {

    public function __construct(private FieldTypeRegistry $field_types) {}

    /**
     * @param array<string, mixed> $field
     * @param array<string, mixed> $context
     */
    public function validateField(array $field, mixed $value, array $context = []): ValidationResult {
        $type = $this->field_types->get((string) ($field['type'] ?? ''));

        if ($type === null) {
            $field_id = (string) ($field['id'] ?? '');

            return ValidationResult::invalid([
                $field_id => __('This add-on field type is not supported.', 'dhyan-product-options'),
            ]);
        }

        return $type->validate($value, $field, $context);
    }

    /**
     * @param array<string, mixed> $field
     */
    public function sanitizeField(array $field, mixed $value): mixed {
        $type = $this->field_types->get((string) ($field['type'] ?? ''));

        if ($type === null) {
            return is_array($value)
                ? array_map('sanitize_text_field', $value)
                : sanitize_text_field((string) $value);
        }

        return $type->sanitize($value, $field);
    }
}
