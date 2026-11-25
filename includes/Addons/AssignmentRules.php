<?php
/**
 * Where an add-on group appears: the one rule for every path that writes
 * assignments (REST create and update, import, create from template).
 *
 * A group shows on the storefront only through its assignment rows
 * (AddonRepository::queryProductAddons()). This class makes sure every row a
 * request writes was chosen on purpose: one or more products, one or more
 * categories, or "All products" (a single `global` row). A missing or empty
 * list is an error and is never turned into "All products" (P3, owner
 * decision 1, 2026-11-25). The group's `scope` column is derived from the
 * rows so the two never disagree.
 *
 * It also reports, at read time, the status of groups saved before these
 * rules (P3 §7 Option A: nothing is written on upgrade).
 *
 * @package SmartAddOns\Core\Addons
 */

declare(strict_types=1);

namespace SmartAddOns\Core\Addons;

defined('ABSPATH') || exit;

final class AssignmentRules {

    public const TYPES = ['product', 'category', 'global'];

    /** The group shows where its rows say, and the rows were chosen on purpose. */
    public const STATUS_OK = 'ok';

    /** Legacy L2: a `global` row on a group whose scope column is not `global`. */
    public const STATUS_STORE_WIDE_UNCONFIRMED = 'store_wide_unconfirmed';

    /** Legacy L3–L5: no row, an empty target, or a target that no longer exists. */
    public const STATUS_NEEDS_ASSIGNMENT = 'needs_assignment';

    /** @var callable(int): bool */
    private $product_exists;

    /** @var callable(int): bool */
    private $category_exists;

    /**
     * @param (callable(int): bool)|null $product_exists  Defaults to a `product` post of any status (no variations).
     * @param (callable(int): bool)|null $category_exists Defaults to an existing `product_cat` term.
     */
    public function __construct(?callable $product_exists = null, ?callable $category_exists = null) {
        $this->product_exists  = $product_exists ?? [self::class, 'productPostExists'];
        $this->category_exists = $category_exists ?? [self::class, 'productCategoryExists'];
    }

    /**
     * Validate a submitted assignment list (rules A1–A7).
     *
     * @param mixed       $assignments The request's `assignments` value; null when the key is missing.
     * @param string|null $scope       The request's `scope`, if it sent one.
     * @return array{assignments: list<array{target_type: string, target_id: int|null}>, scope: string}|AssignmentError
     */
    public function validate(mixed $assignments, ?string $scope = null): array|AssignmentError {
        if ($assignments === null || $assignments === []) {
            return AssignmentError::required();
        }

        // A list, not an object (array_is_list() needs PHP 8.1; the plugin supports 8.0).
        if (! is_array($assignments) || array_keys($assignments) !== range(0, count($assignments) - 1)) {
            return AssignmentError::invalid();
        }

        $clean = [];

        foreach ($assignments as $assignment) {
            if (! is_array($assignment)) {
                return AssignmentError::invalid();
            }

            $type = sanitize_key((string) ($assignment['target_type'] ?? ''));

            if (! in_array($type, self::TYPES, true)) {
                return AssignmentError::typeInvalid($type);
            }

            if ($type === 'global') {
                $clean['global'] = ['target_type' => 'global', 'target_id' => null];
                continue;
            }

            $target_id = absint($assignment['target_id'] ?? 0);

            if ($target_id <= 0) {
                return AssignmentError::targetRequired($type);
            }

            if (! $this->targetExists($type, $target_id)) {
                return AssignmentError::targetNotFound($type, $target_id);
            }

            // A7: the table has UNIQUE (group_id, target_type, target_id).
            $clean[ $type . ':' . $target_id ] = ['target_type' => $type, 'target_id' => $target_id];
        }

        $clean = array_values($clean);
        $types = array_values(array_unique(array_column($clean, 'target_type')));

        if (in_array('global', $types, true) && count($clean) > 1) {
            return AssignmentError::globalExclusive();
        }

        if (count($types) > 1) {
            return AssignmentError::mixedTypes();
        }

        $derived = $types[0];

        if ($scope !== null && sanitize_key($scope) !== $derived) {
            return AssignmentError::scopeMismatch(sanitize_key($scope), $derived);
        }

        return ['assignments' => $clean, 'scope' => $derived];
    }

