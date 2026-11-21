<?php
/**
 * WooCommerce Subscriptions compatibility hooks.
 *
 * @package SmartAddOns\Core\Integrations
 */

declare(strict_types=1);

namespace SmartAddOns\Core\Integrations;

defined('ABSPATH') || exit;

class SubscriptionsIntegration {

    public function register(): void {
        add_filter('saue_addon_groups_for_product', [$this, 'filterRenewalGroups'], 10, 2);
    }

    /**
     * @param array<int, array<string, mixed>> $groups
     * @return array<int, array<string, mixed>>
     */
    public function filterRenewalGroups(array $groups, int $product_id): array {
        /**
         * Allow extensions to alter add-on groups on subscription renewals.
         *
         * @param array<int, array<string, mixed>> $groups
         * @param int $product_id
         */
        return apply_filters('saue_subscriptions_addon_groups', $groups, $product_id);
    }
}
