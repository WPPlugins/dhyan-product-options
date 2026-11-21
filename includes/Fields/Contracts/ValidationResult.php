<?php
/**
 * Field validation outcome.
 *
 * @package SmartAddOns\Core\Fields\Contracts
 */

declare(strict_types=1);

namespace SmartAddOns\Core\Fields\Contracts;

defined('ABSPATH') || exit;

class ValidationResult {

    /**
     * @param array<string, string> $errors Field-level error messages keyed by field name or code.
     */
    private function __construct(
        private bool $valid,
        private array $errors = []
    ) {}

    public static function valid(): self {
        return new self(true);
    }

    /**
     * @param array<string, string> $errors
     */
    public static function invalid(array $errors): self {
        return new self(false, $errors);
    }

    public function isValid(): bool {
        return $this->valid;
    }

    /**
     * @return array<string, string>
     */
    public function errors(): array {
        return $this->errors;
    }
}
