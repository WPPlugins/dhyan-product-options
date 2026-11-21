<?php
/**
 * One dismissible notice on Dhyan Product Options admin pages listing the groups
 * that are hidden or shown differently because a feature they use is not
 * available on this site (D-14A §6 row 9, owner decision B).
 *
 * The list comes from the same checks the storefront uses (what is
 * registered), so it is empty while Dhyan Product Options Pro runs. Dismissing it is
 * stored per user as a hash of the list: the notice comes back when the list
 * changes. Nothing is deleted.
 *
 * @package SmartAddOns\Core\Admin
 */

declare(strict_types=1);

namespace SmartAddOns\Core\Admin;

use SmartAddOns\Core\Addons\AddonRepository;
use SmartAddOns\Core\Extensions\Fallback\AbControlFallback;
use SmartAddOns\Core\Extensions\Fallback\UnsupportedGroups;
use SmartAddOns\Core\Extensions\GroupResolverRegistry;
use SmartAddOns\Core\Extensions\GroupSettings\GroupSettingRegistry;

defined('ABSPATH') || exit;

final class FallbackNotice {

    public const ACTION = 'saue_dismiss_fallback_notice';

    public const USER_META = 'saue_fallback_notice_dismissed';

    public function __construct(
        private AddonRepository $repository,
        private UnsupportedGroups $unsupported,
        private GroupSettingRegistry $group_settings,
        private GroupResolverRegistry $resolvers
    ) {}

    /**
     * Affected active groups: id, name and what happens to them.
     *
     * @return list<array{id: int, name: string, effect: string}>
     */
    public function affected(): array {
        $groups = array_values(array_filter(
            $this->repository->getAllGroupsForAdmin(),
            static fn (array $group): bool => ($group['status'] ?? '') === 'active'
        ));

        return self::describe($groups, $this->unsupported, $this->group_settings, $this->abFallback());
    }

    /**
     * @param array<int, array<string, mixed>> $groups Active groups.
     * @return list<array{id: int, name: string, effect: string}>
     */
    public static function describe(
        array $groups,
        UnsupportedGroups $unsupported,
        GroupSettingRegistry $group_settings,
        ?AbControlFallback $ab_fallback
    ): array {
        $ab_hidden = $ab_fallback !== null ? $ab_fallback->hiddenGroups($groups) : [];
        $names     = [];

        foreach ($groups as $group) {
            $names[ (int) ($group['id'] ?? 0) ] = (string) ($group['name'] ?? '');
        }

        $items = [];

        foreach ($groups as $group) {
            $id      = (int) ($group['id'] ?? 0);
            $effects = [];

            foreach ($unsupported->reasons($group) as $reason) {
                $effects[] = self::reasonText($reason);
            }

            if ($effects !== []) {
                $effect = sprintf(
                    /* translators: %s: list of reasons, e.g. "formula price" */
                    __('hidden from shoppers (uses %s)', 'dhyan-product-options'),
                    implode(', ', array_unique($effects))
                );
            } elseif (isset($ab_hidden[ $id ])) {
                $shown  = $names[ $ab_hidden[ $id ]['shown'] ] ?? '#' . $ab_hidden[ $id ]['shown'];
                $effect = $ab_hidden[ $id ]['reason'] === 'winner'
                    ? sprintf(
                        /* translators: %s: name of the winning group */
                        __('hidden: its A/B test shows only the winner, "%s"', 'dhyan-product-options'),
                        $shown
                    )
                    : sprintf(
                        /* translators: %s: name of the control group */
                        __('hidden: its A/B test shows only the control group, "%s"', 'dhyan-product-options'),
                        $shown
                    );
            } elseif ($group_settings->unregisteredLayout(is_array($group['settings'] ?? null) ? $group['settings'] : []) !== null) {
                $effect = __('shown with the stacked layout instead of the accordion', 'dhyan-product-options');
            } else {
                continue;
            }

            $items[] = ['id' => $id, 'name' => (string) ($group['name'] ?? ''), 'effect' => $effect];
        }

        return $items;
    }

    /** @param list<array{id: int, name: string, effect: string}> $items */
    public static function hash(array $items): string {
        return md5((string) wp_json_encode($items));
    }

