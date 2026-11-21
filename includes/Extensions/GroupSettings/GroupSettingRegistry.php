<?php
/**
 * Registry of group setting keys.
 *
 * @package SmartAddOns\Core\Extensions\GroupSettings
 */

declare(strict_types=1);

namespace SmartAddOns\Core\Extensions\GroupSettings;

defined('ABSPATH') || exit;

class GroupSettingRegistry {

    /** @var array<string, GroupSettingInterface> */
    private array $settings = [];

    /**
     * Core settings only: display (stacked layout).
     */
    public static function createDefault(): self {
        $registry = new self();
        $registry->register(new DisplayGroupSetting());

        return $registry;
    }

    public function register(GroupSettingInterface $setting): void {
        $this->settings[ $setting->key() ] = $setting;
    }

    public function has(string $key): bool {
        return isset($this->settings[ $key ]);
    }

    public function get(string $key): ?GroupSettingInterface {
        return $this->settings[ $key ] ?? null;
    }

    /**
     * Adds a storefront layout to the core display setting (e.g. "accordion").
     */
    public function addLayout(string $layout): void {
        $display = $this->settings[ DisplayGroupSetting::KEY ] ?? null;

        if ($display instanceof DisplayGroupSetting) {
            $display->addLayout($layout);
        }
    }

    /**
     * Sanitized settings: one entry per registered key, in registration
     * order, from $settings (the request).
     *
     * D-14A S4 decision C (R4): settings that belong to an extension which
     * is not registered here, and a display layout nobody registered, keep
     * their **stored** value. The request can neither drop nor set them, so
     * saving a group without Dhyan Product Options Pro never loses Pro settings.
     *
     * @param array<string, mixed> $settings Incoming settings.
     * @param array<string, mixed> $stored   Settings of the stored group ([] for a new group).
     * @return array<string, mixed>
     */
    public function sanitize(array $settings, array $stored = []): array {
        $clean = [];

        foreach ($this->settings as $key => $setting) {
            $clean[ $key ] = $setting->sanitize($settings);
        }

        foreach ($stored as $key => $value) {
            if (is_string($key) && $key !== '' && ! isset($this->settings[ $key ])) {
                $clean[ $key ] = $value;
            }
        }

        $layout = $this->unregisteredLayout($stored);

        if ($layout !== null && is_array($clean[ DisplayGroupSetting::KEY ] ?? null)) {
            $clean[ DisplayGroupSetting::KEY ]['layout'] = $layout;
        }

        return $clean;
    }

    /**
     * Settings from an import file: registered keys sanitized as usual;
     * unregistered keys (and an unregistered layout) kept from the file as
     * plain, size-capped data (UnknownValueSanitizer).
     *
     * @param array<string, mixed> $settings
     * @return array<string, mixed>
     */
    public function sanitizeImported(array $settings): array {
        $kept = [];

        foreach ($settings as $key => $value) {
            if (! is_string($key) || isset($this->settings[ $key ])) {
                continue;
            }

            $key   = sanitize_key($key);
            $value = \SmartAddOns\Core\Addons\UnknownValueSanitizer::cleanSetting($value);

            if ($key !== '' && $value !== null) {
                $kept[ $key ] = $value;
            }
        }

        $display = is_array($settings[ DisplayGroupSetting::KEY ] ?? null) ? $settings[ DisplayGroupSetting::KEY ] : [];
        $layout  = sanitize_key((string) ($display['layout'] ?? ''));

        if ($layout !== '') {
            $kept[ DisplayGroupSetting::KEY ] = ['layout' => $layout];
        }

        return $this->sanitize($settings, $kept);
    }

    /**
     * Registered setting keys and display layouts, for the admin app
     * (`SAUE_ADMIN.supported`, D-14A S4).
     *
     * @return array{keys: list<string>, layouts: list<string>}
     */
    public function supported(): array {
        $display = $this->settings[ DisplayGroupSetting::KEY ] ?? null;

        return [
            'keys'    => array_keys($this->settings),
            'layouts' => $display instanceof DisplayGroupSetting ? $display->layouts() : [DisplayGroupSetting::DEFAULT_LAYOUT],
        ];
    }

    /**
     * Keys in $settings with a value that no registered setting reads.
     *
     * @param array<string, mixed> $settings
     * @return list<string>
     */
    public function unregisteredKeys(array $settings): array {
        $keys = [];

        foreach ($settings as $key => $value) {
            if (is_string($key) && $key !== '' && ! isset($this->settings[ $key ])) {
                $keys[] = $key;
            }
        }

        return $keys;
    }

    /**
     * The stored display layout when no registered setting offers it
     * (e.g. `accordion` without Pro), else null.
     *
     * @param array<string, mixed> $settings
     */
    public function unregisteredLayout(array $settings): ?string {
        $display = $this->settings[ DisplayGroupSetting::KEY ] ?? null;
        $stored  = is_array($settings[ DisplayGroupSetting::KEY ] ?? null) ? $settings[ DisplayGroupSetting::KEY ] : [];
        $layout  = sanitize_key((string) ($stored['layout'] ?? ''));

        if (! $display instanceof DisplayGroupSetting || $layout === '' || in_array($layout, $display->layouts(), true)) {
            return null;
        }

        return $layout;
    }

    /**
     * Whether every registered setting lets the group show.
     *
     * @param array<string, mixed> $group
     * @param list<string>|null    $user_roles
     */
    public function isVisible(array $group, ?array $user_roles = null, ?int $timestamp = null): bool {
        foreach ($this->settings as $setting) {
            if (! $setting->isVisible($group, $user_roles, $timestamp)) {
                return false;
            }
        }

        return true;
    }
}
