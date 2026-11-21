<?php
/**
 * Sanitizes group-level settings through the registered setting keys.
 *
 * Core registers "display"; the Pro module registers "visibility" and the
 * accordion layout (see Extensions\GroupSettings and Pro\ProModule).
 *
 * @package SmartAddOns\Core\Addons
 */

declare(strict_types=1);

namespace SmartAddOns\Core\Addons;

use SmartAddOns\Core\Extensions\GroupSettings\GroupSettingRegistry;

defined('ABSPATH') || exit;

class GroupSettingsSanitizer {

    private GroupSettingRegistry $registry;

    public function __construct(?GroupSettingRegistry $registry = null) {
        $this->registry = $registry ?? GroupSettingRegistry::createDefault();
    }

    /**
     * @param array<string, mixed> $settings Incoming settings.
     * @param array<string, mixed> $stored   Stored settings; unregistered keys keep these values (D-14A S4).
     * @return array<string, mixed>
     */
    public function sanitize(array $settings, array $stored = []): array {
        return $this->registry->sanitize($settings, $stored);
    }

    /**
     * @param array<string, mixed> $settings Settings from an import file.
     * @return array<string, mixed>
     */
    public function sanitizeImported(array $settings): array {
        return $this->registry->sanitizeImported($settings);
    }
}
