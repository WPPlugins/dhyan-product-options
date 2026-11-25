<?php
/**
 * Portable JSON import/export for add-on groups.
 *
 * @package SmartAddOns\Core\Addons
 */

declare(strict_types=1);

namespace SmartAddOns\Core\Addons;

defined('ABSPATH') || exit;

class GroupExchange {

    public const SCHEMA_VERSION = '1.0';

    /**
     * @param array<string, mixed> $group
     * @return array<string, mixed>
     */
    public function export(array $group): array {
        $fields   = is_array($group['fields'] ?? null) ? $group['fields'] : [];
        $id_to_key = $this->buildFieldKeyMap($fields);
        $exported_fields = [];

        foreach ($fields as $index => $field) {
            if (! is_array($field)) {
                continue;
            }

            $key = $id_to_key[ (int) ($field['id'] ?? 0) ] ?? $this->fieldKeyForIndex($field, $index);
            $exported_fields[] = $this->exportField($field, $key, $id_to_key);
        }

        $assignments = is_array($group['assignments'] ?? null) ? $group['assignments'] : [];

        return [
            'schema_version' => self::SCHEMA_VERSION,
            'exported_at'    => gmdate('c'),
            'plugin'         => 'smart-addons-upsell-engine',
            'group'          => [
                'name'        => (string) ($group['name'] ?? ''),
                'description' => (string) ($group['description'] ?? ''),
                'scope'       => (string) ($group['scope'] ?? 'global'),
                'priority'    => (int) ($group['priority'] ?? 10),
                'status'      => (string) ($group['status'] ?? 'active'),
                'settings'    => is_array($group['settings'] ?? null) ? $group['settings'] : [],
                'assignments' => array_map(
                    static fn (array $assignment): array => [
                        'target_type' => (string) ($assignment['target_type'] ?? 'global'),
                        'target_id'   => isset($assignment['target_id']) ? (int) $assignment['target_id'] : null,
                    ],
                    array_values(array_filter($assignments, 'is_array'))
                ),
                'fields'      => $exported_fields,
            ],
        ];
    }

    /**
     * @param array<string, mixed> $payload
     * @return array{group: array<string, mixed>, fields: array<int, array<string, mixed>>, assignments: array<int, array<string, mixed>>}|null
     */
    public function parseImportPayload(array $payload, AddonValidator $validator): ?array {
        $group = $payload['group'] ?? $payload;

        if (! is_array($group)) {
            return null;
        }

        // Settings and price rows this site does not understand are kept from
        // the file (D-14A S4 decision C); the group then stays hidden until the
        // extension that reads them is active.
        $group_data = $validator->sanitizeGroupPayload($group, null, true);

        if ($group_data === null) {
            return null;
        }

        $group_data['status'] = 'draft';

        $raw_fields = is_array($group['fields'] ?? null) ? $group['fields'] : [];
        $fields     = [];

        foreach ($raw_fields as $index => $field) {
            if (! is_array($field)) {
                continue;
            }

            $clean = $validator->sanitizeFieldPayload($field);

            if ($clean === null) {
                if ($validator->getLastError() !== null) {
                    return null;
                }

                continue;
            }

            $clean['sort_order'] = absint($field['sort_order'] ?? $index);

            $fields[] = [
                'payload'     => $clean,
                'key'         => $this->resolveImportFieldKey($field, $index),
                'pricing'     => $validator->sanitizePricingPayload(
                    is_array($field['pricing'] ?? null) ? $field['pricing'] : [],
                    (string) ($clean['type'] ?? 'checkbox'),
                    is_array($field['options'] ?? null) ? $field['options'] : [],
                    null,
                    true
                ),
                'conditions'  => $this->normalizeImportConditions($field['conditions'] ?? null),
                'settings'    => $validator->sanitizeFieldSettings(
                    is_array($field['settings'] ?? null) ? $field['settings'] : [],
                    (string) ($clean['type'] ?? 'checkbox')
                ),
            ];
        }

        $assignments = $this->normalizeImportAssignments($group);

        return [
            'group'       => $group_data,
            'fields'      => $fields,
            'assignments' => $assignments,
        ];
    }

