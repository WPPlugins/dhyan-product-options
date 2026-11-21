<?php
/**
 * Evaluates individual condition rules against customer selections.
 *
 * @package SmartAddOns\Core\Rules
 */

declare(strict_types=1);

namespace SmartAddOns\Core\Rules;

defined('ABSPATH') || exit;

class ConditionEvaluator {

    /**
     * @param array<string, mixed> $rule
     * @param array<int|string, mixed> $selected_addons
     * @param array<int, array<string, mixed>> $fields_by_id
     */
    public function evaluateRule(array $rule, array $selected_addons, array $fields_by_id): bool {
        $subject_id = (int) ($rule['subject_id'] ?? 0);
        $operator   = (string) ($rule['operator'] ?? 'equals');
        $expected   = (string) ($rule['value'] ?? '');

        if ($subject_id <= 0) {
            return false;
        }

        $subject_field = $fields_by_id[ $subject_id ] ?? null;
        $actual        = $selected_addons[ $subject_id ] ?? $selected_addons[ (string) $subject_id ] ?? $this->defaultValue($subject_field);

        return match ($operator) {
            'equals'      => $this->matchesEquals($actual, $expected, $subject_field),
            'not_equals'  => ! $this->matchesEquals($actual, $expected, $subject_field),
            'contains'    => $this->matchesContains($actual, $expected),
            'not_contains'=> ! $this->matchesContains($actual, $expected),
            'empty'       => $this->isEmpty($actual, $subject_field),
            'not_empty'   => ! $this->isEmpty($actual, $subject_field),
            'checked'     => $this->isChecked($actual, $subject_field),
            'not_checked' => ! $this->isChecked($actual, $subject_field),
            default       => false,
        };
    }

    /**
     * @param array<string, mixed>|null $field
     */
    private function defaultValue(?array $field): mixed {
        if ($field === null) {
            return '';
        }

        $type = (string) ($field['type'] ?? '');

        if ($type === 'checkbox_group') {
            return [];
        }

        return $type === 'checkbox' ? '0' : '';
    }

    private function matchesEquals(mixed $actual, string $expected, ?array $field): bool {
        if (is_array($actual)) {
            return in_array($expected, array_map('strval', $actual), true);
        }

        if (($field['type'] ?? '') === 'checkbox') {
            return $this->isChecked($actual, $field) === $this->isTruthy($expected);
        }

        return (string) $actual === $expected;
    }

    private function matchesContains(mixed $actual, string $expected): bool {
        if ($expected === '') {
            return false;
        }

        if (is_array($actual)) {
            foreach ($actual as $value) {
                if (str_contains(strtolower((string) $value), strtolower($expected))) {
                    return true;
                }
            }

            return false;
        }

        return str_contains(strtolower((string) $actual), strtolower($expected));
    }

    /**
     * @param array<string, mixed>|null $field
     */
    private function isEmpty(mixed $actual, ?array $field): bool {
        if (is_array($actual)) {
            return $actual === [];
        }

        if (($field['type'] ?? '') === 'checkbox') {
            return ! $this->isChecked($actual, $field);
        }

        return trim((string) $actual) === '';
    }

    /**
     * @param array<string, mixed>|null $field
     */
    private function isChecked(mixed $actual, ?array $field): bool {
        if (is_array($actual)) {
            return $actual !== [];
        }

        if (($field['type'] ?? '') === 'checkbox') {
            return $this->isTruthy($actual);
        }

        return ! $this->isEmpty($actual, $field);
    }

    private function isTruthy(mixed $value): bool {
        if (is_bool($value)) {
            return $value;
        }

        $normalized = strtolower(trim((string) $value));

        return ! in_array($normalized, ['', '0', 'false', 'no', 'off'], true);
    }
}
