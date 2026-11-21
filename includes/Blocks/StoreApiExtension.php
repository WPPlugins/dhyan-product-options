<?php
/**
 * WooCommerce Blocks Store API extensions.
 *
 * @package SmartAddOns\Core\Blocks
 */

declare(strict_types=1);

namespace SmartAddOns\Core\Blocks;

use Automattic\WooCommerce\StoreApi\Schemas\V1\CartItemSchema;
use SmartAddOns\Core\WooCommerce\Hooks\PricingHooks;

defined('ABSPATH') || exit;

class StoreApiExtension {

    public function register(): void {
        if (! function_exists('woocommerce_store_api_register_endpoint_data')) {
            return;
        }

        woocommerce_store_api_register_endpoint_data([
            'endpoint'        => CartItemSchema::IDENTIFIER,
            'namespace'       => 'saue',
            'data_callback'   => [$this, 'getCartItemAddonData'],
            'schema_callback' => [$this, 'getCartItemAddonSchema'],
            'schema_type'     => ARRAY_A,
        ]);
    }

    /**
     * @param array<string, mixed> $cart_item
     * @return array<string, mixed>
     */
    public function getCartItemAddonData(array $cart_item): array {
        $addons = $cart_item['saue_addons'] ?? [];

        return [
            'addon_fields' => $addons,
            'addon_total'  => $this->calculateAddonTotal($cart_item),
        ];
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public function getCartItemAddonSchema(): array {
        return [
            'addon_fields' => [
                'description' => 'Selected add-on fields for this cart item.',
                'type'        => 'object',
                'context'     => ['view', 'edit'],
                'readonly'    => false,
            ],
            'addon_total'  => [
                'description' => 'Total add-on price for this cart item.',
                'type'        => 'string',
                'context'     => ['view'],
                'readonly'    => true,
            ],
        ];
    }

    /**
     * @param array<string, mixed> $cart_item
     */
    private function calculateAddonTotal(array $cart_item): string {
        $quantity = max(1, (int) ($cart_item['quantity'] ?? 1));
        $line_total = (float) ($cart_item['line_total'] ?? 0);
        $base_price = PricingHooks::resolveBasePrice($cart_item);
        $addon_total = max(0, $line_total - ($base_price * $quantity));

        return number_format($addon_total, 2, '.', '');
    }
}
