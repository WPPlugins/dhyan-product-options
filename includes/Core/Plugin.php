<?php
/**
 * Main plugin orchestrator.
 *
 * @package SmartAddOns\Core\Core
 */

declare(strict_types=1);

namespace SmartAddOns\Core\Core;

use SmartAddOns\Core\Addons\AddonRepository;
use SmartAddOns\Core\Addons\AddonValidator;
use SmartAddOns\Core\Addons\AssignmentRules;
use SmartAddOns\Core\Addons\GroupExchange;
use SmartAddOns\Core\Extensions\AuthoringPolicyRegistry;
use SmartAddOns\Core\Extensions\ExtensionApi;
use SmartAddOns\Core\Extensions\GroupResolverRegistry;
use SmartAddOns\Core\Extensions\Fallback\AbControlFallback;
use SmartAddOns\Core\Extensions\Fallback\UnsupportedGroups;
use SmartAddOns\Core\Extensions\GroupSettings\GroupSettingRegistry;
use SmartAddOns\Core\Extensions\PriceTypes\PriceTypeRegistry;
use SmartAddOns\Core\Extensions\AuthoringGuard;
use SmartAddOns\Core\Fields\FieldTypeRegistry;
use SmartAddOns\Core\Fields\Types\FileFieldType;
use SmartAddOns\Core\Importers\ProductAddons as PAO;
use SmartAddOns\Core\Privacy\PrivacyHooks;
use SmartAddOns\Core\Upload\OrderUploadDownloader;
use SmartAddOns\Core\Upload\OrderUploadReferences;
use SmartAddOns\Core\Upload\OrderUploadRepository;
use SmartAddOns\Core\Upload\UploadCleanup;
use SmartAddOns\Core\Upload\UploadStorage;
use SmartAddOns\Core\Upload\UploadTokenStore;
use SmartAddOns\Core\Upload\UploadValidator;
use SmartAddOns\Core\Database\Migration;
use SmartAddOns\Core\Database\QueryBuilder;
use SmartAddOns\Core\Providers\AdminServiceProvider;
use SmartAddOns\Core\Providers\BlocksServiceProvider;
use SmartAddOns\Core\Providers\FrontendServiceProvider;
use SmartAddOns\Core\Providers\IntegrationsServiceProvider;
use SmartAddOns\Core\Providers\RestApiServiceProvider;
use SmartAddOns\Core\Rules\ConditionEvaluator;
use SmartAddOns\Core\Rules\RuleEngine;
use SmartAddOns\Core\Rules\RuleRepository;
use SmartAddOns\Core\Validation\CartValidationService;
use SmartAddOns\Core\Validation\StorefrontValidator;
use SmartAddOns\Core\WooCommerce\AddonItemFormatter;
use SmartAddOns\Core\WooCommerce\PriceCalculator;

defined('ABSPATH') || exit;

class Plugin {

    private static ?Plugin $instance = null;

    private Container $container;

    private Loader $loader;

    private function __construct() {
        $this->container = new Container();
        $this->loader    = new Loader();
    }

    public static function getInstance(): self {
        if (null === self::$instance) {
            self::$instance = new self();
        }

        return self::$instance;
    }

    public function boot(): void {
        $this->registerCoreBindings();
        $this->container->make(Migration::class)->run();

        // Extensions (Dhyan Product Options Pro) hook `saue_core_loaded` from their
        // own main file; the core names none of them (D-14A S3c).
        $api = $this->container->make(ExtensionApi::class);

        /**
         * Fires once the core has built its services and registries, before
         * any hook is attached. Extensions register through $api.
         *
         * @param ExtensionApi $api
         */
        do_action('saue_core_loaded', $api);

        $this->registerProviders();

        foreach ($api->providers() as $provider) {
            $provider->register();
        }

        // Local WP / tunnels often serve the admin on a different host:port than
        // siteurl. Align REST URLs with the current request so apiFetch stays same-origin.
        // Local development only (see alignRestUrlWithRequestHost()).
        $this->loader->addFilter('rest_url', [$this, 'alignRestUrlWithRequestHost'], 10, 1);

        // Daily removal of uploads no order uses (D-14A S6.1 F2).
        $this->loader->addAction('init', [UploadCleanup::class, 'schedule']);
        $this->loader->addAction(UploadCleanup::HOOK, fn () => $this->container->make(UploadCleanup::class)->run(), 10, 0);
        // Privacy-policy text and the personal-data exporter/eraser for uploads (S7).
        $this->container->make(PrivacyHooks::class)->register();
        $this->loader->run();
    }