    /**
     * @param array<string, mixed> $field
     * @param array<int, string> $id_to_key
     * @return array<string, mixed>
     */
    private function exportField(array $field, string $key, array $id_to_key): array {
        $exported = [
            'key'         => $key,
            'name'        => (string) ($field['name'] ?? $key),
            'label'       => (string) ($field['label'] ?? ''),
            'type'        => (string) ($field['type'] ?? 'checkbox'),
            'description' => (string) ($field['description'] ?? ''),
            'placeholder' => (string) ($field['placeholder'] ?? ''),
            'required'    => ! empty($field['required']),
            'sort_order'  => (int) ($field['sort_order'] ?? 0),
            'status'      => (string) ($field['status'] ?? 'active'),
            'options'     => is_array($field['options'] ?? null) ? $field['options'] : [],
            'settings'    => is_array($field['settings'] ?? null) ? $field['settings'] : [],
            'pricing'     => is_array($field['pricing'] ?? null) ? $field['pricing'] : [],
        ];

        $conditions = $this->exportConditions($field['conditions'] ?? null, $id_to_key);

        if ($conditions !== null) {
            $exported['conditions'] = $conditions;
        }

        return $exported;
    }

    /**
     * @param array<int, array<string, mixed>> $fields
     * @return array<int, string>
     */
    private function buildFieldKeyMap(array $fields): array {
        $map     = [];
        $used    = [];

        foreach ($fields as $index => $field) {
            if (! is_array($field)) {
                continue;
            }

            $field_id = (int) ($field['id'] ?? 0);
            $key      = $this->uniqueFieldKey(
                sanitize_key((string) ($field['name'] ?? '')),
                $index,
                $used
            );

            if ($field_id > 0) {
                $map[ $field_id ] = $key;
            }
        }

        return $map;
    }

    /**
     * @param array<string, mixed> $field
     */
    private function fieldKeyForIndex(array $field, int $index): string {
        $name = sanitize_key((string) ($field['name'] ?? ''));

        return $name !== '' ? $name : 'field_' . ($index + 1);
    }

    /**
     * @param array<string, mixed> $field
     */
    private function resolveImportFieldKey(array $field, int $index): string {
        $key = sanitize_key((string) ($field['key'] ?? ''));

        if ($key !== '') {
            return $key;
        }

        return $this->fieldKeyForIndex($field, $index);
    }

    /**
     * @param array<int, string> $used
     */
    private function uniqueFieldKey(string $base, int $index, array &$used): string {
        $candidate = $base !== '' ? $base : 'field_' . ($index + 1);
        $original  = $candidate;
        $suffix    = 2;

        while (in_array($candidate, $used, true)) {
            $candidate = $original . '_' . $suffix;
            ++$suffix;
        }

        $used[] = $candidate;

        return $candidate;
    }

