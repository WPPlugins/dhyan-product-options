<?php
/**
 * Third-party integration hooks.
 *
 * @package SmartAddOns\Core\Integrations
 */

declare(strict_types=1);

namespace SmartAddOns\Core\Integrations;

defined('ABSPATH') || exit;

class IntegrationsBootstrap {

    /**
     * @param (callable(): array<int, array<string, mixed>>)|null $groups_provider Untranslated add-on groups,
     *     used to register strings created before a multilingual plugin was active.
     */
    public function __construct(private $groups_provider = null) {}

    public function register(): void {
        if (class_exists('WC_Subscriptions')) {
            (new SubscriptionsIntegration())->register();
        }

        if (class_exists('WC_Bookings')) {
            (new BookingsIntegration())->register();
        }

        // One multilingual integration only, so a string is never translated twice.
        if (defined('ICL_SITEPRESS_VERSION')) {
            (new WpmlIntegration($this->groups_provider))->register();
        } elseif (defined('POLYLANG_VERSION')) {
            (new PolylangIntegration($this->groups_provider))->register();
        }

        /**
         * Fires when integration modules are loaded.
         */
        do_action('saue_integrations_loaded');
    }
}
