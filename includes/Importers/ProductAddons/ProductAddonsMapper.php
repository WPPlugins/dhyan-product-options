<?php
/**
 * Turns one WooCommerce Product Add-Ons group (a global group, or one
 * product's own add-ons) into the same group payload our JSON import reads
 * (GroupExchange::parseImportPayload()), plus a report line for everything
 * that maps only approximately or not at all (importer plan §2).
 *
 * Pure: no database, no requests. Unknown source properties are ignored;
 * missing ones fall back to our defaults (plan risk R2).
 *
 * @package SmartAddOns\Core\Importers\ProductAddons
 */

declare(strict_types=1);

namespace SmartAddOns\Core\Importers\ProductAddons;

defined('ABSPATH') || exit;

final class ProductAddonsMapper {

    public const EXACT = 'exact';

    public const APPROX = 'approx';

    /** Not imported. */
    public const NO = 'no';

    /** A line that is neither (assignments, re-runs). */
    public const INFO = 'info';

    /** Source price types (REST reference, verified 2026-11-25). */
    private const PRICE_TYPES = ['flat_fee', 'quantity_based', 'percentage_based'];

    /**
     * Product Add-Ons' fixed display order for a product's own add-ons
     * ("product-level add-ons display at order 10").
     */
    public const PRODUCT_GROUP_PRIORITY = 10;

    /**
     * @param list<mixed> $addons The source group's `fields` or the product's `addons`.
     * @return array{
     *     payload: array{group: array<string, mixed>},
     *     lines: list<array{code: string, kind: string, field: string, message: string}>,
     *     stats: array{exact: int, approx: int, no: int},
     *     not_imported: array<string, int>,
     *     field_count: int
     * }
     */
    public function mapGroup(string $name, int $priority, array $addons): array {
        $fields       = [];
        $lines        = [];
        $stats        = [self::EXACT => 0, self::APPROX => 0, self::NO => 0];
        $not_imported = [];
        $used_keys    = [];
        $position     = 0;

        usort($addons, static fn (mixed $a, mixed $b): int => self::position($a) <=> self::position($b));

        foreach ($addons as $addon) {
            if (! is_array($addon)) {
                continue;
            }

            ++$position;
            $result = $this->mapField($addon, $position, $used_keys);

            foreach ($result['lines'] as $line) {
                $lines[] = $line;
            }

            if ($result['field'] === null) {
                ++$stats[ self::NO ];
                $type                  = (string) ($addon['type'] ?? '');
                $not_imported[ $type ] = ($not_imported[ $type ] ?? 0) + 1;
                continue;
            }

            $has_approx = false;

            foreach ($result['lines'] as $line) {
                if ($line['kind'] === self::APPROX || $line['kind'] === self::NO) {
                    $has_approx = true;
                }
            }

            ++$stats[ $has_approx ? self::APPROX : self::EXACT ];
            $result['field']['sort_order'] = count($fields);
            $fields[]                      = $result['field'];
        }

        if ($fields === []) {
            $lines[] = self::line(
                'no_fields',
                self::NO,
                '',
                __('This group was not imported: none of its fields can be imported.', 'dhyan-product-options')
            );
        }

        return [
            'payload'      => [
                'group' => [
                    'name'        => $name,
                    'description' => '',
                    'priority'    => $priority,
                    'scope'       => 'product',
                    'settings'    => [],
                    'assignments' => [],
                    'fields'      => $fields,
                ],
            ],
            'lines'        => $lines,
            'stats'        => $stats,
            'not_imported' => $not_imported,
            'field_count'  => count($fields),
        ];
    }

