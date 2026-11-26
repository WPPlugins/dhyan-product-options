<?php
/**
 * Import from WooCommerce Product Add-Ons (importer plan
 * docs/plans/PRODUCT-ADDONS-IMPORTER-PLAN-2026-11.md, owner approval
 * 2026-11-25).
 *
 * Scan reads and writes nothing. Run imports one step at a time (the global
 * groups, then one page of products), so no request runs long on shared
 * hosting; the admin screen drives the steps.
 *
 * Every group goes through the same path as our JSON import:
 * GroupExchange::parseImportPayload() (always a draft),
 * AssignmentRules::forImport() (P3 rule I1: only explicit assignments, never
 * a store-wide fallback) and AddonRepository::importFromExchange(). A global
 * group that applies to all products gets a `global` row only when the
 * merchant ticked it (owner decision 3).
 *
 * @package SmartAddOns\Core\Importers\ProductAddons
 */

declare(strict_types=1);

namespace SmartAddOns\Core\Importers\ProductAddons;

use SmartAddOns\Core\Addons\AddonCacheInvalidator;
use SmartAddOns\Core\Addons\AddonRepository;
use SmartAddOns\Core\Addons\AddonValidator;
use SmartAddOns\Core\Addons\AssignmentRules;
use SmartAddOns\Core\Addons\GroupExchange;
use SmartAddOns\Core\Extensions\AuthoringGuard;

defined('ABSPATH') || exit;

final class ProductAddonsImporter {

    /** Count keys shared by scan (predicted) and run (done), plan §6.3 item 3. */
    public const COUNT_KEYS = [
        'groups_created',
        'groups_skipped',
        'groups_not_imported',
        'groups_failed',
        'fields_exact',
        'fields_approx',
        'fields_no',
        'exclude_set',
    ];

    public const EXCLUDE_META = '_saue_exclude_global_addons';

    /** @var callable(int): bool */
    private $exclude_writer;

    /** @var callable(int): bool */
    private $exclude_reader;

    /**
     * @param (callable(int): bool)|null $exclude_writer Switches on our "Exclude global add-on groups"
     *                                                  for a product; true when it changed.
     * @param (callable(int): bool)|null $exclude_reader Whether that setting is already on.
     */
    public function __construct(
        private ProductAddonsSource $source,
        private ProductAddonsMapper $mapper,
        private GroupExchange $exchange,
        private AddonValidator $validator,
        private AssignmentRules $rules,
        private AddonRepository $repository,
        private ProductAddonsImportMap $map,
        private ?AuthoringGuard $guard = null,
        ?callable $exclude_writer = null,
        ?callable $exclude_reader = null
    ) {
        $this->exclude_writer = $exclude_writer ?? [self::class, 'writeExcludeFlag'];
        $this->exclude_reader = $exclude_reader ?? [self::class, 'excludeFlagIsOn'];
    }

    public function isAvailable(): bool {
        return $this->source->isAvailable();
    }

    public function lastReport(): ?array {
        return $this->map->report();
    }

    // ── Scan (read-only) ────────────────────────────────────────────────

    /**
     * @return array{items: list<array<string, mixed>>, counts: array<string, int>}|null
     */
    public function scanGlobals(): ?array {
        $groups = $this->source->globalGroups();

        if ($groups === null) {
            return null;
        }

        $items = $this->globalItems($groups);

        return [
            'items'  => array_map(fn (array $item): array => $this->preview($item, false), $items),
            'counts' => $this->predictCounts($items, []),
        ];
    }

    /**
     * @return array{items: list<array<string, mixed>>, excludes: list<array<string, mixed>>, counts: array<string, int>, page: int, total: int, total_pages: int}|null
     */
    public function scanProducts(int $page): ?array {
        $read = $this->readProducts($page);

        if ($read === null) {
            return null;
        }

        return [
            'items'       => array_map(fn (array $item): array => $this->preview($item, false), $read['items']),
            'excludes'    => array_map(static fn (array $exclude): array => [
                'product_id' => $exclude['product_id'],
                'name'       => $exclude['name'],
                'already_on' => $exclude['already_on'],
                'lines'      => $exclude['lines'],
            ], $read['excludes']),
            'counts'      => $this->predictCounts($read['items'], $read['excludes']),
            'page'        => $read['page'],
            'total'       => $read['total'],
            'total_pages' => $read['total_pages'],
        ];
    }

