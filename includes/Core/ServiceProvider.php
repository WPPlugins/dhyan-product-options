<?php
/**
 * Abstract service provider.
 *
 * @package SmartAddOns\Core\Core
 */

declare(strict_types=1);

namespace SmartAddOns\Core\Core;

defined('ABSPATH') || exit;

abstract class ServiceProvider {

    public function __construct(protected Container $container) {}

    abstract public function register(): void;
}
