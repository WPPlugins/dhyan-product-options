<?php
/**
 * Registered group resolvers, applied in registration order. With none
 * registered (core alone) groups pass through unchanged.
 *
 * @package SmartAddOns\Core\Extensions
 */

declare(strict_types=1);

namespace SmartAddOns\Core\Extensions;

defined('ABSPATH') || exit;

class GroupResolverRegistry implements GroupResolverInterface {

    /** @var list<GroupResolverInterface> */
    private array $resolvers = [];

    /** @var array<string, true> What the registered resolvers handle (e.g. `ab_tests`). */
    private array $handled = [];

    /** @var array<string, GroupResolverInterface> Core fallbacks by what they stand in for. */
    private array $fallbacks = [];

    /**
     * @param string $handles What this resolver takes care of (e.g. `ab_tests` for the
     *                        Pro A/B resolver). Its core fallback then stays off.
     *                        Optional and additive (D-14A S4; ExtensionApi VERSION stays 1).
     */
    public function register(GroupResolverInterface $resolver, string $handles = ''): void {
        $this->resolvers[] = $resolver;

        if ($handles !== '') {
            $this->handled[ $handles ] = true;
        }
    }

    /**
     * A core resolver that runs only while no registered resolver handles
     * $handles: the fail-closed A/B fallback (D-14A S4 decision B1).
     */
    public function setFallback(string $handles, GroupResolverInterface $fallback): void {
        $this->fallbacks[ $handles ] = $fallback;
    }

    public function handles(string $what): bool {
        return isset($this->handled[ $what ]);
    }

    /** Fallbacks in effect now (nothing registered handles them). */
    public function activeFallbacks(): array {
        return array_diff_key($this->fallbacks, $this->handled);
    }

    public function resolve(array $groups, int $product_id): array {
        foreach ($this->activeFallbacks() as $fallback) {
            $groups = $fallback->resolve($groups, $product_id);
        }

        foreach ($this->resolvers as $resolver) {
            $groups = $resolver->resolve($groups, $product_id);
        }

        return $groups;
    }

    public function resolveForVisitor(array $groups, array $assignments = [], array $submitted = []): array {
        foreach ($this->activeFallbacks() as $fallback) {
            $groups = $fallback->resolveForVisitor($groups, $assignments, $submitted);
        }

        foreach ($this->resolvers as $resolver) {
            $groups = $resolver->resolveForVisitor($groups, $assignments, $submitted);
        }

        return $groups;
    }

    /**
     * Union of what every resolver accepts (first resolver wins on a key).
     * With no resolver registered the context is always empty.
     */
    public function sanitizeContext(mixed $raw): array {
        $context = [];

        foreach ($this->resolvers as $resolver) {
            $context += $resolver->sanitizeContext($raw);
        }

        return $context;
    }

    public function attribution(array $resolved_groups, array $context): array {
        $attribution = [];

        foreach ($this->resolvers as $resolver) {
            $attribution += $resolver->attribution($resolved_groups, $context);
        }

        return $attribution;
    }
}
