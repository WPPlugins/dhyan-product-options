<?php
/**
 * REST API service provider.
 *
 * @package SmartAddOns\Core\Providers
 */

declare(strict_types=1);

namespace SmartAddOns\Core\Providers;

use SmartAddOns\Core\Core\ServiceProvider;
use SmartAddOns\Core\REST\RestApiRegistrar;

defined('ABSPATH') || exit;

class RestApiServiceProvider extends ServiceProvider {

    public function register(): void {
        $loader   = $this->container->make(\SmartAddOns\Core\Core\Loader::class);
        $registrar = new RestApiRegistrar($this->container);

        $loader->addAction('rest_api_init', [$registrar, 'registerRoutes']);
    }
}