    /**
     * Keep rest_url() on the same host:port as the incoming HTTP request.
     *
     * Only on sites whose environment type is `local`: the Host header is
     * client-supplied, this filter rewrites every rest_url() on the site, and
     * a page cache that does not key on host could otherwise store a wrong
     * API host for every visitor (2026-10-17 audit, D-14A §7.3).
     */
    public function alignRestUrlWithRequestHost(string $url): string {
        if (! function_exists('wp_get_environment_type') || wp_get_environment_type() !== 'local') {
            return $url;
        }

        if (empty($_SERVER['HTTP_HOST'])) {
            return $url;
        }

        $parts = wp_parse_url($url);

        if (! is_array($parts) || empty($parts['host']) || empty($parts['path'])) {
            return $url;
        }

        $request_host = sanitize_text_field(wp_unslash((string) $_SERVER['HTTP_HOST']));

        if (preg_match('/^(\[[0-9a-f:]+\]|[a-z0-9.-]+)(:\d+)?$/i', $request_host) !== 1) {
            return $url;
        }

        $url_host = $parts['host'] . (isset($parts['port']) ? ':' . $parts['port'] : '');

        if (strcasecmp($url_host, $request_host) === 0) {
            return $url;
        }

        $scheme = $parts['scheme'] ?? (is_ssl() ? 'https' : 'http');
        $path   = $parts['path'] . (isset($parts['query']) ? '?' . $parts['query'] : '');

        return $scheme . '://' . $request_host . $path;
    }

