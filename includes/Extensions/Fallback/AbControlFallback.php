<?php
/**
 * A/B tests while nothing handles them (Dhyan Product Options Pro off, missing or
 * too old). D-14A S4, owner decision B1 (2026-10-18):
 * - a test with a declared winner shows only the winner;
 * - an active test without a winner shows only the control (group A).
 * Other tests change nothing, the same as Pro's resolver. Nobody is
 * assigned a variant and nothing is recorded: tests and their data stay as
 * they are for when Pro is back.
 *
 * Reads the `saue_ab_tests` table, which the core owns (D-14A §5.2).
 *
 * @package SmartAddOns\Core\Extensions\Fallback
 */

declare(strict_types=1);

namespace SmartAddOns\Core\Extensions\Fallback;

use SmartAddOns\Core\Database\QueryBuilder;
use SmartAddOns\Core\Extensions\GroupResolverInterface;

defined('ABSPATH') || exit;

final class AbControlFallback implements GroupResolverInterface {

    /** What this falls back for (GroupResolverRegistry `handles`). */
    public const HANDLES = 'ab_tests';

    /** @var \Closure(): list<object|array<string, mixed>> */
    private \Closure $load;

    /** @var list<array{id: int, a: int, b: int, winner: int, status: string}>|null */
    private ?array $tests = null;

    /**
     * @param \Closure(): list<object|array<string, mixed>> $load Rows of the A/B tests table.
     */
    public function __construct(\Closure $load) {
        $this->load = $load;
    }

    public static function fromDatabase(QueryBuilder $db): self {
        return new self(static function () use ($db): array {
            $table = $db->table('ab_tests');

            return $db->getResults(
                "SELECT id, group_a_id, group_b_id, winner_group_id, status FROM {$table}
                 WHERE status = 'active' OR (status = 'completed' AND winner_group_id IS NOT NULL)
                 ORDER BY id ASC"
            ) ?? [];
        });
    }

    public function resolve(array $groups, int $product_id): array {
        unset($product_id);

        return $this->apply($groups);
    }

    public function resolveForVisitor(array $groups, array $assignments = [], array $submitted = []): array {
        unset($assignments, $submitted);

        return $this->apply($groups);
    }

    public function sanitizeContext(mixed $raw): array {
        unset($raw);

        return [];
    }

    public function attribution(array $resolved_groups, array $context): array {
        unset($resolved_groups, $context);

        return [];
    }

    /**
     * Group IDs this fallback hides from $groups, keyed by group ID, with
     * the group shown instead (for the admin notice).
     *
     * @param array<int, array<string, mixed>> $groups
     * @return array<int, array{shown: int, reason: string}>
     */
    public function hiddenGroups(array $groups): array {
        $ids    = array_map(static fn (array $g): int => (int) ($g['id'] ?? 0), $groups);
        $hidden = [];

        foreach ($this->tests() as $test) {
            $has_a = in_array($test['a'], $ids, true);
            $has_b = in_array($test['b'], $ids, true);

            if (! $has_a && ! $has_b) {
                continue;
            }

            if ($test['winner'] > 0 && in_array($test['winner'], [$test['a'], $test['b']], true)) {
                $loser = $test['winner'] === $test['a'] ? $test['b'] : $test['a'];

                if (in_array($loser, $ids, true)) {
                    $hidden[ $loser ] = ['shown' => $test['winner'], 'reason' => 'winner'];
                }

                continue;
            }

            if ($test['status'] === 'active' && $has_a && $has_b && $test['a'] !== $test['b']) {
                $hidden[ $test['b'] ] = ['shown' => $test['a'], 'reason' => 'control'];
            }
        }

        return $hidden;
    }

    /**
     * @param array<int, array<string, mixed>> $groups
     * @return array<int, array<string, mixed>>
     */
    private function apply(array $groups): array {
        if ($groups === []) {
            return $groups;
        }

        $hidden = $this->hiddenGroups($groups);

        if ($hidden === []) {
            return $groups;
        }

        return array_values(array_filter(
            $groups,
            static fn (array $group): bool => ! isset($hidden[ (int) ($group['id'] ?? 0) ])
        ));
    }

    /**
     * @return list<array{id: int, a: int, b: int, winner: int, status: string}>
     */
    private function tests(): array {
        if ($this->tests !== null) {
            return $this->tests;
        }

        $this->tests = [];

        foreach (($this->load)() as $row) {
            $row = (array) $row;

            $this->tests[] = [
                'id'     => (int) ($row['id'] ?? 0),
                'a'      => (int) ($row['group_a_id'] ?? 0),
                'b'      => (int) ($row['group_b_id'] ?? 0),
                'winner' => (int) ($row['winner_group_id'] ?? 0),
                'status' => (string) ($row['status'] ?? ''),
            ];
        }

        return $this->tests;
    }
}
