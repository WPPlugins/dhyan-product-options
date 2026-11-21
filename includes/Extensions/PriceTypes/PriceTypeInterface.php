<?php
/**
 * A way of pricing an add-on option ("fixed", "percentage", ...).
 *
 * Core registers fixed and percentage. Extensions (the Pro module today, the
 * Pro add-on after the D-14A split) register more through
 * ExtensionApi::priceTypes(). The stored row shape is owned by the core
 * schema (pricing_rules: pricing_type, price, formula, quantity_mode,
 * min/max_quantity), so a price type only decides how a row turns into an
 * amount.
 *
 * @package SmartAddOns\Core\Extensions\PriceTypes
 */

declare(strict_types=1);

namespace SmartAddOns\Core\Extensions\PriceTypes;

defined('ABSPATH') || exit;

interface PriceTypeInterface {

    /** Stored value of pricing_rules.pricing_type, e.g. "fixed". */
    public function key(): string;

    /**
     * The add-on amount for one unit of this row, before the quantity
     * multiplier is applied.
     *
     * @param array<string, mixed>              $rule       Stored pricing row.
     * @param float                             $base_price Product price the add-on is attached to.
     * @param int                               $quantity   Cart / form quantity (>= 1).
     * @param callable(): array<string, float>  $variables  Lazily built formula variables
     *                                                      ({base}, {qty}, {field:ID}).
     */
    public function amount(array $rule, float $base_price, int $quantity, callable $variables): float;
}
