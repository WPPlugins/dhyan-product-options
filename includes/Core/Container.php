<?php
/**
 * Simple dependency injection container.
 *
 * @package SmartAddOns\Core\Core
 */

declare(strict_types=1);

namespace SmartAddOns\Core\Core;

use RuntimeException;

defined('ABSPATH') || exit;

class Container {

    /** @var array<string, callable(self): mixed> */
    private array $bindings = [];

    /** @var array<string, mixed> */
    private array $instances = [];

    /**
     * @param callable(self): mixed $factory
     */
    public function bind(string $abstract, callable $factory): void {
        $this->bindings[ $abstract ] = $factory;
    }

    /**
     * @param callable(self): mixed $factory
     */
    public function singleton(string $abstract, callable $factory): void {
        $this->bindings[ $abstract ] = function () use ($abstract, $factory): mixed {
            if (! isset($this->instances[ $abstract ])) {
                $this->instances[ $abstract ] = $factory($this);
            }

            return $this->instances[ $abstract ];
        };
    }

    public function make(string $abstract): mixed {
        if (! isset($this->bindings[ $abstract ])) {
            throw new RuntimeException(sprintf('No binding found for: %s', esc_html($abstract)));
        }

        return ($this->bindings[ $abstract ])($this);
    }
}
