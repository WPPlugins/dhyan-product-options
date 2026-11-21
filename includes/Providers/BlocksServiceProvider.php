<?php
/**
 * WooCommerce Blocks service provider.
 *
 * @package SmartAddOns\Core\Providers
 */

declare(strict_types=1);

namespace SmartAddOns\Core\Providers;

use SmartAddOns\Core\Blocks\StoreApiCartBridge;
use SmartAddOns\Core\Blocks\StoreApiExtension;
use SmartAddOns\Core\Core\ServiceProvider;
use SmartAddOns\Core\Validation\CartValidationService;

defined('ABSPATH') || exit;

class BlocksServiceProvider extends ServiceProvider {

    public function register(): void {
        $loader = $this->container->make(\SmartAddOns\Core\Core\Loader::class);

        $bridge = new StoreApiCartBridge(
            $this->container->make(CartValidationService::class)
        );
        $bridge->register();

        $loader->addAction(
            'woocommerce_blocks_loaded',
            static function (): void {
                (new StoreApiExtension())->register();
            }
        );
    }
}