    /** `admin_notices` callback. */
    public function render(): void {
        if (! self::onSmartAddOnsScreen() || ! current_user_can('manage_woocommerce')) {
            return;
        }

        $items = $this->affected();

        if ($items === []) {
            return;
        }

        $hash = self::hash($items);

        if ((string) get_user_meta(get_current_user_id(), self::USER_META, true) === $hash) {
            return;
        }

        $dismiss_args = [
            'action'   => self::ACTION,
            'hash'     => $hash,
            '_wpnonce' => wp_create_nonce(self::ACTION),
        ];
        $dismiss       = add_query_arg($dismiss_args, admin_url('admin-post.php'));
        $dismiss_quiet = add_query_arg($dismiss_args + ['saue_quiet' => '1'], admin_url('admin-post.php'));

        // WordPress adds its standard × button to .is-dismissible notices;
        // this script saves that choice through the same admin-post action
        // as the link (which still works without JavaScript).
        wp_add_inline_script('saue-admin', self::dismissScript(), 'after');

        echo '<div class="notice notice-warning is-dismissible saue-fallback-notice" data-saue-dismiss="'
            . esc_url($dismiss_quiet)
            . '"><p><strong>'
            . esc_html__('Some add-on groups use features that are not available right now.', 'dhyan-product-options')
            . '</strong> '
            . esc_html__('Dhyan Product Options Pro is not running on this site, so these groups are hidden from shoppers or shown differently. Nothing has been deleted: activate Dhyan Product Options Pro to restore them.', 'dhyan-product-options')
            . '</p><ul style="list-style:disc;margin-left:2em">';

        foreach ($items as $item) {
            echo '<li>' . esc_html($item['name'] !== '' ? $item['name'] : '#' . $item['id']) . ' — ' . esc_html($item['effect']) . '</li>';
        }

        echo '</ul><p><a href="' . esc_url($dismiss) . '">' . esc_html__('Dismiss this notice', 'dhyan-product-options') . '</a></p></div>';
    }

    /** `admin_post_saue_dismiss_fallback_notice` callback. */
    public function dismiss(): void {
        if (! current_user_can('manage_woocommerce')) {
            wp_die(esc_html__('You are not allowed to do this.', 'dhyan-product-options'), '', ['response' => 403]);
        }

        check_admin_referer(self::ACTION);

        $hash = isset($_GET['hash']) ? sanitize_key(wp_unslash((string) $_GET['hash'])) : '';

        if ($hash !== '') {
            update_user_meta(get_current_user_id(), self::USER_META, $hash);
        }

        // The × button saves in the background and needs no page.
        if (isset($_GET['saue_quiet'])) {
            status_header(204);
            exit;
        }

        wp_safe_redirect(wp_get_referer() ?: admin_url('admin.php?page=' . AdminController::MENU_SLUG));
        exit;
    }

    /**
     * Saves a click on the notice's × button. WordPress inserts the button
     * (common.js) after the page loads, so the click is caught on document.
     */
    public static function dismissScript(): string {
        return <<<'JS'
document.addEventListener('click', function (event) {
	var button = event.target.closest ? event.target.closest('.saue-fallback-notice .notice-dismiss') : null;
	var notice = button ? button.closest('.saue-fallback-notice') : null;
	var url = notice ? notice.getAttribute('data-saue-dismiss') : '';

	if (url && window.fetch) {
		window.fetch(url, { credentials: 'same-origin' });
	}
});
JS;
    }

    private static function reasonText(string $reason): string {
        if ($reason === 'price_type:formula') {
            return __('a formula price', 'dhyan-product-options');
        }

        if ($reason === 'setting:visibility') {
            return __('a role or date rule', 'dhyan-product-options');
        }

        [$kind, $key] = array_pad(explode(':', $reason, 2), 2, '');

        return $kind === 'price_type'
            ? sprintf(/* translators: %s: price type key */ __('the "%s" price type', 'dhyan-product-options'), $key)
            : sprintf(/* translators: %s: setting key */ __('the "%s" setting', 'dhyan-product-options'), $key);
    }

    private function abFallback(): ?AbControlFallback {
        $fallback = $this->resolvers->activeFallbacks()[ AbControlFallback::HANDLES ] ?? null;

        return $fallback instanceof AbControlFallback ? $fallback : null;
    }

    private static function onSmartAddOnsScreen(): bool {
        $screen = function_exists('get_current_screen') ? get_current_screen() : null;

        return $screen !== null && str_contains((string) $screen->id, 'saue');
    }
}