    // ── Run ─────────────────────────────────────────────────────────────

    /**
     * Imports every global group. Starts a new stored report.
     *
     * @param list<int> $all_products Source IDs of the "all products" groups the merchant ticked.
     * @return array{counts: array<string, int>, lines: list<array<string, mixed>>}|null
     */
    public function runGlobals(array $all_products): ?array {
        $groups = $this->source->globalGroups();

        if ($groups === null) {
            return null;
        }

        $ticked = array_map('absint', $all_products);
        $result = $this->emptyResult();

        foreach ($this->globalItems($groups) as $item) {
            $this->importItem($item, in_array($item['source_id'], $ticked, true), $result);
        }

        $this->map->addToReport($result, true);

        return $result;
    }

    /**
     * Imports one page of products' own add-ons and, when chosen, switches on
     * "Exclude global add-on groups" where Product Add-Ons had "Use Global
     * Add-Ons?" unticked.
     *
     * @return array{counts: array<string, int>, lines: list<array<string, mixed>>, page: int, total_pages: int}|null
     */
    public function runProducts(int $page, bool $set_exclude): ?array {
        $read = $this->readProducts($page);

        if ($read === null) {
            return null;
        }

        $result = $this->emptyResult();

        foreach ($read['items'] as $item) {
            $this->importItem($item, false, $result);
        }

        foreach ($read['excludes'] as $exclude) {
            if ($set_exclude && ($this->exclude_writer)($exclude['product_id'])) {
                ++$result['counts']['exclude_set'];
            }

            foreach ($exclude['lines'] as $line) {
                $result['lines'][] = $line;
            }
        }

        $this->map->addToReport($result, false);

        return $result + ['page' => $read['page'], 'total_pages' => $read['total_pages']];
    }

    // ── Items ───────────────────────────────────────────────────────────

    /**
     * @param list<array<string, mixed>> $groups
     * @return list<array<string, mixed>>
     */
    private function globalItems(array $groups): array {
        $items = [];

        foreach ($groups as $group) {
            $source_id = absint($group['id'] ?? 0);

            if ($source_id <= 0) {
                continue;
            }

            $name = sanitize_text_field((string) ($group['name'] ?? ''));

            if ($name === '') {
                $name = sprintf(
                    /* translators: %d: ID of the global add-on group in WooCommerce Product Add-Ons */
                    __('Global add-on group #%d', 'dhyan-product-options'),
                    $source_id
                );
            }

            $categories = array_values(array_unique(array_filter(
                array_map('absint', is_array($group['restrict_to_categories'] ?? null) ? $group['restrict_to_categories'] : []),
                static fn (int $id): bool => $id > 0
            )));

            $items[] = $this->item(
                'global',
                $source_id,
                $name,
                AddonValidator::sanitizePriority($group['priority'] ?? null),
                is_array($group['fields'] ?? null) ? $group['fields'] : [],
                $group,
                ['categories' => $categories, 'all_products' => $categories === [], 'product_id' => null]
            );
        }

        return $items;
    }

    /**
     * @return array{items: list<array<string, mixed>>, excludes: list<array<string, mixed>>, page: int, total: int, total_pages: int}|null
     */
    private function readProducts(int $page): ?array {
        $products = $this->source->productsPage($page);

        if ($products === null) {
            return null;
        }

        $items    = [];
        $excludes = [];
        $globals  = null;

        foreach ($products['items'] as $product) {
            $product_id = absint($product['id'] ?? 0);

            if ($product_id <= 0) {
                continue;
            }

            $product_name = sanitize_text_field((string) ($product['name'] ?? ''));

            if ($product_name === '') {
                $product_name = sprintf(
                    /* translators: %d: product ID */
                    __('Product #%d', 'dhyan-product-options'),
                    $product_id
                );
            }

            $addons = is_array($product['addons'] ?? null) ? $product['addons'] : [];

            if ($addons !== []) {
                $items[] = $this->item(
                    'product',
                    $product_id,
                    sprintf(
                        /* translators: %s: product name */
                        __('%s — add-ons', 'dhyan-product-options'),
                        $product_name
                    ),
                    ProductAddonsMapper::PRODUCT_GROUP_PRIORITY,
                    $addons,
                    $addons,
                    ['categories' => [], 'all_products' => false, 'product_id' => $product_id]
                );
            }

            if (! empty($product['exclude_global_add_ons']) && $product['exclude_global_add_ons'] !== 'no') {
                $globals    = $globals ?? $this->source->globalGroups() ?? [];
                $excludes[] = [
                    'product_id' => $product_id,
                    'name'       => $product_name,
                    'already_on' => (bool) ($this->exclude_reader)($product_id),
                    'lines'      => $this->excludeConflicts($product, $product_name, $globals),
                ];
            }
        }

        return [
            'items'       => $items,
            'excludes'    => $excludes,
            'page'        => max(1, $page),
            'total'       => $products['total'],
            'total_pages' => $products['total_pages'],
        ];
    }

