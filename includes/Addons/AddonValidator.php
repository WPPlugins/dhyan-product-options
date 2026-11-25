<?php
/**
 * Add-on input validation.
 *
 * @package SmartAddOns\Core\Addons
 */

declare(strict_types=1);

namespace SmartAddOns\Core\Addons;

use SmartAddOns\Core\Extensions\GroupSettings\GroupSettingRegistry;
use SmartAddOns\Core\Extensions\PriceTypes\PriceTypeRegistry;
use SmartAddOns\Core\Fields\FieldTypeRegistry;

defined('ABSPATH') || exit;

class AddonValidator {

    private const ALLOWED_SCOPES = ['product', 'category', 'global'];

    public const DEFAULT_PRIORITY = 10;

    /** Upper bound for a group's display order (stored in a smallint column). */
    public const MAX_PRIORITY = 9999;

    private const OPTION_COLOR_PATTERN = '/^#[0-9a-f]{6}$/i';

    private ?string $last_error = null;

    /** @var list<string> */
    private array $unavailable_price_types = [];

    private PriceTypeRegistry $price_types;

    private GroupSettingRegistry $group_settings;

    /**
     * @param PriceTypeRegistry|null    $price_types    Defaults to the core types (fixed, percentage).
     * @param GroupSettingRegistry|null $group_settings Defaults to the core settings (display: stacked layout).
     */
    public function __construct(
        private FieldTypeRegistry $field_types,
        ?PriceTypeRegistry $price_types = null,
        ?GroupSettingRegistry $group_settings = null
    ) {
        $this->price_types    = $price_types ?? PriceTypeRegistry::createDefault();
        $this->group_settings = $group_settings ?? GroupSettingRegistry::createDefault();
    }

    /**
     * Last validation error from sanitizeFieldPayload(), if any.
     */
    public function getLastError(): ?string {
        return $this->last_error;
    }

    /**
     * Whether a string is a supported option swatch hex color (#RRGGBB).
     */
    public static function isValidOptionColor(string $color): bool {
        return (bool) preg_match(self::OPTION_COLOR_PATTERN, $color);
    }

    /**
     * Group display order: lower numbers render first when several groups
     * apply to the same product. Blank or non-numeric input falls back to
     * the default; negatives clamp to 0 and large values to MAX_PRIORITY.
     */
    public static function sanitizePriority(mixed $priority): int {
        if (is_string($priority)) {
            $priority = trim($priority);
        }

        if (! is_numeric($priority)) {
            return self::DEFAULT_PRIORITY;
        }

        return max(0, min(self::MAX_PRIORITY, (int) $priority));
    }

    /**
     * @param array<string, mixed>      $payload Incoming group.
     * @param array<string, mixed>|null $stored  The stored group when updating (getGroupById()); its
     *                                           settings that this site does not understand are kept.
     * @param bool                      $import  From an import file: such settings are kept from the file.
     * @return array<string, mixed>|null
     */
    public function sanitizeGroupPayload(array $payload, ?array $stored = null, bool $import = false): ?array {
        $name = sanitize_text_field((string) ($payload['name'] ?? ''));

        if ($name === '') {
            return null;
        }

        $scope = sanitize_key((string) ($payload['scope'] ?? 'product'));

        if (! in_array($scope, self::ALLOWED_SCOPES, true)) {
            $scope = 'product';
        }

        // An update without "status" keeps the stored one (batch plan P10, seen
        // on the demo 2026-11-25): before, a name-only PATCH made an inactive
        // group live. A new group without "status" is still active.
        $status = $payload['status'] ?? ($stored['status'] ?? 'active');

        return [
            'name'        => $name,
            'description' => sanitize_textarea_field((string) ($payload['description'] ?? '')),
            'priority'    => self::sanitizePriority($payload['priority'] ?? null),
            'status'      => in_array($status, ['active', 'inactive', 'draft', 'template'], true)
                ? (string) $status
                : 'active',
            'scope'       => $scope,
            'settings'    => $this->sanitizeGroupSettings(
                is_array($payload['settings'] ?? null) ? $payload['settings'] : [],
                is_array($stored['settings'] ?? null) ? $stored['settings'] : [],
                $import
            ),
        ];
    }

