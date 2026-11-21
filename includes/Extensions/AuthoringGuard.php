<?php
/**
 * Central Pro-authoring boundary, reused across every mutation path that can
 * introduce Pro-only content: create, update, duplicate, saveTemplate,
 * createFromTemplate, import (A/B create/update are gated separately, at the
 * REST route level, since they are entirely Pro-or-nothing endpoints).
 *
 * Asks every registered authoring policy (Extensions\AuthoringPolicyRegistry;
 * the Pro module registers FormulaPricingPolicy and GroupSettingsPolicy) and
 * returns the first refusal. Core alone registers none, so without the Pro
 * module nothing is refused. Saved Pro content always keeps running; only
 * adding or changing it (or copying it into a brand-new construct while
 * unlicensed) is blocked.
 *
 * @package SmartAddOns\Core\Extensions
 */

declare(strict_types=1);

namespace SmartAddOns\Core\Extensions;

use SmartAddOns\Core\Extensions\AuthoringPolicyInterface;

defined('ABSPATH') || exit;

class AuthoringGuard {

    /** @var list<AuthoringPolicyInterface> */
    private array $policies;

    public function __construct(AuthoringPolicyInterface ...$policies) {
        $this->policies = array_values($policies);
    }

    /**
     * The message to show when saving $fields/$settings onto $existing (the
     * group being created or edited, or null for a brand-new one) introduces
     * Pro content the current license doesn't cover, or null when the save
     * may proceed. Content matching what's already saved on $existing is
     * always grandfathered.
     *
     * @param array<int, array<string, mixed>> $fields
     * @param array<string, mixed>             $settings
     * @param array<string, mixed>|null        $existing
     */
    public function blockReasonForGroup(array $fields, array $settings, ?array $existing): ?string {
        foreach ($this->policies as $policy) {
            $reason = $policy->blockReasonForGroup($fields, $settings, $existing);

            if ($reason !== null) {
                return $reason;
            }
        }

        return null;
    }

    /**
     * The message to show when cloning $sourceGroup into a brand-new
     * construct (duplicate, save-as-template, create-from-template) would
     * carry over Pro content the current license doesn't cover. The clone is
     * a new database row with no prior saved state of its own, so its
     * content is checked exactly as a fresh create() would be — it is
     * blocked, not grandfathered, when the source's Pro content isn't
     * currently entitled, even though the source group itself keeps running.
     *
     * @param array<string, mixed> $sourceGroup As returned by AddonRepository::getGroupById().
     */
    public function blockReasonForClone(array $sourceGroup): ?string {
        return $this->blockReasonForGroup(
            is_array($sourceGroup['fields'] ?? null) ? $sourceGroup['fields'] : [],
            is_array($sourceGroup['settings'] ?? null) ? $sourceGroup['settings'] : [],
            null
        );
    }
}
