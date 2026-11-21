<?php
/**
 * Base field type for radio and dropdown option lists.
 *
 * @package SmartAddOns\Core\Fields
 */

declare(strict_types=1);

namespace SmartAddOns\Core\Fields;

use SmartAddOns\Core\Fields\Contracts\ValidationResult;

defined('ABSPATH') || exit;

abstract class AbstractOptionFieldType extends AbstractFieldType {

    /**
     * @param array<string, mixed> $field
     * @param array<string, mixed> $context
     */
    public function validate(mixed $value, array $field, array $context = []): ValidationResult {
        $required = $this->validateRequired($value, $field, $this->type());

        if (! $required->isValid()) {
            return $required;
        }

        return $this->validateOptionValue($value, $field);
    }

    /**
     * @param array<string, mixed> $field
     */
    public function sanitize(mixed $value, array $field): mixed {
        return sanitize_text_field((string) $value);
    }

    /**
     * @param array<string, mixed> $field
     */
    public function formatForCart(mixed $value, array $field): string {
        $selected = (string) $value;

        foreach ($field['options'] ?? [] as $option) {
            if (! is_array($option)) {
                continue;
            }

            if ((string) ($option['value'] ?? '') === $selected) {
                return (string) ($option['label'] ?? $selected);
            }
        }

        return $selected;
    }
}
