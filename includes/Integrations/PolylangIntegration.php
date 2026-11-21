<?php
/**
 * Polylang string translation hooks.
 *
 * Polylang does not store registered strings: pll_register_string() must run
 * on the request that renders or saves Languages → Translations. Strings are
 * therefore registered there from the current groups, so deleted fields and
 * options simply stop being listed (Polylang's "Clean strings translation
 * database" option then removes their translations). Translations are keyed
 * by the original text and looked up with pll__().
 *
 * @package SmartAddOns\Core\Integrations
 */

declare(strict_types=1);

namespace SmartAddOns\Core\Integrations;

use SmartAddOns\Core\Utilities\StringTranslator;

defined('ABSPATH') || exit;

class PolylangIntegration {

    public const STRING_GROUP = 'Dhyan Product Options';
    public const STRINGS_PAGE = 'mlang_strings';

    /**
     * @param (callable(): array<int, array<string, mixed>>)|null $groups_provider Untranslated groups.
     */
    public function __construct(private $groups_provider = null) {}

    public function register(): void {
        add_filter('saue_translate_string', [$this, 'translate'], 10, 3);
        add_action('admin_init', [$this, 'registerStringsOnTranslationsPage']);
    }

    public function translate(string $value, string $context, string $name): string {
        unset($context, $name);

        if (! function_exists('pll__')) {
            return $value;
        }

        $translated = pll__($value);

        return is_string($translated) && $translated !== '' ? $translated : $value;
    }

    public function registerStringsOnTranslationsPage(): void {
        $page = isset($_GET['page']) ? sanitize_key(wp_unslash((string) $_GET['page'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

        if ($page !== self::STRINGS_PAGE) {
            return;
        }

        $this->registerStrings();
    }

    public function registerStrings(): void {
        if (! function_exists('pll_register_string') || $this->groups_provider === null) {
            return;
        }

        foreach (($this->groups_provider)() as $group) {
            if (! StringTranslator::isRegistrable($group)) {
                continue;
            }

            foreach (StringTranslator::collectStrings($group) as $string) {
                pll_register_string(
                    $string['context'] . ': ' . $string['name'],
                    $string['value'],
                    self::STRING_GROUP,
                    str_starts_with($string['name'], 'description_')
                );
            }
        }
    }
}