    /**
     * Assignments for an import file (rule I1): rows whose targets exist here
     * are kept, the others are left out and reported. An explicit `global`
     * row is kept. When nothing usable is left, the group has no assignment
     * (it is imported as a draft and shown nowhere) instead of store-wide.
     *
     * @param mixed $assignments The file's `assignments` value.
     * @return array{assignments: list<array{target_type: string, target_id: int|null}>, scope: string, warnings: list<array{code: string, target_type: string, target_id: int|null, message: string}>}
     */
    public function forImport(mixed $assignments): array {
        $kept     = [];
        $warnings = [];

        foreach (is_array($assignments) ? $assignments : [] as $assignment) {
            if (! is_array($assignment)) {
                continue;
            }

            $type      = sanitize_key((string) ($assignment['target_type'] ?? ''));
            $target_id = isset($assignment['target_id']) ? absint($assignment['target_id']) : 0;

            if ($type === 'global') {
                $kept['global'] = ['target_type' => 'global', 'target_id' => null];
                continue;
            }

            if (! in_array($type, self::TYPES, true)) {
                $warnings[] = self::warning(AssignmentError::typeInvalid($type), $type, null);
                continue;
            }

            if ($target_id <= 0) {
                $warnings[] = self::warning(AssignmentError::targetRequired($type), $type, null);
                continue;
            }

            if (! $this->targetExists($type, $target_id)) {
                $warnings[] = self::warning(AssignmentError::targetNotFound($type, $target_id), $type, $target_id);
                continue;
            }

            $kept[ $type . ':' . $target_id ] = ['target_type' => $type, 'target_id' => $target_id];
        }

        $kept  = array_values($kept);
        $types = array_values(array_unique(array_column($kept, 'target_type')));

        // A file that mixes "All products" with targets, or products with
        // categories, does not say where the group belongs: keep none.
        if ((in_array('global', $types, true) && count($kept) > 1) || count($types) > 1) {
            $error      = in_array('global', $types, true) ? AssignmentError::globalExclusive() : AssignmentError::mixedTypes();
            $warnings[] = self::warning($error, '', null);
            $kept       = [];
            $types      = [];
        }

        return [
            'assignments' => $kept,
            // An unassigned group opens on "Specific product" in the editor.
            'scope'       => $types[0] ?? 'product',
            'warnings'    => $warnings,
        ];
    }

    /**
     * Read-time status of a stored group (getGroupById() / getAllGroupsForAdmin()
     * shape, with `assignments`).
     *
     * @param array<string, mixed> $group
     * @return array{assignment_status: string, effective_scope: string|null}
     */
    public function status(array $group): array {
        $rows  = array_values(array_filter(is_array($group['assignments'] ?? null) ? $group['assignments'] : [], 'is_array'));
        $scope = (string) ($group['scope'] ?? '');

        foreach ($rows as $row) {
            if ((string) ($row['target_type'] ?? '') === 'global') {
                return [
                    'assignment_status' => $scope === 'global' ? self::STATUS_OK : self::STATUS_STORE_WIDE_UNCONFIRMED,
                    'effective_scope'   => 'global',
                ];
            }
        }

        foreach ($rows as $row) {
            $type      = (string) ($row['target_type'] ?? '');
            $target_id = (int) ($row['target_id'] ?? 0);

            if (in_array($type, ['product', 'category'], true) && $target_id > 0 && $this->targetExists($type, $target_id)) {
                return ['assignment_status' => self::STATUS_OK, 'effective_scope' => $type];
            }
        }

        return ['assignment_status' => self::STATUS_NEEDS_ASSIGNMENT, 'effective_scope' => null];
    }

    /**
     * The group plus its read-only `assignment_status` and `effective_scope`.
     *
     * @param array<string, mixed> $group
     * @return array<string, mixed>
     */
    public function withStatus(array $group): array {
        return array_merge($group, $this->status($group));
    }

    public function hasValidAssignment(array $group): bool {
        return $this->status($group)['assignment_status'] !== self::STATUS_NEEDS_ASSIGNMENT;
    }

    private function targetExists(string $type, int $target_id): bool {
        return $type === 'product'
            ? (bool) ($this->product_exists)($target_id)
            : (bool) ($this->category_exists)($target_id);
    }

    /**
     * A product of any status (drafts can be prepared). Not a variation: the
     * storefront matches the parent product.
     */
    public static function productPostExists(int $product_id): bool {
        return function_exists('get_post_type') && get_post_type($product_id) === 'product';
    }

    public static function productCategoryExists(int $term_id): bool {
        return function_exists('term_exists') && (bool) term_exists($term_id, 'product_cat');
    }

    /**
     * @return array{code: string, target_type: string, target_id: int|null, message: string}
     */
    private static function warning(AssignmentError $error, string $type, ?int $target_id): array {
        return [
            'code'        => $error->code,
            'target_type' => $type,
            'target_id'   => $target_id,
            'message'     => $error->message,
        ];
    }
}
