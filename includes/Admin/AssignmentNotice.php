<?php
/**
 * One notice on Dhyan Product Options admin pages while groups saved before
 * the assignment rules need a look (P3 §7, Option A, owner 2026-11-25):
 *
 * - active groups shown on every product only because they were saved
 *   without a product or category (case L2), and
 * - active groups shown nowhere because they have no product or category
 *   (cases L3–L5).
 *
 * Nothing is changed on upgrade; the notice only counts. A fresh install
 * never sees it. Dismissing hides it for that user for 30 days; the badges
 * in the group list stay.
 *
 * @package SmartAddOns\Core\Admin
 */

declare(strict_types=1);

namespace SmartAddOns\Core\Admin;

use SmartAddOns\Core\Addons\AddonRepository;
use SmartAddOns\Core\Addons\AssignmentRules;

defined('ABSPATH') || exit;

final class AssignmentNotice {

    public const ACTION = 'saue_dismiss_assignment_notice';

    public const USER_META = 'saue_assignment_notice_dismissed';

    /** 30 days, in seconds. */
    public const SNOOZE = 30 * 86400;

    public function __construct(
        private AddonRepository $repository,
        private AssignmentRules $rules
    ) {}

    /**
     * @param array<int, array<string, mixed>> $groups Groups as getAllGroupsForAdmin() returns them.
     * @return array{store_wide: int, unassigned_active: int}
     */
    public static function counts(array $groups, AssignmentRules $rules): array {
        $counts = ['store_wide' => 0, 'unassigned_active' => 0];

        foreach ($groups as $group) {
            if (! is_array($group) || ($group['status'] ?? '') !== 'active') {
                continue;
            }

            $status = $rules->status($group)['assignment_status'];

            if ($status === AssignmentRules::STATUS_STORE_WIDE_UNCONFIRMED) {
                ++$counts['store_wide'];
            } elseif ($status === AssignmentRules::STATUS_NEEDS_ASSIGNMENT) {
                ++$counts['unassigned_active'];
            }
        }

        return $counts;
    }

    /**
     * The notice's HTML for these counts, or '' when there is nothing to say.
     *
     * @param array{store_wide: int, unassigned_active: int} $counts
     */
    public static function html(array $counts, string $review_url, string $dismiss_url, string $dismiss_quiet_url): string {
        if ($counts['store_wide'] <= 0 && $counts['unassigned_active'] <= 0) {
            return '';
        }

        $lines = [];

        if ($counts['store_wide'] > 0) {
            $lines[] = sprintf(
                /* translators: %d: number of option groups */
                _n(
                    '%d option group shows on every product because it was saved without a product or category. Nothing has changed for your shoppers. Open it and choose a product, a category, or confirm "All products".',
                    '%d option groups show on every product because they were saved without a product or category. Nothing has changed for your shoppers. Open each one and choose a product, a category, or confirm "All products".',
                    $counts['store_wide'],
                    'dhyan-product-options'
                ),
                $counts['store_wide']
            );
        }

        if ($counts['unassigned_active'] > 0) {
            $lines[] = sprintf(
                /* translators: %d: number of option groups */
                _n(
                    '%d active group is not shown anywhere because it has no product or category.',
                    '%d active groups are not shown anywhere because they have no product or category.',
                    $counts['unassigned_active'],
                    'dhyan-product-options'
                ),
                $counts['unassigned_active']
            );
        }

        $html = '<div class="notice notice-warning is-dismissible saue-assignment-notice" data-saue-dismiss="' . esc_url($dismiss_quiet_url) . '">';

        foreach ($lines as $index => $line) {
            $html .= '<p>' . ($index === 0 ? '<strong>' . esc_html__('Dhyan Product Options:', 'dhyan-product-options') . '</strong> ' : '') . esc_html($line) . '</p>';
        }

        $html .= '<p><a class="button" href="' . esc_url($review_url) . '">' . esc_html__('Review groups', 'dhyan-product-options') . '</a> '
            . '<a href="' . esc_url($dismiss_url) . '">' . esc_html__('Dismiss for 30 days', 'dhyan-product-options') . '</a></p></div>';

        return $html;
    }

    /** `admin_notices` callback. */
    public function render(): void {
        if (! self::onPluginScreen() || ! current_user_can('manage_woocommerce')) {
            return;
        }

        $dismissed = (int) get_user_meta(get_current_user_id(), self::USER_META, true);

        if ($dismissed > 0 && time() - $dismissed < self::SNOOZE) {
            return;
        }

        $counts = self::counts($this->repository->getAllGroupsForAdmin(), $this->rules);

        $dismiss_args = ['action' => self::ACTION, '_wpnonce' => wp_create_nonce(self::ACTION)];
        $html         = self::html(
            $counts,
            admin_url('admin.php?page=' . AdminController::MENU_SLUG),
            add_query_arg($dismiss_args, admin_url('admin-post.php')),
            add_query_arg($dismiss_args + ['saue_quiet' => '1'], admin_url('admin-post.php'))
        );

        if ($html === '') {
            return;
        }

        wp_add_inline_script('saue-admin', self::dismissScript(), 'after');

        echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- every part is escaped in html().
    }

    /** `admin_post_saue_dismiss_assignment_notice` callback. */
    public function dismiss(): void {
        if (! current_user_can('manage_woocommerce')) {
            wp_die(esc_html__('You are not allowed to do this.', 'dhyan-product-options'), '', ['response' => 403]);
        }

        check_admin_referer(self::ACTION);

        update_user_meta(get_current_user_id(), self::USER_META, time());

        if (isset($_GET['saue_quiet'])) {
            status_header(204);
            exit;
        }

        wp_safe_redirect(wp_get_referer() ?: admin_url('admin.php?page=' . AdminController::MENU_SLUG));
        exit;
    }

    /** Saves a click on the notice's × button (added by WordPress after load). */
    public static function dismissScript(): string {
        return <<<'JS'
document.addEventListener('click', function (event) {
	var button = event.target.closest ? event.target.closest('.saue-assignment-notice .notice-dismiss') : null;
	var notice = button ? button.closest('.saue-assignment-notice') : null;
	var url = notice ? notice.getAttribute('data-saue-dismiss') : '';

	if (url && window.fetch) {
		window.fetch(url, { credentials: 'same-origin' });
	}
});
JS;
    }

    public static function onPluginScreen(): bool {
        $screen = function_exists('get_current_screen') ? get_current_screen() : null;

        return $screen !== null && str_contains((string) $screen->id, 'saue');
    }
}
