<?php
/**
 * Contract for pluggable add-on field types.
 *
 * @package SmartAddOns\Core\Fields\Contracts
 */

declare(strict_types=1);

namespace SmartAddOns\Core\Fields\Contracts;

defined('ABSPATH') || exit;

interface FieldTypeInterface {

    public function type(): string;

    /**
     * @param array<string, mixed> $field
     */
    public function sanitize(mixed $value, array $field): mixed;

    /**
     * @param array<string, mixed> $field
     * @param array<string, mixed> $context
     */
    public function validate(mixed $value, array $field, array $context = []): ValidationResult;

    /**
     * @param array<string, mixed> $field
     */
    public function formatForDisplay(mixed $value, array $field): string;

    /**
     * @param array<string, mixed> $field
     */
    public function formatForCart(mixed $value, array $field): string;

    /**
     * Metadata consumed by the admin builder and REST field-types endpoint.
     *
     * @return array<string, mixed>
     */
    public function adminSchema(): array;
}