    /**
     * @param array<string, mixed> $settings
     * @param array<string, mixed> $stored
     * @return array<string, mixed>
     */
    private function sanitizeGroupSettings(array $settings, array $stored, bool $import): array {
        $sanitizer = new GroupSettingsSanitizer($this->group_settings);

        return $import ? $sanitizer->sanitizeImported($settings) : $sanitizer->sanitize($settings, $stored);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function sanitizeFieldPayload(array $payload): ?array {
        $this->last_error = null;

        $label = sanitize_text_field((string) ($payload['label'] ?? ''));
        $name  = sanitize_key((string) ($payload['name'] ?? sanitize_title($label)));

        if ($label === '' || $name === '') {
            return null;
        }

        $type = sanitize_key((string) ($payload['type'] ?? 'checkbox'));

        if (! $this->field_types->has($type)) {
            $type = 'checkbox';
        }

        $options = [];

        if (isset($payload['options']) && is_array($payload['options'])) {
            foreach ($payload['options'] as $option) {
                if (! is_array($option)) {
                    continue;
                }

                $value = sanitize_text_field((string) ($option['value'] ?? ''));
                $opt_label = sanitize_text_field((string) ($option['label'] ?? $value));

                if ($value === '') {
                    continue;
                }

                $option_row = [
                    'value' => $value,
                    'label' => $opt_label,
                ];

                if ($type === 'image_select') {
                    $image_id = absint($option['image_id'] ?? 0);

                    if ($image_id > 0 && wp_attachment_is_image($image_id)) {
                        $option_row['image_id'] = $image_id;
                    }

                    if (array_key_exists('color', $option) && $option['color'] !== null && $option['color'] !== '') {
                        $color = sanitize_text_field((string) $option['color']);

                        if (! self::isValidOptionColor($color)) {
                            $this->last_error = sprintf(
                                /* translators: %s: option label */
                                __('Invalid color for option "%s". Use a 6-digit hex value like #1a1a1a.', 'dhyan-product-options'),
                                $opt_label !== '' ? $opt_label : $value
                            );

                            return null;
                        }

                        // Normalized lowercase so mixed-case input stores consistently.
                        $option_row['color'] = strtolower($color);
                    }
                }

                $options[] = $option_row;
            }
        }

        $result = [
            'name'        => $name,
            'label'       => $label,
            'type'        => $type,
            'description' => sanitize_textarea_field((string) ($payload['description'] ?? '')),
            'placeholder' => sanitize_text_field((string) ($payload['placeholder'] ?? '')),
            'required'    => ! empty($payload['required']) ? 1 : 0,
            'sort_order'  => absint($payload['sort_order'] ?? 0),
            'status'      => ($payload['status'] ?? 'active') === 'inactive' ? 'inactive' : 'active',
            'options_json' => wp_json_encode($options),
        ];

        if (isset($payload['id']) && absint($payload['id']) > 0) {
            $result['id'] = absint($payload['id']);
        }

        return $result;
    }

    /**
     * @param array<string, mixed> $settings
     * @return array<string, mixed>
     */
    public function sanitizeFieldSettings(array $settings, string $field_type): array {
        return (new \SmartAddOns\Core\Validation\FieldSettingsValidator())->sanitize($settings, $field_type);
    }

    /**
     * Price types in the last sanitizePricingPayload() request that are not
     * registered on this site and had no stored row to keep (D-14A S4).
     *
     * @return list<string>
     */
    public function getUnavailablePriceTypes(): array {
        return $this->unavailable_price_types;
    }

    /**
     * D-14A S4 decision C (R4): a row whose price type is not registered here
     * (formula without Dhyan Product Options Pro) is never turned into another type.
     * - Saving ($stored_rows given): the stored row is kept as it is, for its
     *   option, whatever the request says. It goes only when the merchant
     *   removes the field or that option.
     * - Importing ($import): the row is kept from the file.
     * - Otherwise the row is left out and its type is reported by
     *   getUnavailablePriceTypes(), so the caller can refuse the save.
     *
     * @param array<int, array<string, mixed>>      $options
     * @param array<int, array<string, mixed>>|null $stored_rows Stored rows of this field (update only).
     * @return array<int, array<string, mixed>>
     */
    public function sanitizePricingPayload(
        array $pricing_rows,
        string $field_type = 'checkbox',
        array $options = [],
        ?array $stored_rows = null,
        bool $import = false
    ): array {
        $this->unavailable_price_types = [];

        $clean     = [];
        $requested = [];

        foreach ($pricing_rows as $row) {
            if (! is_array($row)) {
                continue;
            }

            $type = UnknownValueSanitizer::priceTypeKey($row['pricing_type'] ?? '');

            if ($type === '') {
                $type = PriceTypeRegistry::DEFAULT_TYPE;
            }

            $option_value = isset($row['option_value']) ? sanitize_text_field((string) $row['option_value']) : null;

            if (! $this->price_types->has($type) && ! $import) {
                $requested[ (string) $option_value ] = $type;
                continue;
            }

            $clean[] = self::cleanRow($row, $option_value, $type);
        }

        $is_option_field = in_array($field_type, ['radio', 'dropdown', 'checkbox_group', 'image_select'], true);
        $kept            = $this->keptStoredRows($stored_rows ?? [], $is_option_field, $options);

        foreach ($kept as $option_key => $row) {
            $clean = array_values(array_filter(
                $clean,
                static fn (array $existing): bool => (string) ($existing['option_value'] ?? '') !== $option_key
            ));
            $clean[] = $row;
        }

        foreach ($requested as $option_key => $type) {
            if (! isset($kept[ (string) $option_key ]) && ! in_array($type, $this->unavailable_price_types, true)) {
                $this->unavailable_price_types[] = $type;
            }
        }

        if ($is_option_field && $options !== []) {
            return $this->normalizeOptionPricing($clean, $options);
        }

        return $clean;
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private static function cleanRow(array $row, ?string $option_value, string $type): array {
        return [
            'option_value'  => $option_value,
            'pricing_type'  => $type,
            'quantity_mode' => ($row['quantity_mode'] ?? 'per_quantity') === 'flat' ? 'flat' : 'per_quantity',
            'price'         => (float) ($row['price'] ?? 0),
            'formula'       => sanitize_text_field((string) ($row['formula'] ?? '')),
            'min_quantity'  => max(1, absint($row['min_quantity'] ?? 1)),
            'max_quantity'  => isset($row['max_quantity']) && $row['max_quantity'] !== '' && $row['max_quantity'] !== null
                ? max(1, absint($row['max_quantity']))
                : null,
        ];
    }

    /**
     * Stored rows with a price type nobody registered here, keyed by option
     * value ('' for a field without options), when their option still exists.
     *
     * @param array<int, array<string, mixed>> $stored_rows
     * @param array<int, array<string, mixed>> $options
     * @return array<string, array<string, mixed>>
     */
    private function keptStoredRows(array $stored_rows, bool $is_option_field, array $options): array {
        $option_values = [];

        foreach ($options as $option) {
            if (is_array($option)) {
                $option_values[] = sanitize_text_field((string) ($option['value'] ?? ''));
            }
        }

        $kept = [];

        foreach ($stored_rows as $row) {
            if (! is_array($row)) {
                continue;
            }

            $type = (string) ($row['pricing_type'] ?? '');

            if ($type === '' || $this->price_types->has($type)) {
                continue;
            }

            $option_value = isset($row['option_value']) && $row['option_value'] !== '' ? (string) $row['option_value'] : null;

            if ($is_option_field ? ! in_array((string) $option_value, $option_values, true) : $option_value !== null) {
                continue;
            }

            $kept[ (string) $option_value ] = [
                'option_value'  => $option_value,
                'pricing_type'  => $type,
                'quantity_mode' => ($row['quantity_mode'] ?? 'per_quantity') === 'flat' ? 'flat' : 'per_quantity',
                'price'         => (float) ($row['price'] ?? 0),
                'formula'       => (string) ($row['formula'] ?? ''),
                'min_quantity'  => max(1, (int) ($row['min_quantity'] ?? 1)),
                'max_quantity'  => isset($row['max_quantity']) && $row['max_quantity'] !== null && $row['max_quantity'] !== ''
                    ? max(1, (int) $row['max_quantity'])
                    : null,
            ];
        }

        return $kept;
    }

    /**
     * @param array<int, array<string, mixed>> $clean
     * @param array<int, array<string, mixed>> $options
     * @return array<int, array<string, mixed>>
     */
    private function normalizeOptionPricing(array $clean, array $options): array {
        $indexed  = [];
        $fallback = 0.0;

        foreach ($clean as $row) {
            $option_value = $row['option_value'] ?? null;

            if ($option_value === null || $option_value === '') {
                $fallback = (float) ($row['price'] ?? 0);
                continue;
            }

            $indexed[ (string) $option_value ] = $row;
        }

        $normalized = [];

        foreach ($options as $option) {
            if (! is_array($option)) {
                continue;
            }

            $value = sanitize_text_field((string) ($option['value'] ?? ''));

            if ($value === '') {
                continue;
            }

            $existing = $indexed[ $value ] ?? null;

            $normalized[] = [
                'option_value'  => $value,
                'pricing_type'  => $existing['pricing_type'] ?? 'fixed',
                'quantity_mode' => $existing['quantity_mode'] ?? 'per_quantity',
                'price'         => (float) ($existing['price'] ?? $fallback),
                'formula'       => (string) ($existing['formula'] ?? ''),
                'min_quantity'  => max(1, (int) ($existing['min_quantity'] ?? 1)),
                'max_quantity'  => isset($existing['max_quantity']) && $existing['max_quantity'] !== ''
                    ? max(1, (int) $existing['max_quantity'])
                    : null,
            ];
        }

        return $normalized;
    }
}