    /**
     * @param array<int, string> $id_to_key
     * @return array<string, mixed>|null
     */
    private function exportConditions(mixed $conditions, array $id_to_key): ?array {
        if (! is_array($conditions) || ($conditions['rules'] ?? []) === []) {
            return null;
        }

        $rules = [];

        foreach ($conditions['rules'] as $rule) {
            if (! is_array($rule)) {
                continue;
            }

            $subject_id = (int) ($rule['subject_id'] ?? 0);
            $subject_key = $id_to_key[ $subject_id ] ?? null;

            if ($subject_key === null && isset($rule['subject_key'])) {
                $subject_key = sanitize_key((string) $rule['subject_key']);
            }

            if ($subject_key === null || $subject_key === '') {
                continue;
            }

            $rules[] = [
                'subject_key' => $subject_key,
                'operator'    => sanitize_key((string) ($rule['operator'] ?? 'equals')),
                'value'       => (string) ($rule['value'] ?? ''),
            ];
        }

        if ($rules === []) {
            return null;
        }

        return [
            'action'         => in_array($conditions['action'] ?? 'show', ['show', 'hide'], true)
                ? (string) $conditions['action']
                : 'show',
            'logic_operator' => strtoupper((string) ($conditions['logic_operator'] ?? 'AND')) === 'OR' ? 'OR' : 'AND',
            'rules'          => $rules,
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function normalizeImportConditions(mixed $conditions): ?array {
        if (! is_array($conditions) || ($conditions['rules'] ?? []) === []) {
            return null;
        }

        $rules = [];

        foreach ($conditions['rules'] as $rule) {
            if (! is_array($rule)) {
                continue;
            }

            $subject_key = sanitize_key((string) ($rule['subject_key'] ?? ''));

            if ($subject_key === '' && isset($rule['subject_id'])) {
                $subject_key = 'legacy_' . absint($rule['subject_id']);
            }

            if ($subject_key === '') {
                continue;
            }

            $rules[] = [
                'subject_key' => $subject_key,
                'operator'    => sanitize_key((string) ($rule['operator'] ?? 'equals')),
                'value'       => (string) ($rule['value'] ?? ''),
            ];
        }

        if ($rules === []) {
            return null;
        }

        return [
            'action'         => in_array($conditions['action'] ?? 'show', ['show', 'hide'], true)
                ? (string) $conditions['action']
                : 'show',
            'logic_operator' => strtoupper((string) ($conditions['logic_operator'] ?? 'AND')) === 'OR' ? 'OR' : 'AND',
            'rules'          => $rules,
        ];
    }

    /**
     * The file's assignments as sent, for AssignmentRules::forImport() to
     * check against this store (P3 rule I1). An older file with only
     * `scope` + `target_id` names one product or category. A file without
     * any assignment is no longer read as "All products": a `scope` of
     * `global` without a `global` row is not an explicit choice.
     *
     * @param array<string, mixed> $group
     * @return array<int, array<string, mixed>>
     */
    private function normalizeImportAssignments(array $group): array {
        $assignments = is_array($group['assignments'] ?? null) ? $group['assignments'] : [];
        $normalized  = [];

        foreach ($assignments as $assignment) {
            if (! is_array($assignment)) {
                continue;
            }

            $normalized[] = [
                'target_type' => sanitize_key((string) ($assignment['target_type'] ?? '')),
                'target_id'   => isset($assignment['target_id']) ? absint($assignment['target_id']) : null,
            ];
        }

        if ($normalized !== []) {
            return $normalized;
        }

        $scope = sanitize_key((string) ($group['scope'] ?? ''));

        if (in_array($scope, ['product', 'category'], true) && ! empty($group['target_id'])) {
            return [[
                'target_type' => $scope,
                'target_id'   => absint($group['target_id']),
            ]];
        }

        return [];
    }

    /**
     * @param array<string, mixed>|null $conditions
     * @param array<string, int> $key_to_id
     * @return array<string, mixed>|null
     */
    public function mapConditionsToFieldIds(?array $conditions, array $key_to_id): ?array {
        if ($conditions === null || ($conditions['rules'] ?? []) === []) {
            return null;
        }

        $rules = [];

        foreach ($conditions['rules'] as $rule) {
            if (! is_array($rule)) {
                continue;
            }

            $subject_key = sanitize_key((string) ($rule['subject_key'] ?? ''));
            $subject_id  = $key_to_id[ $subject_key ] ?? 0;

            if ($subject_id <= 0) {
                continue;
            }

            $rules[] = [
                'subject_id' => $subject_id,
                'operator'   => sanitize_key((string) ($rule['operator'] ?? 'equals')),
                'value'      => (string) ($rule['value'] ?? ''),
            ];
        }

        if ($rules === []) {
            return null;
        }

        return [
            'action'         => $conditions['action'] ?? 'show',
            'logic_operator' => $conditions['logic_operator'] ?? 'AND',
            'rules'          => $rules,
        ];
    }
}
