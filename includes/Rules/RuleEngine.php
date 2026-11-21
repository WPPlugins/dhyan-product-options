<?php
/**
 * Conditional logic evaluator.
 *
 * @package SmartAddOns\Core\Rules
 */

declare(strict_types=1);

namespace SmartAddOns\Core\Rules;

use SmartAddOns\Core\Extensions\GroupSettings\GroupSettingRegistry;

defined('ABSPATH') || exit;

class RuleEngine {

    private GroupSettingRegistry $group_settings;

    /**
     * @param GroupSettingRegistry|null $group_settings Settings that can hide a group (Pro visibility); null = core only.
     */
    public function __construct(
        private RuleRepository $repository,
        private ConditionEvaluator $evaluator,
        ?GroupSettingRegistry $group_settings = null
    ) {
        $this->group_settings = $group_settings ?? GroupSettingRegistry::createDefault();
    }

    /**
     * @param array<string, mixed>|null $condition
     * @param array<int|string, mixed> $selected_addons
     * @param array<int, array<string, mixed>> $fields_by_id
     */
    public function evaluateCondition(?array $condition, array $selected_addons, array $fields_by_id): bool {
        if ($condition === null || ($condition['rules'] ?? []) === []) {
            return true;
        }

        $results = [];

        foreach ($condition['rules'] as $rule) {
            if (! is_array($rule)) {
                continue;
            }

            $results[] = $this->evaluator->evaluateRule($rule, $selected_addons, $fields_by_id);
        }

        if ($results === []) {
            return true;
        }

        $logic_operator = strtoupper((string) ($condition['logic_operator'] ?? 'AND'));
        $matched        = $logic_operator === 'OR'
            ? in_array(true, $results, true)
            : ! in_array(false, $results, true);

        return ((string) ($condition['action'] ?? 'show')) === 'hide' ? ! $matched : $matched;
    }

    /**
     * @param array<string, mixed> $field
     * @param array<int|string, mixed> $selected_addons
     * @param array<int, array<string, mixed>> $fields_by_id
     */
    public function shouldShowField(array $field, array $selected_addons, array $fields_by_id): bool {
        $field_id = (int) ($field['id'] ?? 0);

        if ($field_id <= 0) {
            return true;
        }

        $condition = $field['conditions'] ?? $this->repository->getConditionPayloadForEntity('field', $field_id);

        return $this->evaluateCondition(is_array($condition) ? $condition : null, $selected_addons, $fields_by_id);
    }

    /**
     * @param array<string, mixed> $group
     * @param array<int|string, mixed> $selected_addons
     * @param array<int, array<string, mixed>> $fields_by_id
     */
    public function shouldShowGroup(array $group, array $selected_addons, array $fields_by_id): bool {
        $group_id = (int) ($group['id'] ?? 0);

        if ($group_id <= 0) {
            return true;
        }

        $condition = $group['conditions'] ?? $this->repository->getConditionPayloadForEntity('group', $group_id);

        return $this->evaluateCondition(is_array($condition) ? $condition : null, $selected_addons, $fields_by_id);
    }

    /**
     * @param array<int, array<string, mixed>> $groups
     * @param array<int|string, mixed> $selected_addons
     * @return array<int, array<string, mixed>>
     */
    public function filterVisibleGroups(array $groups, array $selected_addons): array {
        $fields_by_id = $this->indexFields($groups);
        $visible      = [];

        foreach ($groups as $group) {
            if (! $this->group_settings->isVisible($group)) {
                continue;
            }

            if (! $this->shouldShowGroup($group, $selected_addons, $fields_by_id)) {
                continue;
            }

            $fields = [];

            foreach ($group['fields'] ?? [] as $field) {
                if (! is_array($field)) {
                    continue;
                }

                if ($this->shouldShowField($field, $selected_addons, $fields_by_id)) {
                    $fields[] = $field;
                }
            }

            if ($fields === []) {
                continue;
            }

            $visible[] = array_merge($group, ['fields' => $fields]);
        }

        return $visible;
    }

    /**
     * @param array<int, array<string, mixed>> $groups
     * @return array<int, array<string, mixed>>
     */
    public function indexFields(array $groups): array {
        $indexed = [];

        foreach ($groups as $group) {
            foreach ($group['fields'] ?? [] as $field) {
                if (! is_array($field)) {
                    continue;
                }

                $field_id = (int) ($field['id'] ?? 0);

                if ($field_id <= 0) {
                    continue;
                }

                $indexed[ $field_id ] = $field;
            }
        }

        return $indexed;
    }
}