    /**
     * @param array<string, mixed> $addon
     * @param list<string>         $used_keys
     * @return array{field: array<string, mixed>|null, lines: list<array{code: string, kind: string, field: string, message: string}>}
     */
    private function mapField(array $addon, int $position, array &$used_keys): array {
        $type  = (string) ($addon['type'] ?? '');
        $label = self::plainText((string) ($addon['name'] ?? ''));
        $lines = [];

        if ($type === 'heading') {
            return ['field' => null, 'lines' => [self::line(
                'heading',
                self::NO,
                $label,
                sprintf(
                    /* translators: %s: heading text from WooCommerce Product Add-Ons */
                    __('Headings are not imported: "%s". Use its text as a group or field description if you need it.', 'dhyan-product-options'),
                    $label
                )
            )]];
        }

        if ($type === 'input_multiplier') {
            return ['field' => null, 'lines' => [self::line(
                'quantity',
                self::NO,
                $label,
                __('Quantity fields are not imported: Dhyan Product Options has no quantity field.', 'dhyan-product-options')
            )]];
        }

        $our_type = $this->ourType($type, (string) ($addon['display'] ?? ''));

        if ($our_type === null) {
            return ['field' => null, 'lines' => [self::line(
                'unknown_type',
                self::NO,
                $label,
                sprintf(
                    /* translators: %s: field type key from WooCommerce Product Add-Ons */
                    __('Field type "%s" is not known to the importer, so this field was not imported.', 'dhyan-product-options'),
                    $type
                )
            )]];
        }

        if ($label === '') {
            $label   = sprintf(
                /* translators: %d: field position in the group. */
                __('Field %d', 'dhyan-product-options'),
                $position
            );
            $lines[] = self::line(
                'no_name',
                self::APPROX,
                $label,
                __('The field had no name, so it was given one. Rename it in the editor.', 'dhyan-product-options')
            );
        }

        $key = self::uniqueKey($label, $position, $used_keys);

        $field = [
            'key'         => $key,
            'name'        => $key,
            'label'       => $label,
            'type'        => $our_type,
            'description' => '',
            'placeholder' => '',
            'required'    => self::truthy($addon['required'] ?? false),
            'status'      => 'active',
            'options'     => [],
            'settings'    => [],
            'pricing'     => [],
        ];

        $title_format = (string) ($addon['title_format'] ?? 'label');

        if ($title_format === 'heading') {
            $lines[] = self::line('title_format', self::APPROX, $label, __('Title shown as a normal label (was a heading).', 'dhyan-product-options'));
        } elseif ($title_format === 'hide') {
            $lines[] = self::line('title_format', self::APPROX, $label, __('Title shown as a normal label (was hidden).', 'dhyan-product-options'));
        }

        if (self::switchedOn($addon, 'description_enable')) {
            $raw         = (string) ($addon['description'] ?? '');
            $description = self::plainText($raw);

            if ($description !== trim($raw)) {
                $lines[] = self::line('description_html', self::APPROX, $label, __('Description: HTML formatting removed.', 'dhyan-product-options'));
            }

            $field['description'] = $description;
        }

        if (in_array($our_type, ['text', 'textarea'], true) && self::switchedOn($addon, 'placeholder_enable')) {
            $field['placeholder'] = self::plainText((string) ($addon['placeholder'] ?? ''));
        }

        if (self::hasDefault($addon['default'] ?? null)) {
            $lines[] = in_array($our_type, ['dropdown', 'radio', 'image_select', 'checkbox_group'], true)
                ? self::line('default', self::NO, $label, __('Default choice not imported: shoppers start with nothing selected.', 'dhyan-product-options'))
                : self::line('default', self::NO, $label, __('Pre-filled value not imported: the field starts empty.', 'dhyan-product-options'));
        }

        switch ($our_type) {
            case 'dropdown':
            case 'radio':
            case 'image_select':
            case 'checkbox_group':
                $options = $this->mapOptions($addon, $our_type, $label, $lines);

                if ($options['options'] === []) {
                    $lines[] = self::line('no_options', self::NO, $label, __('This field has no options to import, so it was left out.', 'dhyan-product-options'));

                    return ['field' => null, 'lines' => $lines];
                }

                $field['options'] = $options['options'];
                $field['pricing'] = $options['pricing'];

                if ($our_type === 'radio') {
                    $lines[] = self::line(
                        'radio_none',
                        self::APPROX,
                        $label,
                        __('Radio buttons: the extra "None" choice was not added. Add an option called None at 0 if shoppers need it.', 'dhyan-product-options')
                    );
                }
                break;

            case 'text':
            case 'textarea':
                $field['settings'] = $this->textSettings($addon, $our_type, $label, $lines);
                $field['pricing']  = $this->fieldPricing($addon, $label, $lines);
                break;

            case 'custom_price':
                $field['settings'] = $this->customPriceSettings($addon);
                break;

            case 'file':
                $field['settings'] = ['upload' => ['allowed_preset' => 'images_documents', 'max_size_mb' => 5]];
                $field['pricing']  = $this->fieldPricing($addon, $label, $lines);
                $lines[]           = self::line('file_limits', self::APPROX, $label, __('File upload: check the allowed file types and size.', 'dhyan-product-options'));
                break;

            case 'date':
                $field['pricing'] = $this->fieldPricing($addon, $label, $lines);
                $lines[]          = self::line('date_limits', self::APPROX, $label, __('Date: we read no date limits; set earliest/latest dates if you need them.', 'dhyan-product-options'));
                break;
        }

        return ['field' => $field, 'lines' => $lines];
    }

    private function ourType(string $type, string $display): ?string {
        switch ($type) {
            case 'multiple_choice':
                if ($display === 'radiobutton') {
                    return 'radio';
                }

                return $display === 'images' ? 'image_select' : 'dropdown';
            case 'checkbox':
                return 'checkbox_group';
            case 'custom_text':
                return 'text';
            case 'custom_textarea':
                return 'textarea';
            case 'file_upload':
                return 'file';
            case 'custom_price':
                return 'custom_price';
            case 'datepicker':
                return 'date';
        }

        return null;
    }