    /**
     * Plan §3, decision 5: in Product Add-Ons "Use Global Add-Ons?" unticked
     * hides every global group, category groups included; ours hides only
     * "All products" groups. Report each category group that still covers
     * the product; change nothing.
     *
     * @param array<string, mixed>       $product
     * @param list<array<string, mixed>> $globals
     * @return list<array<string, mixed>>
     */
    private function excludeConflicts(array $product, string $product_name, array $globals): array {
        $product_categories = [];

        foreach (is_array($product['categories'] ?? null) ? $product['categories'] : [] as $category) {
            $id = is_array($category) ? absint($category['id'] ?? 0) : absint($category);

            if ($id > 0) {
                $product_categories[] = $id;
            }
        }

        $lines = [];

        foreach ($this->globalItems($globals) as $item) {
            if ($item['mapped']['field_count'] === 0 || array_intersect($item['categories'], $product_categories) === []) {
                continue;
            }

            $lines[] = self::publicLine(ProductAddonsMapper::line(
                'exclude_conflict',
                ProductAddonsMapper::APPROX,
                '',
                sprintf(
                    /* translators: 1: product name, 2: add-on group name */
                    __('In Product Add-Ons, "%1$s" hides global add-ons, but "%2$s" will still show on it. Assign that group to products instead if this matters.', 'dhyan-product-options'),
                    $product_name,
                    $item['name']
                )
            ), $item['name'], null);
        }

        return $lines;
    }

    /**
     * @param list<mixed>          $addons
     * @param array<string, mixed> $extra
     * @return array<string, mixed>
     */
    private function item(string $kind, int $source_id, string $name, int $priority, array $addons, mixed $raw, array $extra): array {
        $source = $kind . ':' . $source_id;
        $hash   = ProductAddonsImportMap::hash($raw);

        return array_merge($extra, [
            'source'    => $source,
            'kind'      => $kind,
            'source_id' => $source_id,
            'name'      => $name,
            'hash'      => $hash,
            'mapped'    => $this->mapper->mapGroup($name, $priority, $addons),
            'existing'  => $this->existing($source, $hash),
        ]);
    }

    /**
     * @return array{group_id: int, changed: bool}|null Null when never imported, or its group was deleted.
     */
    private function existing(string $source, string $hash): ?array {
        $entry = $this->map->get($source);

        if ($entry === null || $this->repository->getGroupById($entry['group_id']) === null) {
            return null;
        }

        return ['group_id' => $entry['group_id'], 'changed' => $entry['hash'] !== $hash];
    }

    /**
     * @param array<string, mixed> $item
     * @return array<string, mixed>
     */
    private function preview(array $item, bool $ticked): array {
        $lines = $item['existing'] !== null
            ? [$this->alreadyLine($item)]
            : array_merge($this->mappedLines($item, null), $this->assignmentLines($item, $ticked, false)['lines']);

        return [
            'source'         => $item['source'],
            'kind'           => $item['kind'],
            'source_id'      => $item['source_id'],
            'name'           => $item['name'],
            'product_id'     => $item['product_id'],
            'all_products'   => $item['all_products'],
            'category_count' => count($item['categories']),
            'fields'         => $item['mapped']['stats'],
            'not_imported'   => $item['mapped']['not_imported'],
            'importable'     => $item['mapped']['field_count'] > 0,
            'existing'       => $item['existing'],
            'lines'          => $lines,
        ];
    }

