<?php
/**
 * One top-level key of an add-on group's settings (settings_json).
 *
 * Core registers "display" (layout + default_open). Extensions register more
 * through ExtensionApi::groupSettings() — the Pro module registers
 * "visibility" (roles and dates) and adds the "accordion" layout.
 *
 * @package SmartAddOns\Core\Extensions\GroupSettings
 */

declare(strict_types=1);

namespace SmartAddOns\Core\Extensions\GroupSettings;

defined('ABSPATH') || exit;

interface GroupSettingInterface {

    /** Top-level key in the group's settings array, e.g. "display". */
    public function key(): string;

    /**
     * Sanitized value for settings[key()], from the raw settings submitted
     * for the group.
     *
     * @param array<string, mixed> $settings Raw settings (all keys).
     */
    public function sanitize(array $settings): mixed;

    /**
     * Whether this setting lets the group show to the current shopper.
     * Settings with no storefront effect return true.
     *
     * @param array<string, mixed> $group      Group with its decoded settings.
     * @param list<string>|null    $user_roles Null = the current user's roles.
     * @param int|null             $timestamp  Null = now (site time).
     */
    public function isVisible(array $group, ?array $user_roles = null, ?int $timestamp = null): bool;
}
