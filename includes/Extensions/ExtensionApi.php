<?php
/**
 * The core's public extension API (D-14A §5.3).
 *
 * Passed to `saue_core_loaded` once the core has built its services and
 * before its providers register hooks. Extensions (the Pro module today, the
 * Pro add-on after stage S3) register price types, group settings, authoring
 * policies, group resolvers, service providers and hooks through it. The
 * core has no notion of licensing (D-14A S3a moved the S2 licensing adapter
 * into the Pro module, which also removed the S2-era useLicensing()).
 *
 *   add_action('saue_core_loaded', static function (ExtensionApi $api): void {
 *       if ($api->version() < 1) { return; }
 *       $api->priceTypes()->register(new MyPriceType());
 *   });
 *
 * VERSION goes up only on a breaking change to this API.
 *
 * @package SmartAddOns\Core\Extensions
 */

declare(strict_types=1);

namespace SmartAddOns\Core\Extensions;

use SmartAddOns\Core\Core\Container;
use SmartAddOns\Core\Core\Loader;
use SmartAddOns\Core\Core\ServiceProvider;
use SmartAddOns\Core\Extensions\GroupSettings\GroupSettingRegistry;
use SmartAddOns\Core\Extensions\PriceTypes\PriceTypeRegistry;

defined('ABSPATH') || exit;

final class ExtensionApi {

    public const VERSION = 1;

    /** @var list<ServiceProvider> */
    private array $providers = [];

    public function __construct(private Container $container) {}

    public function version(): int {
        return self::VERSION;
    }

    public function container(): Container {
        return $this->container;
    }

    public function loader(): Loader {
        return $this->container->make(Loader::class);
    }

    public function priceTypes(): PriceTypeRegistry {
        return $this->container->make(PriceTypeRegistry::class);
    }

    public function groupSettings(): GroupSettingRegistry {
        return $this->container->make(GroupSettingRegistry::class);
    }

    public function authoringPolicies(): AuthoringPolicyRegistry {
        return $this->container->make(AuthoringPolicyRegistry::class);
    }

    public function groupResolvers(): GroupResolverRegistry {
        return $this->container->make(GroupResolverRegistry::class);
    }

    /**
     * A service provider whose register() runs right after the core's own.
     */
    public function addProvider(ServiceProvider $provider): void {
        $this->providers[] = $provider;
    }

    /**
     * @return list<ServiceProvider>
     */
    public function providers(): array {
        return $this->providers;
    }
}
