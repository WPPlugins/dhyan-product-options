<?php
/**
 * Group display settings: layout and whether a collapsible group starts open.
 *
 * Core ships the stacked layout. Extensions add layouts with addLayout()
 * (the Pro module adds "accordion"); a saved layout that is no longer
 * registered sanitizes back to "stack".
 *
 * @package SmartAddOns\Core\Extensions\GroupSettings
 */

declare(strict_types=1);

namespace SmartAddOns\Core\Extensions\GroupSettings;

defined('ABSPATH') || exit;

final class DisplayGroupSetting implements GroupSettingInterface {

    public const KEY = 'display';

    public const DEFAULT_LAYOUT = 'stack';

    /** @var list<string> */
    private array $layouts = [self::DEFAULT_LAYOUT];

    public function key(): string {
        return self::KEY;
    }

    public function addLayout(string $layout): void {
        $layout = sanitize_key($layout);

        if ($layout !== '' && ! in_array($layout, $this->layouts, true)) {
            $this->layouts[] = $layout;
        }
    }

    /**
     * @return list<string>
     */
    public function layouts(): array {
        return $this->layouts;
    }

    /**
     * @return array{layout: string, default_open: bool}
     */
    public function sanitize(array $settings): array {
        $display = is_array($settings[ self::KEY ] ?? null) ? $settings[ self::KEY ] : [];
        $layout  = sanitize_key((string) ($display['layout'] ?? self::DEFAULT_LAYOUT));

        if (! in_array($layout, $this->layouts, true)) {
            $layout = self::DEFAULT_LAYOUT;
        }

        return [
            'layout'       => $layout,
            'default_open' => ! empty($display['default_open']),
        ];
    }

    public function isVisible(array $group, ?array $user_roles = null, ?int $timestamp = null): bool {
        unset($group, $user_roles, $timestamp);

        return true;
    }
}
