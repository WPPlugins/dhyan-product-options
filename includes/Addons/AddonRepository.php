<?php
/**
 * Add-on repository.
 *
 * @package SmartAddOns\Core\Addons
 */

declare(strict_types=1);

namespace SmartAddOns\Core\Addons;

use SmartAddOns\Core\Addons\AddonCacheInvalidator;
use SmartAddOns\Core\Database\QueryBuilder;
use SmartAddOns\Core\Extensions\GroupResolverInterface;
use SmartAddOns\Core\Extensions\Fallback\UnsupportedGroups;
use SmartAddOns\Core\Extensions\GroupSettings\GroupSettingRegistry;
use SmartAddOns\Core\Extensions\PriceTypes\PriceTypeRegistry;
use SmartAddOns\Core\Rules\RuleRepository;
use SmartAddOns\Core\Utilities\Cache;
use SmartAddOns\Core\Utilities\StringTranslator;

defined('ABSPATH') || exit;

class AddonRepository {

    /**
     * Order for group listings (storefront and admin): the merchant's
     * "Display order" (priority) first, then creation order, so groups that
     * share a priority never fall back to unspecified database order.
     */
    private const GROUP_ORDER = 'priority ASC, id ASC';

    private GroupSettingRegistry $group_settings;

    private UnsupportedGroups $unsupported;

    /**
     * @param GroupResolverInterface|null $ab_resolver    Registered group resolvers (the Pro module's A/B resolver); null = none.
     * @param GroupSettingRegistry|null   $group_settings Settings that can hide a group (Pro visibility); null = core only.
     * @param UnsupportedGroups|null      $unsupported    Hides groups this site cannot price or filter safely (D-14A S4); null = core types only.
     */
    public function __construct(
        private QueryBuilder $db,
        private ?GroupResolverInterface $ab_resolver = null,
        private ?RuleRepository $rule_repository = null,
        ?GroupSettingRegistry $group_settings = null,
        ?UnsupportedGroups $unsupported = null
    ) {
        $this->group_settings = $group_settings ?? GroupSettingRegistry::createDefault();
        $this->unsupported    = $unsupported ?? new UnsupportedGroups(PriceTypeRegistry::createDefault(), $this->group_settings);
    }

    /**
     * Groups for a product page, the public product REST route, pricing and
     * order formatting.
     *
     * Groups in an active A/B test are returned for BOTH variants, tagged with
     * ab_test_id / ab_variant / ab_split (see AbTestResolver::resolve()); the
     * storefront script keeps one per visitor, so a page cache cannot pin
     * everyone to one variant. Pricing and order formatting only read the
     * fields a shopper submitted, so the other group is inert there. Use
     * getForVisitor() where the shopper's own variant matters (add-to-cart
     * validation).
     *
     * @return array<int, array<string, mixed>>
     */
    public function getForProduct(int $product_id): array {
        return $this->resolveGroups(
            $product_id,
            fn (array $groups): array => $this->ab_resolver !== null
                ? $this->ab_resolver->resolve($groups, $product_id)
                : $groups
        );
    }

    /**
     * Groups exactly as the current shopper sees them: for each active A/B
     * test only their variant is kept (AbTestResolver::resolveForVisitor()).
     *
     * @param array<int, string>       $ab_assignments test_id => a|b posted with the form
     * @param array<int|string, mixed> $submitted      field_id => value
     * @return array<int, array<string, mixed>>
     */
    public function getForVisitor(int $product_id, array $ab_assignments = [], array $submitted = []): array {
        return $this->resolveGroups(
            $product_id,
            fn (array $groups): array => $this->ab_resolver !== null
                ? $this->ab_resolver->resolveForVisitor($groups, $ab_assignments, $submitted)
                : $groups
        );
    }

    /**
     * Group names by ID, without loading fields (for list screens).
     *
     * @param array<int, int> $group_ids
     * @return array<int, string>
     */
    public function getGroupNames(array $group_ids): array {
        $group_ids = array_values(array_filter(array_unique(array_map('absint', $group_ids))));

        if ($group_ids === []) {
            return [];
        }

        $groups_table = $this->db->table('addon_groups');
        $placeholders = implode(', ', array_fill(0, count($group_ids), '%d'));
        $rows         = $this->db->getResults(
            "SELECT id, name FROM {$groups_table} WHERE id IN ({$placeholders})",
            $group_ids
        ) ?? [];

        $names = [];

        foreach ($rows as $row) {
            $names[ (int) $row->id ] = (string) $row->name;
        }

        return $names;
    }

