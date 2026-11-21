<?php
/**
 * Registry of add-on price types.
 *
 * @package SmartAddOns\Core\Extensions\PriceTypes
 */

declare(strict_types=1);

namespace SmartAddOns\Core\Extensions\PriceTypes;

defined('ABSPATH') || exit;

class PriceTypeRegistry {

    /** Price type used when a row names none, or one that is not registered. */
    public const DEFAULT_TYPE = 'fixed';

    /** @var array<string, PriceTypeInterface> */
    private array $types = [];

    /**
     * Core price types only: fixed and percentage.
     */
    public static function createDefault(): self {
        $registry = new self();
        $registry->register(new FixedPriceType());
        $registry->register(new PercentagePriceType());

        return $registry;
    }

    public function register(PriceTypeInterface $type): void {
        $this->types[ $type->key() ] = $type;
    }

    public function has(string $key): bool {
        return isset($this->types[ $key ]);
    }

    public function get(string $key): ?PriceTypeInterface {
        return $this->types[ $key ] ?? null;
    }

    /**
     * @return list<string>
     */
    public function keys(): array {
        return array_keys($this->types);
    }

    /**
     * The price type for a stored row. A row whose type is not registered is
     * priced as fixed, which is what the plugin has always done with an
     * unknown pricing_type. (After the split, a missing Pro add-on must not
     * reprice saved rows silently; D-14A §6 row 9 makes the storefront hide
     * such groups instead. That is stage S4.)
     *
     * @param array<string, mixed> $rule
     */
    public function forRule(array $rule): PriceTypeInterface {
        $key = (string) ($rule['pricing_type'] ?? self::DEFAULT_TYPE);

        return $this->types[ $key ] ?? $this->types[ self::DEFAULT_TYPE ] ?? new FixedPriceType();
    }
}
