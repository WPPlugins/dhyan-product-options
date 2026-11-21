<?php
/**
 * Frontend service provider.
 *
 * @package SmartAddOns\Core\Providers
 */

declare(strict_types=1);

namespace SmartAddOns\Core\Providers;

use SmartAddOns\Core\Core\ServiceProvider;
use SmartAddOns\Core\Frontend\AssetLoader;
use SmartAddOns\Core\Frontend\ProductPageRenderer;
use SmartAddOns\Core\Validation\CartValidationService;
use SmartAddOns\Core\WooCommerce\AddonItemFormatter;
use SmartAddOns\Core\WooCommerce\Hooks\CartHooks;
use SmartAddOns\Core\WooCommerce\Hooks\CheckoutHooks;
use SmartAddOns\Core\WooCommerce\Hooks\LoopAddToCartHooks;
use SmartAddOns\Core\WooCommerce\Hooks\PricingHooks;

defined('ABSPATH') || exit;

class FrontendServiceProvider extends ServiceProvider {

    public function register(): void {
        $loader          = $this->container->make(\SmartAddOns\Core\Core\Loader::class);
        $asset_loader    = new AssetLoader($this->container);
        $product_page    = new ProductPageRenderer($this->container);
        $addon_formatter = new AddonItemFormatter(
            $this->container->make(\SmartAddOns\Core\Addons\AddonRepository::class),
            $this->container->make(\SmartAddOns\Core\WooCommerce\PriceCalculator::class)
        );
        $cart_hooks = new CartHooks(
            $addon_formatter,
            $this->container->make(CartValidationService::class)
        );
        $checkout_hooks = new CheckoutHooks(
            $addon_formatter,
            $this->container->make(\SmartAddOns\Core\Addons\AddonRepository::class),
            $this->container->make(\SmartAddOns\Core\Upload\UploadTokenStore::class),
            $this->container->make(\SmartAddOns\Core\Extensions\GroupResolverRegistry::class)
        );
        $pricing_hooks  = new PricingHooks(
            $this->container->make(\SmartAddOns\Core\Addons\AddonRepository::class),
            $this->container->make(\SmartAddOns\Core\WooCommerce\PriceCalculator::class),
            $this->container->make(\SmartAddOns\Core\Upload\UploadTokenStore::class)
        );

        $loop_hooks = new LoopAddToCartHooks(
            $this->container->make(\SmartAddOns\Core\Addons\AddonRepository::class)
        );

        $loader->addAction('wp_enqueue_scripts', [$asset_loader, 'enqueueFrontendAssets']);
        $loader->addFilter('woocommerce_product_supports', [$loop_hooks, 'filterSupports'], 10, 3);
        $loader->addFilter('woocommerce_product_add_to_cart_url', [$loop_hooks, 'filterAddToCartUrl'], 10, 2);
        $loader->addFilter('woocommerce_product_add_to_cart_text', [$loop_hooks, 'filterAddToCartText'], 10, 2);
        $loader->addFilter('woocommerce_product_add_to_cart_description', [$loop_hooks, 'filterAddToCartDescription'], 10, 2);
        $loader->addFilter('woocommerce_product_has_options', [$loop_hooks, 'filterHasOptions'], 10, 2);
        $loader->addFilter('woocommerce_loop_add_to_cart_link', [$loop_hooks, 'filterLoopAddToCartLink'], 10, 2);
        $loader->addFilter('woocommerce_products_general_settings', [$loop_hooks, 'addProductSettings']);
        $loader->addAction('woocommerce_before_add_to_cart_button', [$product_page, 'renderAddonGroups'], 10);
        $loader->addFilter('render_block', [$product_page, 'injectIntoAddToCartBlock'], 10, 2);
        $loader->addFilter('woocommerce_add_to_cart_validation', [$cart_hooks, 'validateAddToCart'], 10, 6);
        $loader->addFilter('woocommerce_add_cart_item_data', [$cart_hooks, 'attachAddonData'], 10, 3);
        $loader->addFilter('woocommerce_get_cart_item_from_session', [$cart_hooks, 'restoreCartItemFromSession'], 10, 2);
        $loader->addFilter('woocommerce_get_item_data', [$cart_hooks, 'displayAddonData'], 10, 2);
        $loader->addAction('woocommerce_before_calculate_totals', [$pricing_hooks, 'modifyCartItemPrices'], 99);
        $loader->addAction('woocommerce_checkout_create_order_line_item', [$checkout_hooks, 'saveAddonMetaToOrderItem'], 10, 3);
        $loader->addAction('woocommerce_checkout_order_processed', [$checkout_hooks, 'claimOrderUploads'], 10, 1);
        $loader->addAction('woocommerce_store_api_checkout_order_processed', [$checkout_hooks, 'claimOrderUploads'], 10, 1);
        $loader->addAction('woocommerce_order_status_changed', [$checkout_hooks, 'claimOrderUploadsOnStatusChange'], 10, 4);
        $loader->addFilter('woocommerce_order_item_get_formatted_meta_data', [$checkout_hooks, 'hideInternalOrderItemMeta'], 10, 1);
    }
}
