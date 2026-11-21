<?php
/**
 * WPML string translation hooks.
 *
 * Strings are registered on every group save (StringTranslator::syncGroup())
 * and appear under WPML → String Translation in the `saue_group`,
 * `saue_field` and `saue_field_option` domains. Groups that existed before
 * WPML String Translation was active are registered once on the next admin
 * page load.
 *
 * @package SmartAddOns\Core\Integrations
 */

declare(strict_types=1);

namespace SmartAddOns\Core\Integrations;

use SmartAddOns\Core\Utilities\StringTranslator;

defined('ABSPATH') || exit;

class WpmlIntegration {

    public const BACKFILL_OPTION  = 'saue_wpml_strings_registered';
    public const BACKFILL_VERSION = '1';

    /**
     * @param (callable(): array<int, array<string, mixed>>)|null $groups_provider Untranslated groups, for the one-time backfill.
     */
    public function __construct(private $groups_provider = null) {}

    public function register(): void {
        add_filter('saue_translate_string', [$this, 'translate'], 10, 3);
        add_action('saue_register_string', [$this, 'registerString'], 10, 3);
        add_action('saue_unregister_string', [$this, 'unregisterString'], 10, 2);
        add_action('admin_init', [$this, 'backfillExistingGroups']);
    }

    public function translate(string $value, string $context, string $name): string {
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's own public hook.
        $translated = apply_filters('wpml_translate_single_string', $value, $context, $name);

        return is_string($translated) && $translated !== '' ? $translated : $value;
    }

    public function registerString(string $value, string $context, string $name): void {
        if ($value === '') {
            return;
        }

        // Add-ons are written in the site's default language, which is not
        // necessarily WPML's default string language (English).
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's own public hook.
        $language = apply_filters('wpml_default_language', null);

        if (is_string($language) && $language !== '') {
            // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's own public hook.
            do_action('wpml_register_single_string', $context, $name, $value, false, $language);

            return;
        }

        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's own public hook.
        do_action('wpml_register_single_string', $context, $name, $value);
    }

    public function unregisterString(string $context, string $name): void {
        if (function_exists('icl_unregister_string')) {
            icl_unregister_string($context, $name);
        }
    }

    /**
     * Register strings of groups created before WPML String Translation was active.
     */
    public function backfillExistingGroups(): void {
        // Without String Translation the register action has no listener;
        // wait until it is active so the backfill is not marked done too early.
        if (! defined('WPML_ST_VERSION') || $this->groups_provider === null) {
            return;
        }

        if (get_option(self::BACKFILL_OPTION) === self::BACKFILL_VERSION) {
            return;
        }

        foreach (($this->groups_provider)() as $group) {
            StringTranslator::syncGroup($group);
        }

        update_option(self::BACKFILL_OPTION, self::BACKFILL_VERSION, false);
    }
}