    /**
     * @param array<string, mixed> $addon
     * @param list<array{code: string, kind: string, field: string, message: string}> $lines
     * @return array{options: list<array<string, mixed>>, pricing: list<array<string, mixed>>}
     */
    private function mapOptions(array $addon, string $our_type, string $label, array &$lines): array {
        $options     = [];
        $pricing     = [];
        $used_values = [];
        $no_image    = 0;
        $index       = 0;

        foreach (is_array($addon['options'] ?? null) ? $addon['options'] : [] as $option) {
            if (! is_array($option)) {
                continue;
            }

            ++$index;
            $option_label = self::plainText((string) ($option['label'] ?? ''));

            if (array_key_exists('visibility', $option) && ! self::truthy($option['visibility'])) {
                $lines[] = self::line(
                    'hidden_option',
                    self::NO,
                    $label,
                    sprintf(
                        /* translators: %s: option label */
                        __('Hidden option "%s" left out.', 'dhyan-product-options'),
                        $option_label
                    )
                );
                continue;
            }

            if ($option_label === '') {
                $option_label = sprintf(
                    /* translators: %d: position of the option in its field */
                    __('Option %d', 'dhyan-product-options'),
                    $index
                );
            }

            $value = self::uniqueValue($option_label, $index, $used_values);
            $row   = ['value' => $value, 'label' => $option_label];

            if ($our_type === 'image_select') {
                $image_id = absint($option['image'] ?? 0);

                if ($image_id > 0) {
                    $row['image_id'] = $image_id;
                } else {
                    ++$no_image;
                }
            }

            $options[] = $row;
            $pricing[] = $this->priceRow(
                $value,
                $option['price'] ?? 0,
                (string) ($option['price_type'] ?? ($addon['price_type'] ?? 'quantity_based')),
                $label,
                $lines
            );
        }

        if ($no_image > 0) {
            $lines[] = self::line(
                'image_missing',
                self::APPROX,
                $label,
                sprintf(
                    /* translators: %d: number of options without an image */
                    __('Image choices: options without an image: %d.', 'dhyan-product-options'),
                    $no_image
                )
            );
        }

        return ['options' => $options, 'pricing' => $pricing];
    }

    /**
     * A field-level price (text, textarea, file, date) when "Adjust price"
     * is on.
     *
     * @param array<string, mixed> $addon
     * @param list<array{code: string, kind: string, field: string, message: string}> $lines
     * @return list<array<string, mixed>>
     */
    private function fieldPricing(array $addon, string $label, array &$lines): array {
        if (! self::truthy($addon['adjust_price'] ?? false) || 0.0 === self::number($addon['price'] ?? 0)) {
            return [];
        }

        return [$this->priceRow(null, $addon['price'], (string) ($addon['price_type'] ?? 'quantity_based'), $label, $lines)];
    }

    /**
     * @param list<array{code: string, kind: string, field: string, message: string}> $lines
     * @return array<string, mixed>
     */
    private function priceRow(?string $option_value, mixed $price, string $price_type, string $label, array &$lines): array {
        if (! in_array($price_type, self::PRICE_TYPES, true)) {
            $lines[]    = self::line(
                'price_type_unknown',
                self::APPROX,
                $label,
                sprintf(
                    /* translators: %s: price type key from WooCommerce Product Add-Ons */
                    __('Price type "%s" read as a fixed price per item.', 'dhyan-product-options'),
                    $price_type
                )
            );
            $price_type = 'quantity_based';
        }

        if ($price_type === 'percentage_based' && ! self::hasLine($lines, 'percentage', $label)) {
            $lines[] = self::line('percentage', self::APPROX, $label, __('Percentage prices: check one product\'s total.', 'dhyan-product-options'));
        }

        // A negative price is a discount in Product Add-Ons; our cart adds the
        // signed amount (PricingHooks), so it is kept as it is (plan §2.3).
        return [
            'option_value'  => $option_value,
            'pricing_type'  => $price_type === 'percentage_based' ? 'percentage' : 'fixed',
            'quantity_mode' => $price_type === 'flat_fee' ? 'flat' : 'per_quantity',
            'price'         => self::number($price),
        ];
    }