    private function registerCoreBindings(): void {
        $this->container->singleton(QueryBuilder::class, static fn (): QueryBuilder => new QueryBuilder());
        $this->container->singleton(Migration::class, fn (Container $c): Migration => new Migration($c->make(QueryBuilder::class)));
        // Extension registries (D-14A §5.3). Core types only here; the Pro
        // module adds its own on `saue_core_loaded`.
        $this->container->singleton(PriceTypeRegistry::class, static fn (): PriceTypeRegistry => PriceTypeRegistry::createDefault());
        $this->container->singleton(GroupSettingRegistry::class, static fn (): GroupSettingRegistry => GroupSettingRegistry::createDefault());
        $this->container->singleton(AuthoringPolicyRegistry::class, static fn (): AuthoringPolicyRegistry => new AuthoringPolicyRegistry());
        // A/B tests fall back to the winner or the control group while no
        // registered resolver handles them (D-14A S4 decision B1).
        $this->container->singleton(
            GroupResolverRegistry::class,
            static function (Container $c): GroupResolverRegistry {
                $registry = new GroupResolverRegistry();
                $registry->setFallback(AbControlFallback::HANDLES, AbControlFallback::fromDatabase($c->make(QueryBuilder::class)));

                return $registry;
            }
        );
        $this->container->singleton(
            UnsupportedGroups::class,
            static fn (Container $c): UnsupportedGroups => new UnsupportedGroups(
                $c->make(PriceTypeRegistry::class),
                $c->make(GroupSettingRegistry::class)
            )
        );
        $this->container->singleton(ExtensionApi::class, static fn (Container $c): ExtensionApi => new ExtensionApi($c));
        $this->container->singleton(
            AddonItemFormatter::class,
            fn (Container $c): AddonItemFormatter => new AddonItemFormatter(
                $c->make(AddonRepository::class),
                $c->make(PriceCalculator::class)
            )
        );
        $this->container->singleton(RuleRepository::class, fn (Container $c): RuleRepository => new RuleRepository($c->make(QueryBuilder::class)));
        $this->container->singleton(ConditionEvaluator::class, static fn (): ConditionEvaluator => new ConditionEvaluator());
        $this->container->singleton(
            RuleEngine::class,
            fn (Container $c): RuleEngine => new RuleEngine(
                $c->make(RuleRepository::class),
                $c->make(ConditionEvaluator::class),
                $c->make(GroupSettingRegistry::class)
            )
        );
        $this->container->singleton(
            AddonRepository::class,
            fn (Container $c): AddonRepository => new AddonRepository(
                $c->make(QueryBuilder::class),
                $c->make(GroupResolverRegistry::class),
                $c->make(RuleRepository::class),
                $c->make(GroupSettingRegistry::class),
                $c->make(UnsupportedGroups::class)
            )
        );
        $this->container->singleton(UploadTokenStore::class, static fn (): UploadTokenStore => new UploadTokenStore());
        $this->container->singleton(UploadStorage::class, static fn (): UploadStorage => new UploadStorage());
        $this->container->singleton(UploadValidator::class, static fn (): UploadValidator => new UploadValidator());
        $this->container->singleton(
            OrderUploadRepository::class,
            fn (Container $c): OrderUploadRepository => new OrderUploadRepository(
                $c->make(UploadStorage::class),
                $c->make(UploadTokenStore::class)
            )
        );
        $this->container->singleton(
            UploadCleanup::class,
            static fn (Container $c): UploadCleanup => new UploadCleanup(
                $c->make(UploadStorage::class),
                new OrderUploadReferences($c->make(QueryBuilder::class), $c->make(UploadTokenStore::class))
            )
        );
        $this->container->singleton(
            PrivacyHooks::class,
            static fn (Container $c): PrivacyHooks => new PrivacyHooks(
                $c->make(OrderUploadRepository::class),
                $c->make(UploadStorage::class),
                $c->make(UploadTokenStore::class)
            )
        );
        $this->container->singleton(
            OrderUploadDownloader::class,
            fn (Container $c): OrderUploadDownloader => new OrderUploadDownloader($c->make(UploadStorage::class))
        );
        $this->container->singleton(
            FieldTypeRegistry::class,
            function (Container $c): FieldTypeRegistry {
                $registry = FieldTypeRegistry::createDefault();
                $registry->register(new FileFieldType($c->make(UploadTokenStore::class)));

                return $registry;
            }
        );
        $this->container->singleton(
            AddonValidator::class,
            fn (Container $c): AddonValidator => new AddonValidator(
                $c->make(FieldTypeRegistry::class),
                $c->make(PriceTypeRegistry::class),
                $c->make(GroupSettingRegistry::class)
            )
        );
        $this->container->singleton(GroupExchange::class, static fn (): GroupExchange => new GroupExchange());
        // P3: every REST write names where a group appears (2026-11-25).
        $this->container->singleton(AssignmentRules::class, static fn (): AssignmentRules => new AssignmentRules());
        $this->container->singleton(
            AuthoringGuard::class,
            fn (Container $c): AuthoringGuard => new AuthoringGuard(
                ...$c->make(AuthoringPolicyRegistry::class)->all()
            )
        );
        // Import from WooCommerce Product Add-Ons (importer plan, 2026-11-25).
        $this->container->singleton(
            PAO\ProductAddonsImporter::class,
            fn (Container $c): PAO\ProductAddonsImporter => new PAO\ProductAddonsImporter(
                new PAO\ProductAddonsSource(),
                new PAO\ProductAddonsMapper(),
                $c->make(GroupExchange::class),
                $c->make(AddonValidator::class),
                $c->make(AssignmentRules::class),
                $c->make(AddonRepository::class),
                new PAO\ProductAddonsImportMap(),
                $c->make(AuthoringGuard::class)
            )
        );
        $this->container->singleton(
            PriceCalculator::class,
            fn (Container $c): PriceCalculator => new PriceCalculator(
                $c->make(FieldTypeRegistry::class),
                $c->make(PriceTypeRegistry::class)
            )
        );
        $this->container->singleton(
            StorefrontValidator::class,
            fn (Container $c): StorefrontValidator => new StorefrontValidator($c->make(FieldTypeRegistry::class))
        );
        $this->container->singleton(
            CartValidationService::class,
            fn (Container $c): CartValidationService => new CartValidationService(
                $c->make(AddonRepository::class),
                $c->make(StorefrontValidator::class),
                $c->make(RuleEngine::class),
                $c->make(PriceCalculator::class),
                $c->make(GroupResolverRegistry::class)
            )
        );
        $this->container->singleton(Loader::class, fn (): Loader => $this->loader);
    }

    private function registerProviders(): void {
        $providers = [
            AdminServiceProvider::class,
            FrontendServiceProvider::class,
            RestApiServiceProvider::class,
            BlocksServiceProvider::class,
            IntegrationsServiceProvider::class,
        ];

        foreach ($providers as $provider) {
            (new $provider($this->container))->register();
        }
    }

    public function getContainer(): Container {
        return $this->container;
    }

    public function getLoader(): Loader {
        return $this->loader;
    }
}
