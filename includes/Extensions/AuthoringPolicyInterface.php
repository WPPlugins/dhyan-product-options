<?php
/**
 * A rule that can refuse saving a group (create, update, duplicate,
 * templates, import) because it introduces content the site may not author.
 *
 * Core has none. The Pro module registers the formula and group-settings
 * policies, which refuse new Pro content without an active licence and
 * always allow content that is already saved (grandfathering).
 *
 * @package SmartAddOns\Core\Extensions
 */

declare(strict_types=1);

namespace SmartAddOns\Core\Extensions;

defined('ABSPATH') || exit;

interface AuthoringPolicyInterface {

    /**
     * The message to show when the save must be refused, or null.
     *
     * @param array<int, array<string, mixed>> $fields   Sanitized incoming fields.
     * @param array<string, mixed>             $settings Sanitized incoming group settings.
     * @param array<string, mixed>|null        $existing Stored group being edited, or null for a new one.
     */
    public function blockReasonForGroup(array $fields, array $settings, ?array $existing): ?string;
}
