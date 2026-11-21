<?php
/**
 * Localizable add-on strings (WPML, Polylang and custom filters).
 *
 * Every merchant-entered string is identified by a context and a name:
 *
 * - `saue_group`        `name_{groupId}`, `description_{groupId}`
 * - `saue_field`        `label_{fieldId}`, `description_{fieldId}`, `placeholder_{fieldId}`
 * - `saue_field_option` `option_{fieldId}_{optionValue}`
 *
 * Strings are registered with the active multilingual plugin whenever a group
 * is saved (see AddonRepository) and translated only for storefront, cart,
 * checkout and order contexts (AddonRepository::getForProduct()). Admin and
 * export payloads always carry the original strings so the group editor never
 * saves a translation back over the source text.
 *
 * @package SmartAddOns\Core\Utilities
 */

declare(strict_types=1);

namespace SmartAddOns\Core\Utilities;

defined('ABSPATH') || exit;

class StringTranslator {

    public const CONTEXT_GROUP  = 'saue_group';
    public const CONTEXT_FIELD  = 'saue_field';
    public const CONTEXT_OPTION = 'saue_field_option';

    private const FIELD_KEYS = ['label', 'description', 'placeholder'];

    public static function translate(string $value, string $context, string $name): string {
        if ($value === '') {
            return $value;
        }

        /**
         * Filter a translatable add-on string before it is sent to the storefront, cart or order.
         *
         * @param string $value   Original string.
         * @param string $context Translation context (for example `saue_group`, `saue_field`).
         * @param string $name    Unique string name within the context.
         */
        $translated = apply_filters('saue_translate_string', $value, $context, $name);

        return is_string($translated) && $translated !== '' ? $translated : $value;
    }

    /**
     * @param array<string, mixed> $group
     * @return array<string, mixed>
     */
    public static function localizeGroup(array $group): array {
        $group_id = (int) ($group['id'] ?? 0);

        if ($group_id > 0) {
            foreach (['name', 'description'] as $key) {
                if (isset($group[ $key ]) && is_string($group[ $key ])) {
                    $group[ $key ] = self::translate($group[ $key ], self::CONTEXT_GROUP, $key . '_' . $group_id);
                }
            }
        }

        if (isset($group['fields']) && is_array($group['fields'])) {
            $group['fields'] = array_map(
                static fn (array $field): array => self::localizeField($field),
                $group['fields']
            );
        }

        return $group;
    }

    /**
     * @param array<string, mixed> $field
     * @return array<string, mixed>
     */
    public static function localizeField(array $field): array {
        $field_id = (int) ($field['id'] ?? 0);

        if ($field_id <= 0) {
            return $field;
        }

        foreach (self::FIELD_KEYS as $key) {
            if (! isset($field[ $key ]) || ! is_string($field[ $key ])) {
                continue;
            }

            $field[ $key ] = self::translate($field[ $key ], self::CONTEXT_FIELD, $key . '_' . $field_id);
        }

        if (isset($field['options']) && is_array($field['options'])) {
            $field['options'] = array_map(
                static function (mixed $option) use ($field_id): mixed {
                    if (! is_array($option) || ! isset($option['label']) || ! is_string($option['label'])) {
                        return $option;
                    }

                    $option['label'] = self::translate(
                        $option['label'],
                        self::CONTEXT_OPTION,
                        self::optionName($field_id, (string) ($option['value'] ?? ''))
                    );

                    return $option;
                },
                $field['options']
            );
        }

        return $field;
    }

    public static function optionName(int $field_id, string $value): string {
        return $value !== '' ? 'option_' . $field_id . '_' . $value : 'option_' . $field_id;
    }

    /**
     * Every non-empty translatable string of an untranslated group, keyed by `{context}|{name}`.
     *
     * @param array<string, mixed> $group
     * @return array<string, array{context: string, name: string, value: string}>
     */
    public static function collectStrings(array $group): array {
        $strings  = [];
        $group_id = (int) ($group['id'] ?? 0);

        if ($group_id <= 0) {
            return $strings;
        }

        foreach (['name', 'description'] as $key) {
            self::addString($strings, self::CONTEXT_GROUP, $key . '_' . $group_id, $group[ $key ] ?? null);
        }

        foreach (is_array($group['fields'] ?? null) ? $group['fields'] : [] as $field) {
            $field_id = is_array($field) ? (int) ($field['id'] ?? 0) : 0;

            if ($field_id <= 0) {
                continue;
            }

            foreach (self::FIELD_KEYS as $key) {
                self::addString($strings, self::CONTEXT_FIELD, $key . '_' . $field_id, $field[ $key ] ?? null);
            }

            foreach (is_array($field['options'] ?? null) ? $field['options'] : [] as $option) {
                if (! is_array($option)) {
                    continue;
                }

                self::addString(
                    $strings,
                    self::CONTEXT_OPTION,
                    self::optionName($field_id, (string) ($option['value'] ?? '')),
                    $option['label'] ?? null
                );
            }
        }

        return $strings;
    }

    /**
     * Templates never reach the storefront; groups created from them get their own IDs and strings.
     *
     * @param array<string, mixed>|null $group
     */
    public static function isRegistrable(?array $group): bool {
        return $group !== null && (string) ($group['status'] ?? '') !== 'template';
    }

    /**
     * Register a saved group's strings and unregister any that no longer exist.
     *
     * @param array<string, mixed>|null $group    Untranslated group as saved, or null when it was deleted.
     * @param array<string, mixed>|null $previous Untranslated group before the change, when known.
     */
    public static function syncGroup(?array $group, ?array $previous = null): void {
        $current = self::isRegistrable($group) ? self::collectStrings($group) : [];
        $stale   = $previous !== null ? array_diff_key(self::collectStrings($previous), $current) : [];

        foreach ($current as $string) {
            /**
             * Register a translatable add-on string with the active multilingual plugin.
             *
             * @param string $value   Original string.
             * @param string $context Translation context.
             * @param string $name    Unique string name within the context.
             */
            do_action('saue_register_string', $string['value'], $string['context'], $string['name']);
        }

        foreach ($stale as $string) {
            /**
             * Remove a string whose group, field, option or text no longer exists.
             *
             * @param string $context Translation context.
             * @param string $name    Unique string name within the context.
             */
            do_action('saue_unregister_string', $string['context'], $string['name']);
        }
    }

    /**
     * @param array<string, array{context: string, name: string, value: string}> $strings
     */
    private static function addString(array &$strings, string $context, string $name, mixed $value): void {
        if (! is_string($value) || trim($value) === '') {
            return;
        }

        $strings[ $context . '|' . $name ] = [
            'context' => $context,
            'name'    => $name,
            'value'   => $value,
        ];
    }
}
