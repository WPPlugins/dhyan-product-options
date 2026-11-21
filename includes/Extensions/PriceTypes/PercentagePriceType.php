<?php
/**
 * Percentage of the product price.
 *
 * @package SmartAddOns\Core\Extensions\PriceTypes
 */

declare(strict_types=1);

namespace SmartAddOns\Core\Extensions\PriceTypes;

defined('ABSPATH') || exit;

final class PercentagePriceType implements PriceTypeInterface {

    public function key(): string {
        return 'percentage';
    }

    public function amount(array $rule, float $base_price, int $quantity, callable $variables): float {
        unset($quantity, $variables);

        return round($base_price * (((float) ($rule['price'] ?? 0)) / 100), 2);
    }
}
