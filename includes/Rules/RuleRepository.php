<?php
/**
 * Conditional logic rule repository.
 *
 * @package SmartAddOns\Core\Rules
 */

declare(strict_types=1);

namespace SmartAddOns\Core\Rules;

use SmartAddOns\Core\Database\QueryBuilder;

defined('ABSPATH') || exit;

class RuleRepository {

    private const ALLOWED_ENTITY_TYPES = ['field', 'group'];

    private const ALLOWED_OPERATORS = ['AND', 'OR'];

    private const ALLOWED_ACTIONS = ['show', 'hide'];

    private const ALLOWED_RULE_OPERATORS = [
        'equals',
        'not_equals',
        'contains',
        'not_contains',
        'empty',
        'not_empty',
        'checked',
        'not_checked',
    ];

    public function __construct(private QueryBuilder $db) {}

    /**
     * @return array<int, object>
     */
    public function getConditionsForEntity(string $entity_type, int $entity_id): array {
        $conditions_table = $this->db->table('conditions');

        return $this->db->getResults(
            "SELECT * FROM {$conditions_table} WHERE entity_type = %s AND entity_id = %d ORDER BY id ASC",
            [$entity_type, $entity_id]
        ) ?? [];
    }

    /**
     * @return array<string, mixed>|null
     */
    public function getConditionPayloadForEntity(string $entity_type, int $entity_id): ?array {
        $conditions = $this->getConditionsForEntity($entity_type, $entity_id);

        if ($conditions === []) {
            return null;
        }

        $condition = $conditions[0];

        return $this->formatCondition($condition);
    }

    /**
     * @param array<string, mixed>|null $payload
     */
    public function saveEntityCondition(string $entity_type, int $entity_id, ?array $payload): void {
        $this->deleteConditionsForEntity($entity_type, $entity_id);

        if ($payload === null || $payload === []) {
            return;
        }

        $sanitized = $this->sanitizeConditionPayload($payload);

        if ($sanitized === null || $sanitized['rules'] === []) {
            return;
        }

        $condition_id = $this->db->insert('conditions', [
            'entity_type'    => $entity_type,
            'entity_id'      => $entity_id,
            'logic_operator' => $sanitized['logic_operator'],
            'action'         => $sanitized['action'],
        ]);

        foreach ($sanitized['rules'] as $index => $rule) {
            $this->db->insert('condition_rules', [
                'condition_id' => $condition_id,
                'subject_type' => 'field',
                'subject_id'   => $rule['subject_id'],
                'operator'     => $rule['operator'],
                'value'        => $rule['value'],
                'sort_order'   => $index,
            ]);
        }
    }

    public function deleteConditionsForEntity(string $entity_type, int $entity_id): void {
        $conditions = $this->getConditionsForEntity($entity_type, $entity_id);

        foreach ($conditions as $condition) {
            $this->db->delete('condition_rules', ['condition_id' => (int) $condition->id]);
        }

        $this->db->delete('conditions', [
            'entity_type' => $entity_type,
            'entity_id'   => $entity_id,
        ]);
    }

    /**
     * @param array<int> $entity_ids
     */
    public function deleteConditionsForEntities(string $entity_type, array $entity_ids): void {
        foreach ($entity_ids as $entity_id) {
            $this->deleteConditionsForEntity($entity_type, (int) $entity_id);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function formatCondition(object $condition): array {
        $rules_table = $this->db->table('condition_rules');
        $rules       = $this->db->getResults(
            "SELECT * FROM {$rules_table} WHERE condition_id = %d ORDER BY sort_order ASC",
            [(int) $condition->id]
        ) ?? [];

        return [
            'id'             => (int) $condition->id,
            'logic_operator' => (string) ($condition->logic_operator ?? 'AND'),
            'action'         => (string) ($condition->action ?? 'show'),
            'rules'          => array_map(
                static fn (object $rule): array => [
                    'subject_type' => (string) ($rule->subject_type ?? 'field'),
                    'subject_id'   => (int) ($rule->subject_id ?? 0),
                    'operator'     => (string) ($rule->operator ?? 'equals'),
                    'value'        => (string) ($rule->value ?? ''),
                ],
                $rules
            ),
        ];
    }

    /**
     * @param array<string, mixed> $payload
     * @return array<string, mixed>|null
     */
    private function sanitizeConditionPayload(array $payload): ?array {
        $logic_operator = strtoupper(sanitize_text_field((string) ($payload['logic_operator'] ?? 'AND')));

        if (! in_array($logic_operator, self::ALLOWED_OPERATORS, true)) {
            $logic_operator = 'AND';
        }

        $action = sanitize_key((string) ($payload['action'] ?? 'show'));

        if (! in_array($action, self::ALLOWED_ACTIONS, true)) {
            $action = 'show';
        }

        $rules = [];

        foreach ($payload['rules'] ?? [] as $rule) {
            if (! is_array($rule)) {
                continue;
            }

            $operator = sanitize_key((string) ($rule['operator'] ?? 'equals'));

            if (! in_array($operator, self::ALLOWED_RULE_OPERATORS, true)) {
                continue;
            }

            $subject_id = absint($rule['subject_id'] ?? 0);

            if ($subject_id <= 0) {
                continue;
            }

            $rules[] = [
                'subject_id' => $subject_id,
                'operator'   => $operator,
                'value'      => sanitize_text_field((string) ($rule['value'] ?? '')),
            ];
        }

        return [
            'logic_operator' => $logic_operator,
            'action'         => $action,
            'rules'          => $rules,
        ];
    }
}
