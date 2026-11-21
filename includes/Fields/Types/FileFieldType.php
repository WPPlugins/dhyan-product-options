<?php
/**
 * File upload field type.
 *
 * @package SmartAddOns\Core\Fields\Types
 */

declare(strict_types=1);

namespace SmartAddOns\Core\Fields\Types;

use SmartAddOns\Core\Fields\AbstractFieldType;
use SmartAddOns\Core\Fields\Contracts\ValidationResult;
use SmartAddOns\Core\Upload\UploadTokenStore;

defined('ABSPATH') || exit;

class FileFieldType extends AbstractFieldType {

    public function __construct(private UploadTokenStore $token_store) {}

    public function type(): string {
        return 'file';
    }

    /**
     * @param array<string, mixed> $field
     */
    public function sanitize(mixed $value, array $field): mixed {
        $token = sanitize_text_field((string) $value);

        if ($token === '') {
            return '';
        }

        if (preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $token) !== 1) {
            return '';
        }

        return $token;
    }

    /**
     * @param array<string, mixed> $field
     */
    public function formatForCart(mixed $value, array $field): string {
        unset($field);

        $token = (string) $value;

        if ($token === '') {
            return '';
        }

        $data = $this->token_store->get($token);

        if ($data === null) {
            return $token;
        }

        return (string) ($data['original_name'] ?? $token);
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

        $token = trim((string) $value);

        if ($token === '') {
            return ValidationResult::valid();
        }

        $field_id   = (int) ($field['id'] ?? 0);
        $session_id = (string) ($context['session_id'] ?? '');

        if (! $this->token_store->validateForField($token, $field_id, $session_id)) {
            $field_key = (string) $field_id;
            $label     = (string) ($field['label'] ?? __('Field', 'dhyan-product-options'));

            return ValidationResult::invalid([
                $field_key => sprintf(
                    /* translators: %s: field label */
                    __('Please upload a valid file for %s.', 'dhyan-product-options'),
                    $label
                ),
            ]);
        }

        return ValidationResult::valid();
    }

    public function adminSchema(): array {
        return array_merge(
            $this->baseAdminSchema(__('File upload', 'dhyan-product-options')),
            [
                'supports_upload_settings' => true,
            ]
        );
    }
}