    /**
     * @param list<array<string, mixed>> $items
     * @param list<array<string, mixed>> $excludes
     * @return array<string, int>
     */
    private function predictCounts(array $items, array $excludes): array {
        $counts = array_fill_keys(self::COUNT_KEYS, 0);

        foreach ($items as $item) {
            if ($item['existing'] !== null) {
                ++$counts['groups_skipped'];
                continue;
            }

            $this->addFieldCounts($counts, $item);
            ++$counts[ $item['mapped']['field_count'] > 0 ? 'groups_created' : 'groups_not_imported' ];
        }

        // Products whose flag is already on are left as they are.
        $counts['exclude_set'] = count(array_filter($excludes, static fn (array $exclude): bool => ! $exclude['already_on']));

        return $counts;
    }

    /**
     * @param array<string, mixed> $result
     */
    private function importItem(array $item, bool $ticked, array &$result): void {
        if ($item['existing'] !== null) {
            ++$result['counts']['groups_skipped'];
            $result['lines'][] = $this->alreadyLine($item);

            return;
        }

        $this->addFieldCounts($result['counts'], $item);

        if ($item['mapped']['field_count'] === 0) {
            ++$result['counts']['groups_not_imported'];
            array_push($result['lines'], ...$this->mappedLines($item, null));

            return;
        }

        $parsed = $this->exchange->parseImportPayload($item['mapped']['payload'], $this->validator);

        if ($parsed === null || $parsed['fields'] === []) {
            $this->fail($item, __('This group could not be imported.', 'dhyan-product-options'), $result);

            return;
        }

        $blocked = $this->guard?->blockReasonForGroup(
            array_map(
                static fn (array $field): array => [
                    'id'      => 0,
                    'label'   => (string) ($field['payload']['label'] ?? ''),
                    'pricing' => is_array($field['pricing'] ?? null) ? $field['pricing'] : [],
                ],
                $parsed['fields']
            ),
            is_array($parsed['group']['settings'] ?? null) ? $parsed['group']['settings'] : [],
            null
        );

        if ($blocked !== null) {
            $this->fail($item, $blocked, $result);

            return;
        }

        $assignment               = $this->assignmentLines($item, $ticked, true);
        $parsed['assignments']    = $assignment['assignments'];
        $parsed['group']['scope'] = $assignment['scope'];

        $group_id = $this->repository->importFromExchange($parsed, $this->exchange);

        if ($group_id <= 0) {
            $this->fail($item, __('This group could not be imported.', 'dhyan-product-options'), $result);

            return;
        }

        $this->map->set($item['source'], $group_id, $item['hash']);
        ++$result['counts']['groups_created'];

        $result['lines'][] = self::publicLine(
            ProductAddonsMapper::line('created', ProductAddonsMapper::INFO, '', __('Imported as a draft.', 'dhyan-product-options')),
            $item['name'],
            $group_id
        );

        foreach (array_merge($this->mappedLines($item, $group_id), $assignment['lines']) as $line) {
            $line['group_id']  = $group_id;
            $result['lines'][] = $line;
        }
    }

    /**
     * Assignments for an item (plan §3) through AssignmentRules::forImport(),
     * with a line for each target left out and for a group left without one.
     *
     * @param array<string, mixed> $item
     * @return array{assignments: list<array<string, mixed>>, scope: string, lines: list<array<string, mixed>>}
     */
    private function assignmentLines(array $item, bool $ticked, bool $for_run): array {
        if ($item['mapped']['field_count'] === 0) {
            return ['assignments' => [], 'scope' => 'product', 'lines' => []];
        }

        if ($item['kind'] === 'product') {
            $wanted = [['target_type' => 'product', 'target_id' => $item['product_id']]];
        } elseif ($item['all_products']) {
            $wanted = $ticked ? [['target_type' => 'global', 'target_id' => null]] : [];
        } else {
            $wanted = array_map(static fn (int $id): array => ['target_type' => 'category', 'target_id' => $id], $item['categories']);
        }

        $checked = $this->rules->forImport($wanted);
        $lines   = [];

        foreach ($checked['warnings'] as $warning) {
            $message = $warning['target_type'] === 'category' && $warning['target_id'] !== null
                ? sprintf(
                    /* translators: %d: product category ID */
                    __('Category #%d not found, left out.', 'dhyan-product-options'),
                    $warning['target_id']
                )
                : (string) $warning['message'];

            $lines[] = self::publicLine(
                ProductAddonsMapper::line('assignment_' . $warning['code'], ProductAddonsMapper::INFO, '', $message),
                $item['name'],
                null
            );
        }

        if ($checked['assignments'] === []) {
            if ($item['all_products'] && ! $ticked) {
                // Shown in the preview next to the group's own tick box instead.
                if ($for_run) {
                    $lines[] = self::publicLine(ProductAddonsMapper::line(
                        'all_products_unassigned',
                        ProductAddonsMapper::INFO,
                        '',
                        __('Applies to all products in Product Add-Ons; imported without a place to show. Choose where it shows before making it live.', 'dhyan-product-options')
                    ), $item['name'], null);
                }
            } else {
                $lines[] = self::publicLine(ProductAddonsMapper::line(
                    'no_targets',
                    ProductAddonsMapper::INFO,
                    '',
                    __('This group has no products or categories; choose some before making it live.', 'dhyan-product-options')
                ), $item['name'], null);
            }
        }

        return ['assignments' => $checked['assignments'], 'scope' => $checked['scope'], 'lines' => $lines];
    }

