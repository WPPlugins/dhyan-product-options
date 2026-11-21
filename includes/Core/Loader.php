<?php
/**
 * Hook and filter registration manager.
 *
 * @package SmartAddOns\Core\Core
 */

declare(strict_types=1);

namespace SmartAddOns\Core\Core;

defined('ABSPATH') || exit;

class Loader {

    /** @var array<int, array{0: string, 1: callable, 2: int, 3: int}> */
    private array $actions = [];

    /** @var array<int, array{0: string, 1: callable, 2: int, 3: int}> */
    private array $filters = [];

    public function addAction(string $hook, callable $callback, int $priority = 10, int $accepted_args = 1): void {
        $this->actions[] = [$hook, $callback, $priority, $accepted_args];
    }

    public function addFilter(string $hook, callable $callback, int $priority = 10, int $accepted_args = 1): void {
        $this->filters[] = [$hook, $callback, $priority, $accepted_args];
    }

    public function run(): void {
        foreach ($this->filters as [$hook, $callback, $priority, $accepted_args]) {
            add_filter($hook, $callback, $priority, $accepted_args);
        }

        foreach ($this->actions as [$hook, $callback, $priority, $accepted_args]) {
            add_action($hook, $callback, $priority, $accepted_args);
        }
    }
}