    /**
     * @param array<string, mixed> $addon
     * @param list<array{code: string, kind: string, field: string, message: string}> $lines
     * @return array<string, mixed>
     */
    private function textSettings(array $addon, string $our_type, string $label, array &$lines): array {
        $validation = ['format' => 'none'];

        if (self::limitsOn($addon)) {
            $min = (int) self::number($addon['min'] ?? 0);
            $max = (int) self::number($addon['max'] ?? 0);

            if ($min > 0) {
                $validation['min_length'] = $min;
            }

            if ($max > 0) {
                $validation['max_length'] = $max;
            }
        }

        // Restriction types exist on Short Text only (REST reference).
        if ($our_type === 'text') {
            switch ((string) ($addon['restrictions_type'] ?? 'any_text')) {
                case 'email':
                    $validation['format'] = 'email';
                    break;
                case 'only_numbers':
                    $validation['format'] = 'numeric';
                    break;
                case 'only_letters':
                    $validation['pattern'] = '^\p{L}+$';
                    $lines[]               = self::line('letters', self::APPROX, $label, __('Letters only: re-check the pattern.', 'dhyan-product-options'));
                    break;
                case 'only_letters_numbers':
                    $validation['pattern'] = '^[\p{L}\p{N}]+$';
                    $lines[]               = self::line('letters', self::APPROX, $label, __('Letters and numbers only: re-check the pattern.', 'dhyan-product-options'));
                    break;
            }
        }

        return ['validation' => $validation];
    }

    /**
     * @param array<string, mixed> $addon
     * @return array<string, mixed>
     */
    private function customPriceSettings(array $addon): array {
        if (! self::limitsOn($addon)) {
            return [];
        }

        $limits = [];
        $min    = self::number($addon['min'] ?? 0);
        $max    = self::number($addon['max'] ?? 0);

        if ($min > 0) {
            $limits['min_price'] = (string) $min;
        }

        if ($max > 0) {
            $limits['max_price'] = (string) $max;
        }

        return $limits === [] ? [] : ['custom_price' => $limits];
    }

    /**
     * Min/max count when "restrictions" is on; an older version that does not
     * send `restrictions` is read from min/max alone.
     *
     * @param array<string, mixed> $addon
     */
    private static function limitsOn(array $addon): bool {
        return array_key_exists('restrictions', $addon) ? self::truthy($addon['restrictions']) : true;
    }

    /**
     * Description and placeholder switches (REST reference 2026-11-25);
     * absent in older versions, where the text counts when present.
     *
     * @param array<string, mixed> $addon
     */
    private static function switchedOn(array $addon, string $switch_key): bool {
        return ! array_key_exists($switch_key, $addon) || self::truthy($addon[ $switch_key ]);
    }

    private static function hasDefault(mixed $value): bool {
        if (is_array($value)) {
            return array_filter($value, static fn (mixed $item): bool => $item !== null && $item !== '') !== [];
        }

        return $value !== null && $value !== '' && $value !== false;
    }

    private static function truthy(mixed $value): bool {
        if (is_string($value)) {
            return ! in_array(strtolower(trim($value)), ['', '0', 'false', 'no', 'off'], true);
        }

        return (bool) $value;
    }

    /**
     * The source sends numbers as strings ("12.50") or integers; anything
     * else is 0.
     */
    private static function number(mixed $value): float {
        if (is_string($value)) {
            $value = trim($value);
        }

        return is_numeric($value) ? (float) $value : 0.0;
    }

    private static function position(mixed $addon): int {
        return is_array($addon) && is_numeric($addon['position'] ?? null) ? (int) $addon['position'] : PHP_INT_MAX;
    }

    /**
     * Text without HTML: line breaks and paragraph ends become new lines.
     */
    private static function plainText(string $text): string {
        $text = (string) preg_replace('#<br\s*/?>|</p>|</li>|</div>#i', "\n", $text);
        $text = html_entity_decode(wp_strip_all_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim((string) preg_replace("/[ \t]+/", ' ', $text));
    }

    /**
     * @param list<string> $used
     */
    private static function uniqueKey(string $label, int $position, array &$used): string {
        $base = sanitize_key(str_replace('-', '_', sanitize_title($label)));

        return self::unique($base !== '' ? $base : 'field_' . $position, $used, '_');
    }

    /**
     * @param list<string> $used
     */
    private static function uniqueValue(string $label, int $index, array &$used): string {
        $base = sanitize_title($label);

        return self::unique($base !== '' ? $base : 'option-' . $index, $used, '-');
    }

    /**
     * @param list<string> $used
     */
    private static function unique(string $base, array &$used, string $glue): string {
        $candidate = $base;
        $suffix    = 2;

        while (in_array($candidate, $used, true)) {
            $candidate = $base . $glue . $suffix;
            ++$suffix;
        }

        $used[] = $candidate;

        return $candidate;
    }

    /**
     * @param list<array{code: string, kind: string, field: string, message: string}> $lines
     */
    private static function hasLine(array $lines, string $code, string $field): bool {
        foreach ($lines as $line) {
            if ($line['code'] === $code && $line['field'] === $field) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array{code: string, kind: string, field: string, message: string}
     */
    public static function line(string $code, string $kind, string $field, string $message): array {
        return ['code' => $code, 'kind' => $kind, 'field' => $field, 'message' => $message];
    }
}
