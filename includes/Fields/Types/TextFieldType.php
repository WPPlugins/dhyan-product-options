<?php
/**
 * Single-line text field type.
 *
 * @package SmartAddOns\Core\Fields\Types
 */

declare(strict_types=1);

namespace SmartAddOns\Core\Fields\Types;

use SmartAddOns\Core\Fields\AbstractFieldType;
use SmartAddOns\Core\Fields\Contracts\ValidationResult;

defined('ABSPATH') || exit;

class TextFieldType extends AbstractFieldType {

    public function type(): string {
        return 'text';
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
        return (string) $value;
    }

    /**
     * @param array<string, mixed> $field
     * @param array<string, mixed> $context
     */
    public function validate(mixed $value, array $field, array $context = []): ValidationResult {
        $required = $this->validateRequired($value, $field, $this->type());

        if (! $required->isValid()) {
            return $required;
        }

        return $this->validateInputRules($value, $field, $context);
    }

    public function adminSchema(): array {
        return $this->baseAdminSchema(__('Text', 'dhyan-product-options'));
    }
}
