<?php
/**
 * Boolean checkbox field type.
 *
 * @package SmartAddOns\Core\Fields\Types
 */

declare(strict_types=1);

namespace SmartAddOns\Core\Fields\Types;

use SmartAddOns\Core\Fields\AbstractFieldType;
use SmartAddOns\Core\Fields\Contracts\ValidationResult;

defined('ABSPATH') || exit;

class CheckboxFieldType extends AbstractFieldType {

    public function type(): string {
        return 'checkbox';
    }

    /**
     * @param array<string, mixed> $field
     */
    public function sanitize(mixed $value, array $field): mixed {
        return $this->isTruthy($value) ? '1' : '0';
    }

    /**
     * @param array<string, mixed> $field
     */
    public function formatForCart(mixed $value, array $field): string {
        return $this->isTruthy($value) ? __('Yes', 'dhyan-product-options') : __('No', 'dhyan-product-options');
    }

    /**
     * @param array<string, mixed> $field
     * @param array<string, mixed> $context
     */
    public function validate(mixed $value, array $field, array $context = []): ValidationResult {
        return $this->validateRequired($value, $field, $this->type());
    }

    public function adminSchema(): array {
        return $this->baseAdminSchema(__('Checkbox (toggle)', 'dhyan-product-options'));
    }
}
