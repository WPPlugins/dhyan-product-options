<?php
/**
 * Fixed amount per option.
 *
 * @package SmartAddOns\Core\Extensions\PriceTypes
 */

declare(strict_types=1);

namespace SmartAddOns\Core\Extensions\PriceTypes;

defined('ABSPATH') || exit;

final class FixedPriceType implements PriceTypeInterface {

    public function key(): string {
        return 'fixed';
    }

    public function amount(array $rule, float $base_price, int $quantity, callable $variables): float {
        unset($base_price, $quantity, $variables);

        return (float) ($rule['price'] ?? 0);
    }
}
