<?php
/**
 * Groups this site cannot show safely (D-14A §6 row 9, owner decision B).
 *
 * The core decides from what is registered, never from which plugin is
 * active, so "Dhyan Product Options Pro off, missing or too old" all look the same.
 * A group is unsupported when:
 * - one of its price rows has a price type nobody registered (formula
 *   without Pro): it is hidden, never priced as something else;
 * - it has a setting nobody registered with any non-empty value (Pro's
 *   role and date visibility): it is hidden, because that setting may hide
 *   the group from some shoppers.
 * A display layout nobody registered (accordion without Pro) does not hide
 * the group: it is shown stacked. Stored data is never changed here.
 *
 * @package SmartAddOns\Core\Extensions\Fallback
 */

declare(strict_types=1);

namespace SmartAddOns\Core\Extensions\Fallback;

use SmartAddOns\Core\Addons\UnknownValueSanitizer;
use SmartAddOns\Core\Extensions\GroupSettings\DisplayGroupSetting;
use SmartAddOns\Core\Extensions\GroupSettings\GroupSettingRegistry;
use SmartAddOns\Core\Extensions\PriceTypes\PriceTypeRegistry;

defined('ABSPATH') || exit;

final class UnsupportedGroups {

    public function __construct(
        private PriceTypeRegistry $price_types,
        private GroupSettingRegistry $group_settings
    ) {}

    /**
     * Why the group must be hidden: `price_type:<key>` and `setting:<key>`
     * entries; [] when it can be shown.
     *
     * @param array<string, mixed> $group
     * @return list<string>
     */
    public function reasons(array $group): array {
        $reasons = [];

        foreach (is_array($group['fields'] ?? null) ? $group['fields'] : [] as $field) {
            foreach (is_array($field['pricing'] ?? null) ? $field['pricing'] : [] as $row) {
                $type = (string) (is_array($row) ? ($row['pricing_type'] ?? '') : '');

                if ($type !== '' && ! $this->price_types->has($type) && ! in_array('price_type:' . $type, $reasons, true)) {
                    $reasons[] = 'price_type:' . $type;
                }
            }
        }

        $settings = is_array($group['settings'] ?? null) ? $group['settings'] : [];

        foreach ($this->group_settings->unregisteredKeys($settings) as $key) {
            if (UnknownValueSanitizer::hasContent($settings[ $key ])) {
                $reasons[] = 'setting:' . $key;
            }
        }

        return $reasons;
    }

    /** @param array<string, mixed> $group */
    public function isSupported(array $group): bool {
        return $this->reasons($group) === [];
    }

    /**
     * The group as the storefront shows it here: a layout nobody registered
     * becomes the stacked layout. Stored data is not changed.
     *
     * @param array<string, mixed> $group
     * @return array<string, mixed>
     */
    public function effective(array $group): array {
        $settings = is_array($group['settings'] ?? null) ? $group['settings'] : [];

        if ($this->group_settings->unregisteredLayout($settings) === null) {
            return $group;
        }

        $group['settings'][ DisplayGroupSetting::KEY ]['layout'] = DisplayGroupSetting::DEFAULT_LAYOUT;

        return $group;
    }
}
