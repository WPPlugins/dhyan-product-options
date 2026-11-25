<?php
/**
 * Admin service provider.
 *
 * @package SmartAddOns\Core\Providers
 */

declare(strict_types=1);

namespace SmartAddOns\Core\Providers;

use SmartAddOns\Core\Admin\AdminController;
use SmartAddOns\Core\Admin\AssignmentNotice;
use SmartAddOns\Core\Admin\FallbackNotice;
use SmartAddOns\Core\Admin\OrderUploadDisplay;
use SmartAddOns\Core\Admin\ProductAddonSettings;
use SmartAddOns\Core\Core\ServiceProvider;
use SmartAddOns\Core\Upload\OrderUploadRepository;

defined('ABSPATH') || exit;

class AdminServiceProvider extends ServiceProvider {

    public function register(): void {
        $loader  = $this->container->make(\SmartAddOns\Core\Core\Loader::class);
        $admin   = new AdminController();
        $uploads = new OrderUploadDisplay($this->container->make(OrderUploadRepository::class));
        $product = new ProductAddonSettings();

        $loader->addAction('admin_menu', [$admin, 'registerMenus']);
        $loader->addAction('admin_enqueue_scripts', [$admin, 'enqueueAssets']);
        $loader->addAction('admin_enqueue_scripts', [$uploads, 'enqueueAssets']);
        $loader->addFilter('admin_body_class', [$admin, 'adminBodyClass']);

        // Onboarding W1: links on our row of the Plugins screen.
        if (defined('SAUE_CORE_BASE')) {
            $loader->addFilter('plugin_action_links_' . SAUE_CORE_BASE, [$admin, 'pluginActionLinks']);
        }
        $loader->addFilter('plugin_row_meta', [$admin, 'pluginRowMeta'], 10, 2);

        // D-14A S4 decision B: groups hidden or changed while Pro is off.
        $fallback_notice = new FallbackNotice(
            $this->container->make(\SmartAddOns\Core\Addons\AddonRepository::class),
            $this->container->make(\SmartAddOns\Core\Extensions\Fallback\UnsupportedGroups::class),
            $this->container->make(\SmartAddOns\Core\Extensions\GroupSettings\GroupSettingRegistry::class),
            $this->container->make(\SmartAddOns\Core\Extensions\GroupResolverRegistry::class)
        );
        $loader->addAction('admin_notices', [$fallback_notice, 'render']);
        $loader->addAction('admin_post_' . FallbackNotice::ACTION, [$fallback_notice, 'dismiss']);

        // P3 §7: groups saved before explicit assignments need a look.
        $assignment_notice = new AssignmentNotice(
            $this->container->make(\SmartAddOns\Core\Addons\AddonRepository::class),
            $this->container->make(\SmartAddOns\Core\Addons\AssignmentRules::class)
        );
        $loader->addAction('admin_notices', [$assignment_notice, 'render']);
        $loader->addAction('admin_post_' . AssignmentNotice::ACTION, [$assignment_notice, 'dismiss']);

        // What this site can price and show, so the builder locks the rest
        // instead of rewriting it (SAUE_ADMIN.supported; D-14A S4).
        $container = $this->container;
        $loader->addFilter(
            'saue_admin_script_data',
            static function (array $data) use ($container): array {
                $settings = $container->make(\SmartAddOns\Core\Extensions\GroupSettings\GroupSettingRegistry::class)->supported();

                $data['supported'] = [
                    'priceTypes'    => $container->make(\SmartAddOns\Core\Extensions\PriceTypes\PriceTypeRegistry::class)->keys(),
                    'groupSettings' => $settings['keys'],
                    'layouts'       => $settings['layouts'],
                ];

                return $data;
            }
        );
        $loader->addAction('woocommerce_after_order_itemmeta', [$uploads, 'renderOrderItemUploads'], 10, 3);
        $loader->addAction('woocommerce_product_options_general_product_data', [$product, 'renderFields']);
        $loader->addAction('woocommerce_admin_process_product_object', [$product, 'saveProduct']);
    }
}