    /**
     * @param callable(array<int, array<string, mixed>>): array<int, array<string, mixed>> $resolve_ab
     * @return array<int, array<string, mixed>>
     */
    private function resolveGroups(int $product_id, callable $resolve_ab): array {
        // Runtime is never blocked by license status (2026-09-23 architecture
        // decision) — an unlicensed, expired, or revoked store still shows its
        // configured add-ons. Only Pro *authoring* (creating/editing new Pro
        // content) is gated, at the REST controllers via AuthoringGuard.

        // Only the raw, visitor-independent query result is cached. A/B
        // resolution depends on the request (visitor mode reads the posted
        // assignment and the saue_ab_* cookie) and must run on every call:
        // it was previously computed inside this same cached closure, so
        // under a persistent object cache (Redis/Memcached — wp_cache_* here
        // is a no-op cache otherwise) the first visitor's assigned variant
        // would be cached and served to every other visitor for the
        // product's remaining HOUR_IN_SECONDS TTL.
        $groups = Cache::remember(
            AddonCacheInvalidator::productCacheKey($product_id),
            HOUR_IN_SECONDS,
            function () use ($product_id): array {
                return $this->queryProductAddons($product_id);
            }
        );

        $groups = $resolve_ab($groups);

        $groups = array_values(array_filter(
            $groups,
            fn (array $group): bool => $this->group_settings->isVisible($group)
        ));

        // Fail closed (D-14A §6 row 9, owner decision B): a group with a
        // price type or a restricting setting that nothing registered here
        // can read (Dhyan Product Options Pro off) is hidden everywhere — product
        // page, Store API, price preview, validation and cart totals — and
        // an unregistered layout is shown stacked. Stored data is untouched.
        $groups = array_values(array_map(
            [$this->unsupported, 'effective'],
            array_filter($groups, [$this->unsupported, 'isSupported'])
        ));

        // Translated per request, after the cache: the cached query result
        // must stay language-neutral, otherwise under a persistent object
        // cache the first shopper's language would be served to everyone.
        // Everything downstream (product page, Store API, price preview,
        // cart item data, validation notices, order item meta) reads groups
        // from here, so all of it follows the shopper's current language.
        $groups = array_map([StringTranslator::class, 'localizeGroup'], $groups);

        /**
         * Filter add-on groups resolved for a product page or cart context.
         *
         * @param array<int, array<string, mixed>> $groups
         * @param int $product_id
         */
        return apply_filters('saue_addon_groups_for_product', $groups, $product_id);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getAllGroups(): array {
        $groups_table = $this->db->table('addon_groups');
        $sql          = "SELECT * FROM {$groups_table} WHERE status = 'active' ORDER BY " . self::GROUP_ORDER;

        $groups = $this->db->getResults($sql) ?? [];

        $result = [];

        foreach ($groups as $group) {
            $result[] = $this->formatGroup($group);
        }

        return $result;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getAllGroupsForAdmin(): array {
        $groups_table = $this->db->table('addon_groups');
        $groups       = $this->db->getResults("SELECT * FROM {$groups_table} ORDER BY " . self::GROUP_ORDER) ?? [];

        return array_map(fn (object $group): array => $this->formatGroup($group, true), $groups);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function getGroupById(int $group_id): ?array {
        $groups_table = $this->db->table('addon_groups');
        $group        = $this->db->getRow(
            "SELECT * FROM {$groups_table} WHERE id = %d",
            [$group_id]
        );

        return $group ? $this->formatGroup($group, true) : null;
    }

    /**
     * @param array<string, mixed> $data
     * @param array<int, array<string, mixed>> $fields
     * @param array<int, array<string, mixed>> $assignments
     */
    public function createGroup(array $data, array $fields = [], array $assignments = []): int {
        if (isset($data['settings']) && is_array($data['settings'])) {
            $data['settings_json'] = wp_json_encode($data['settings']) ?: '{}';
            unset($data['settings']);
        }

        $group_id = $this->db->insert('addon_groups', $data);

        foreach ($fields as $field) {
            $pricing    = $field['pricing'] ?? [];
            $conditions = $field['conditions'] ?? null;
            unset($field['pricing'], $field['conditions']);
            $field_id   = $this->createField($group_id, $field, $pricing);
            $this->saveFieldCondition($field_id, $conditions);
        }

        foreach ($assignments as $assignment) {
            $this->createAssignment(
                $group_id,
                (string) ($assignment['target_type'] ?? 'global'),
                isset($assignment['target_id']) ? (int) $assignment['target_id'] : null
            );
        }

        $this->invalidateGroupCache($group_id);
        $this->syncTranslatableStrings($group_id);

        return $group_id;
    }

    /**
     * Clone a group with fields, pricing, settings, assignments, and remapped conditional logic.
     *
     * The copy is always saved as a draft. It keeps the original's assignments
     * (so the editor still shows the product/category) but stays off the
     * storefront until the merchant activates it — otherwise shoppers would see
     * two identical groups on the same product page.
     */
    public function duplicateGroup(int $group_id): int {
        $group = $this->getGroupById($group_id);

        if ($group === null) {
            return 0;
        }

        /* translators: %s: name of the add-on group being duplicated */
        $new_group_id = $this->cloneGroup($group, sprintf(__('%s (copy)', 'dhyan-product-options'), $group['name']), 'draft', true);

        if ($new_group_id > 0) {
            $this->syncTranslatableStrings($new_group_id);
        }

        return $new_group_id;
    }

    /**
     * Insert a copy of a formatted group (as returned by getGroupById()) with
     * its fields, pricing, settings, and remapped field conditions.
     *
     * @param array<string, mixed> $group
     */
    private function cloneGroup(array $group, string $name, string $status, bool $copy_assignments): int {
        $settings = is_array($group['settings'] ?? null) ? $group['settings'] : [];

        $new_group_id = $this->db->insert('addon_groups', [
            'name'          => $name,
            'description'   => $group['description'],
            'priority'      => $group['priority'],
            'status'        => $status,
            'scope'         => $group['scope'],
            'settings_json' => $settings !== [] ? (wp_json_encode($settings) ?: '{}') : '{}',
        ]);

        if ($new_group_id <= 0) {
            return 0;
        }

        $id_map = [];

        foreach ($group['fields'] ?? [] as $field) {
            $old_id  = (int) ($field['id'] ?? 0);
            $pricing = $field['pricing'] ?? [];
            unset($field['id'], $field['pricing'], $field['conditions']);
            $field   = $this->prepareFieldDataForStorage($field);
            $new_id  = $this->createField($new_group_id, $field, $pricing);

            if ($old_id > 0) {
                $id_map[ $old_id ] = $new_id;
            }
        }

        foreach ($group['fields'] ?? [] as $field) {
            $old_id = (int) ($field['id'] ?? 0);

            if ($old_id <= 0 || ! isset($id_map[ $old_id ])) {
                continue;
            }

            $this->saveFieldCondition(
                $id_map[ $old_id ],
                $this->remapFieldConditions($field['conditions'] ?? null, $id_map)
            );
        }

        // P3 D1: the copy gets exactly the source's rows. An unassigned source
        // gives an unassigned copy (before, it got a row from the scope column,
        // which made it store-wide for a `global` scope).
        if ($copy_assignments) {
            foreach ($group['assignments'] ?? [] as $assignment) {
                $this->createAssignment(
                    $new_group_id,
                    (string) ($assignment['target_type'] ?? ''),
                    isset($assignment['target_id']) ? (int) $assignment['target_id'] : null
                );
            }
        }

        $this->invalidateGroupCache($new_group_id);

        return $new_group_id;
    }

    /**
     * @param array{group: array<string, mixed>, fields: array<int, array<string, mixed>>, assignments: array<int, array<string, mixed>>} $parsed
     */
    public function importFromExchange(array $parsed, GroupExchange $exchange): int {
        $group_data = $parsed['group'];

        if (isset($group_data['settings']) && is_array($group_data['settings'])) {
            $group_data['settings_json'] = wp_json_encode($group_data['settings']) ?: '{}';
            unset($group_data['settings']);
        }

        $new_group_id = $this->db->insert('addon_groups', $group_data);

        if ($new_group_id <= 0) {
            return 0;
        }

        $key_to_id = [];

        foreach ($parsed['fields'] as $item) {
            $field_data = $item['payload'];
            $field_data['name'] = sanitize_key((string) ($item['key'] ?? $field_data['name'] ?? 'field'));

            if (($item['settings'] ?? []) !== []) {
                $field_data['settings_json'] = wp_json_encode($item['settings']) ?: '{}';
            }

            $field_id = $this->createField($new_group_id, $field_data, $item['pricing'] ?? []);
            $key_to_id[ (string) $item['key'] ] = $field_id;
        }

        foreach ($parsed['fields'] as $item) {
            $field_id = $key_to_id[ (string) $item['key'] ] ?? 0;

            if ($field_id <= 0) {
                continue;
            }

            $this->saveFieldCondition(
                $field_id,
                $exchange->mapConditionsToFieldIds($item['conditions'] ?? null, $key_to_id)
            );
        }

        // No assignment means none (P3 I1): the draft is shown nowhere until
        // someone chooses, instead of falling back to store-wide.
        foreach ($parsed['assignments'] ?? [] as $assignment) {
            $this->createAssignment(
                $new_group_id,
                (string) ($assignment['target_type'] ?? ''),
                isset($assignment['target_id']) ? (int) $assignment['target_id'] : null
            );
        }

        $this->invalidateGroupCache($new_group_id);
        $this->syncTranslatableStrings($new_group_id);

        return $new_group_id;
    }

    /**
     * @param array<string, mixed> $data
     * @param array<int, array<string, mixed>> $fields
     * @param array<int, array<string, mixed>> $assignments
     */
    public function updateGroup(int $group_id, array $data, array $fields = [], array $assignments = []): bool {
        if (isset($data['settings']) && is_array($data['settings'])) {
            $data['settings_json'] = wp_json_encode($data['settings']) ?: '{}';
            unset($data['settings']);
        }

        $previous = $this->getGroupById($group_id);
        $updated  = $this->db->update('addon_groups', $data, ['id' => $group_id]);

        if ($fields !== []) {
            $this->syncGroupFields($group_id, $fields);
        }

        if ($assignments !== []) {
            $this->deleteAssignmentsForGroup($group_id);

            foreach ($assignments as $assignment) {
                $this->createAssignment(
                    $group_id,
                    (string) ($assignment['target_type'] ?? 'global'),
                    isset($assignment['target_id']) ? (int) $assignment['target_id'] : null
                );
            }
        }

        $this->invalidateGroupCache($group_id);
        $this->syncTranslatableStrings($group_id, $previous);

        return $updated;
    }

    public function deleteGroup(int $group_id): bool {
        $previous = $this->getGroupById($group_id);

        if ($this->rule_repository !== null) {
            $this->rule_repository->deleteConditionsForEntity('group', $group_id);
        }

        $this->invalidateGroupCache($group_id);

        $this->deleteFieldsForGroup($group_id);
        $this->deleteAssignmentsForGroup($group_id);
        $deleted = $this->db->delete('addon_groups', ['id' => $group_id]);

        if ($deleted) {
            StringTranslator::syncGroup(null, $previous);
        }

        return $deleted;
    }

    /**
     * @param array<string, mixed> $field_data
     * @param array<int, array<string, mixed>> $pricing
     */
    public function createField(int $group_id, array $field_data, array $pricing = []): int {
        $field_data['group_id'] = $group_id;
        $field_id               = $this->db->insert('addon_fields', $field_data);

        if ($pricing !== []) {
            $this->savePricing($field_id, $pricing);
        }

        return $field_id;
    }

    /**
     * @param array<int, array<string, mixed>> $pricing_rows
     */
    public function savePricing(int $field_id, array $pricing_rows): void {
        $this->db->delete('pricing_rules', ['field_id' => $field_id]);

        foreach ($pricing_rows as $row) {
            $this->db->insert('pricing_rules', [
                'field_id'      => $field_id,
                'option_value'  => $row['option_value'] ?? null,
                'pricing_type'  => $row['pricing_type'] ?? 'fixed',
                'quantity_mode' => ($row['quantity_mode'] ?? 'per_quantity') === 'flat' ? 'flat' : 'per_quantity',
                'price'         => $row['price'] ?? 0,
                'formula'       => $row['formula'] ?? null,
                'min_quantity'  => max(1, (int) ($row['min_quantity'] ?? 1)),
                'max_quantity'  => isset($row['max_quantity']) && $row['max_quantity'] !== null && $row['max_quantity'] !== ''
                    ? max(1, (int) $row['max_quantity'])
                    : null,
            ]);
        }
    }

    public function createAssignment(int $group_id, string $target_type, ?int $target_id = null): int {
        return $this->db->insert('assignments', [
            'group_id'    => $group_id,
            'target_type' => $target_type,
            'target_id'   => $target_id,
            'priority'    => 10,
        ]);
    }

    private function deleteFieldsForGroup(int $group_id): void {
        foreach ($this->getFieldIdsForGroup($group_id) as $field_id) {
            $this->deleteField($field_id);
        }
    }

    /**
     * @param array<int, array<string, mixed>> $fields
     */
    private function syncGroupFields(int $group_id, array $fields): void {
        $existing_ids = $this->getFieldIdsForGroup($group_id);
        $kept_ids     = [];

        foreach ($fields as $field) {
            $pricing    = $field['pricing'] ?? [];
            $conditions = $field['conditions'] ?? null;
            unset($field['pricing'], $field['conditions']);

            $field_id = isset($field['id']) ? (int) $field['id'] : 0;

            if ($field_id > 0 && in_array($field_id, $existing_ids, true)) {
                unset($field['id']);
                $this->updateFieldRecord($field_id, $field, $pricing);
            } else {
                unset($field['id']);
                $field_id = $this->createField($group_id, $field, $pricing);
            }

            $kept_ids[] = $field_id;
            $this->saveFieldCondition($field_id, $conditions);
        }

        foreach (array_diff($existing_ids, $kept_ids) as $removed_id) {
            $this->deleteField((int) $removed_id);
        }
    }

    /**
     * @param array<string, mixed> $field_data
     * @param array<int, array<string, mixed>> $pricing
     */
    private function updateFieldRecord(int $field_id, array $field_data, array $pricing): void {
        $this->db->update('addon_fields', $field_data, ['id' => $field_id]);
        $this->savePricing($field_id, $pricing);
    }

    private function deleteField(int $field_id): void {
        if ($this->rule_repository !== null) {
            $this->rule_repository->deleteConditionsForEntity('field', $field_id);
        }

        do_action('saue_addon_field_deleted', $field_id);
        $this->db->delete('pricing_rules', ['field_id' => $field_id]);
        $this->db->delete('addon_fields', ['id' => $field_id]);
    }

    /**
     * @return array<int, int>
     */
    private function getFieldIdsForGroup(int $group_id): array {
        $fields_table = $this->db->table('addon_fields');
        $fields       = $this->db->getResults(
            "SELECT id FROM {$fields_table} WHERE group_id = %d",
            [$group_id]
        ) ?? [];

        return array_map(static fn (object $field): int => (int) $field->id, $fields);
    }

    /**
     * @param array<string, mixed>|null $conditions
     */
    private function saveFieldCondition(int $field_id, mixed $conditions): void {
        if ($this->rule_repository === null) {
            return;
        }

        $this->rule_repository->saveEntityCondition(
            'field',
            $field_id,
            is_array($conditions) ? $conditions : null
        );
    }

    /**
     * @param array<string, mixed>|null $conditions
     * @param array<int, int> $id_map
     * @return array<string, mixed>|null
     */
    private function remapFieldConditions(?array $conditions, array $id_map): ?array {
        if ($conditions === null || ($conditions['rules'] ?? []) === []) {
            return null;
        }

        $rules = [];

        foreach ($conditions['rules'] as $rule) {
            if (! is_array($rule)) {
                continue;
            }

            $old_subject = (int) ($rule['subject_id'] ?? 0);

            if ($old_subject <= 0 || ! isset($id_map[ $old_subject ])) {
                continue;
            }

            $rules[] = array_merge($rule, [
                'subject_id' => $id_map[ $old_subject ],
            ]);
        }

        if ($rules === []) {
            return null;
        }

        return array_merge($conditions, ['rules' => $rules]);
    }

    private function deleteAssignmentsForGroup(int $group_id): void {
        $this->db->delete('assignments', ['group_id' => $group_id]);
    }

    /**
     * @param array<string, mixed> $field
     * @return array<string, mixed>
     */
    private function prepareFieldDataForStorage(array $field): array {
        if (isset($field['options']) && is_array($field['options'])) {
            $field['options_json'] = wp_json_encode($field['options']) ?: '[]';
            unset($field['options']);
        }

        if (isset($field['settings']) && is_array($field['settings'])) {
            $field['settings_json'] = wp_json_encode($field['settings']) ?: '{}';
            unset($field['settings']);
        }

        return $field;
    }

    private function invalidateGroupCache(int $group_id): void {
        AddonCacheInvalidator::invalidateGroup($this->db, $group_id);
        do_action('saue_addon_group_saved', $group_id);
    }

    /**
     * Register the saved group's strings for translation (WPML, Polylang) and
     * drop strings of fields, options or texts removed since $previous.
     *
     * @param array<string, mixed>|null $previous Untranslated group before the change.
     */
    private function syncTranslatableStrings(int $group_id, ?array $previous = null): void {
        StringTranslator::syncGroup($this->getGroupById($group_id), $previous);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function queryProductAddons(int $product_id): array {
        $assignments = $this->db->table('assignments');
        $groups      = $this->db->table('addon_groups');

        $category_ids = wp_get_post_terms($product_id, 'product_cat', ['fields' => 'ids']);
        $category_ids = is_array($category_ids) ? array_map('intval', $category_ids) : [];

        $placeholders = implode(',', array_fill(0, count($category_ids) ?: 1, '%d'));
        $category_sql = $category_ids !== []
            ? "(a.target_type = 'category' AND a.target_id IN ({$placeholders}))"
            : '0=1';

        $args = array_merge(
            [$product_id],
            $category_ids
        );

        // "Exclude global add-on groups" on the product: a group matched only
        // by its `global` row is left out. It reads the assignment row, not the
        // scope column, so a group made store-wide by default (scope column
        // "product" + a `global` row, P3 case L2) is hidden too. A group also
        // assigned to this product or its category still shows.
        $global_sql = $this->productExcludesGlobalAddons($product_id)
            ? ''
            : "OR (a.target_type = 'global')";

        $sql = "
            SELECT DISTINCT ag.*
            FROM {$assignments} a
            INNER JOIN {$groups} ag ON ag.id = a.group_id AND ag.status = 'active'
            WHERE (
                (a.target_type = 'product' AND a.target_id = %d)
                OR {$category_sql}
                {$global_sql}
            )
            ORDER BY ag.priority ASC, ag.id ASC
        ";

        $groups_result = $this->db->getResults($sql, $args) ?? [];

        return array_map(fn (object $group): array => $this->formatGroup($group), $groups_result);
    }

    private function productExcludesGlobalAddons(int $product_id): bool {
        $product = wc_get_product($product_id);

        if (! $product) {
            return false;
        }

        return $product->get_meta('_saue_exclude_global_addons') === 'yes';
    }

    /**
     * @return array<string, mixed>
     */
    private function formatGroup(object $group, bool $include_meta = false): array {
        $fields_table  = $this->db->table('addon_fields');
        $pricing_table = $this->db->table('pricing_rules');
        $assignments_table = $this->db->table('assignments');

        $status_filter = $include_meta ? '' : " AND status = 'active'";
        $fields        = $this->db->getResults(
            "SELECT * FROM {$fields_table} WHERE group_id = %d{$status_filter} ORDER BY sort_order ASC",
            [(int) $group->id]
        ) ?? [];

        $formatted_fields = [];

        foreach ($fields as $field) {
            $pricing = $this->db->getResults(
                "SELECT * FROM {$pricing_table} WHERE field_id = %d",
                [(int) $field->id]
            ) ?? [];

            $formatted_field = [
                'id'          => (int) $field->id,
                'name'        => (string) $field->name,
                'label'       => (string) $field->label,
                'type'        => (string) $field->type,
                'description' => (string) ($field->description ?? ''),
                'placeholder' => (string) ($field->placeholder ?? ''),
                'required'    => (bool) $field->required,
                'sort_order'  => (int) ($field->sort_order ?? 0),
                'status'      => (string) ($field->status ?? 'active'),
                'options'     => OptionImageHelper::enrichOptions(
                    json_decode((string) ($field->options_json ?? '[]'), true) ?: [],
                    (string) $field->type
                ),
                'settings'    => json_decode((string) ($field->settings_json ?? '{}'), true) ?: [],
                'pricing'     => array_map(
                    static fn (object $row): array => [
                        'option_value'  => $row->option_value,
                        'pricing_type'  => $row->pricing_type,
                        'quantity_mode' => $row->quantity_mode ?? 'per_quantity',
                        'price'         => (float) $row->price,
                        'formula'       => (string) ($row->formula ?? ''),
                        'min_quantity'  => (int) ($row->min_quantity ?? 1),
                        'max_quantity'  => $row->max_quantity !== null ? (int) $row->max_quantity : null,
                    ],
                    $pricing
                ),
            ];

            if ($this->rule_repository !== null) {
                $formatted_field['conditions'] = $this->rule_repository->getConditionPayloadForEntity(
                    'field',
                    (int) $field->id
                );
            }

            $formatted_fields[] = $formatted_field;
        }

        $formatted = [
            'id'          => (int) $group->id,
            'name'        => (string) $group->name,
            'description' => (string) ($group->description ?? ''),
            'scope'       => (string) $group->scope,
            'priority'    => (int) ($group->priority ?? 10),
            'status'      => (string) ($group->status ?? 'active'),
            'settings'    => json_decode((string) ($group->settings_json ?? '{}'), true) ?: [],
            'fields'      => $formatted_fields,
        ];

        if ($this->rule_repository !== null) {
            $formatted['conditions'] = $this->rule_repository->getConditionPayloadForEntity(
                'group',
                (int) $group->id
            );
        }

        if ($include_meta) {
            $assignments = $this->db->getResults(
                "SELECT * FROM {$assignments_table} WHERE group_id = %d",
                [(int) $group->id]
            ) ?? [];

            $formatted['assignments'] = array_map(
                static fn (object $row): array => [
                    'id'          => (int) $row->id,
                    'target_type' => (string) $row->target_type,
                    'target_id'   => $row->target_id !== null ? (int) $row->target_id : null,
                ],
                $assignments
            );
        }

        // Deliberately untranslated: admin REST responses, duplicates,
        // templates and exports must carry the merchant's original strings.
        // Storefront translation happens in getForProduct().
        return $formatted;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getTemplates(): array {
        $groups_table = $this->db->table('addon_groups');
        $groups       = $this->db->getResults(
            "SELECT * FROM {$groups_table} WHERE status = 'template' ORDER BY name ASC, id ASC"
        ) ?? [];

        return array_map(fn (object $group): array => $this->formatGroup($group, true), $groups);
    }

    /**
     * Save a copy of a group as a reusable template.
     *
     * The original group is left untouched (status, assignments, storefront
     * visibility); the template is a separate group with no assignments.
     * Templates never reach the storefront, so their strings are not
     * registered for translation (StringTranslator::isRegistrable()).
     *
     * @return int The new template's group ID, or 0 if the group does not exist.
     */
    public function saveAsTemplate(int $group_id): int {
        $group = $this->getGroupById($group_id);

        if ($group === null) {
            return 0;
        }

        return $this->cloneGroup($group, (string) $group['name'], 'template', false);
    }

    /**
     * @param array<string, mixed> $overrides
     */
    public function createFromTemplate(int $template_id, array $overrides = []): int {
        $template = $this->getGroupById($template_id);

        if ($template === null) {
            return 0;
        }

        $new_group_id = $this->cloneGroup(
            $template,
            /* translators: %s: name of the template the new group is created from */
            sprintf(__('%s (copy)', 'dhyan-product-options'), $template['name']),
            'draft',
            false
        );

        if ($new_group_id <= 0) {
            return 0;
        }

        $payload = [];

        if (isset($overrides['name']) && trim((string) $overrides['name']) !== '') {
            $payload['name'] = sanitize_text_field((string) $overrides['name']);
        }

        $assignments = is_array($overrides['assignments'] ?? null) ? $overrides['assignments'] : [];

        // P3 T1: without "assignments" or "scope" the draft has no assignment
        // and opens on "Specific product" (the template's own scope column is
        // not a choice the merchant made for this group).
        $payload['scope'] = isset($overrides['scope'])
            ? sanitize_key((string) $overrides['scope'])
            : ($assignments !== [] ? (string) ($assignments[0]['target_type'] ?? 'product') : 'product');

        $this->db->update('addon_groups', $payload, ['id' => $new_group_id]);

        if ($assignments === [] && isset($overrides['scope'])) {
            $scope = $payload['scope'];
            $this->createAssignment(
                $new_group_id,
                $scope,
                $scope === 'global' ? null : (absint($overrides['target_id'] ?? 0) ?: null)
            );
        } else {
            foreach ($assignments as $assignment) {
                $this->createAssignment(
                    $new_group_id,
                    (string) ($assignment['target_type'] ?? 'global'),
                    isset($assignment['target_id']) ? (int) $assignment['target_id'] : null
                );
            }
        }

        $this->invalidateGroupCache($new_group_id);
        $this->syncTranslatableStrings($new_group_id);

        return $new_group_id;
    }
}