    /**
     * @param array<string, mixed> $item
     * @return list<array<string, mixed>>
     */
    private function mappedLines(array $item, ?int $group_id): array {
        return array_map(
            static fn (array $line): array => self::publicLine($line, $item['name'], $group_id),
            $item['mapped']['lines']
        );
    }

    /**
     * @param array<string, mixed> $item
     * @return array<string, mixed>
     */
    private function alreadyLine(array $item): array {
        $existing = $item['existing'];
        $message  = $existing['changed']
            ? sprintf(
                /* translators: %d: ID of the add-on group created by an earlier import */
                __('Already imported as group #%d. It has changed in Product Add-Ons since; delete that group and run the import again to bring the changes in.', 'dhyan-product-options'),
                $existing['group_id']
            )
            : sprintf(
                /* translators: %d: ID of the add-on group created by an earlier import */
                __('Already imported as group #%d, skipped.', 'dhyan-product-options'),
                $existing['group_id']
            );

        return self::publicLine(
            ProductAddonsMapper::line($existing['changed'] ? 'already_changed' : 'already', ProductAddonsMapper::INFO, '', $message),
            $item['name'],
            $existing['group_id']
        );
    }

    /**
     * @param array<string, mixed> $item
     * @param array<string, mixed> $result
     */
    private function fail(array $item, string $message, array &$result): void {
        ++$result['counts']['groups_failed'];
        $result['lines'][] = self::publicLine(
            ProductAddonsMapper::line('failed', ProductAddonsMapper::NO, '', $message),
            $item['name'],
            null
        );
    }

    /**
     * @param array<string, int>   $counts
     * @param array<string, mixed> $item
     */
    private function addFieldCounts(array &$counts, array $item): void {
        $counts['fields_exact']  += $item['mapped']['stats'][ ProductAddonsMapper::EXACT ];
        $counts['fields_approx'] += $item['mapped']['stats'][ ProductAddonsMapper::APPROX ];
        $counts['fields_no']     += $item['mapped']['stats'][ ProductAddonsMapper::NO ];
    }

    /**
     * @return array{counts: array<string, int>, lines: list<array<string, mixed>>}
     */
    private function emptyResult(): array {
        return ['counts' => array_fill_keys(self::COUNT_KEYS, 0), 'lines' => []];
    }

    /**
     * @param array{code: string, kind: string, field: string, message: string} $line
     * @return array<string, mixed>
     */
    private static function publicLine(array $line, string $group, ?int $group_id): array {
        return $line + ['group' => $group, 'group_id' => $group_id];
    }

    public static function excludeFlagIsOn(int $product_id): bool {
        $product = function_exists('wc_get_product') ? wc_get_product($product_id) : null;

        return is_object($product) && $product->get_meta(self::EXCLUDE_META) === 'yes';
    }

    /**
     * Our own product setting, written the way the product screen writes it
     * (Admin\ProductAddonSettings::saveProduct()). The source's flag is not
     * touched.
     */
    public static function writeExcludeFlag(int $product_id): bool {
        $product = function_exists('wc_get_product') ? wc_get_product($product_id) : null;

        if (! is_object($product) || $product->get_meta(self::EXCLUDE_META) === 'yes') {
            return false;
        }

        $product->update_meta_data(self::EXCLUDE_META, 'yes');
        $product->save();

        AddonCacheInvalidator::invalidateProduct($product_id);

        return true;
    }
}
