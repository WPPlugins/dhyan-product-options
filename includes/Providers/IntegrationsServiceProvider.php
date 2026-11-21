<?php
/**
 * Registers third-party integration hooks.
 *
 * @package SmartAddOns\Core\Providers
 */

declare(strict_types=1);

namespace SmartAddOns\Core\Providers;

use SmartAddOns\Core\Addons\AddonRepository;
use SmartAddOns\Core\Core\ServiceProvider;
use SmartAddOns\Core\Integrations\IntegrationsBootstrap;

defined('ABSPATH') || exit;

class IntegrationsServiceProvider extends ServiceProvider {

    public function register(): void {
        $groups_provider = fn (): array => $this->container->make(AddonRepository::class)->getAllGroupsForAdmin();

        add_action('init', static function () use ($groups_provider): void {
            (new IntegrationsBootstrap($groups_provider))->register();
        }, 20);
    }
}
