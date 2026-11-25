/**
 * Information about Dhyan Product Options Pro in the free plugin (onboarding
 * plan W5/W6, approved 2026-11-25): one Help section and two one-line hints,
 * shown only while Pro is not active. `SAUE_ADMIN.showProInfo` comes from
 * AdminController::scriptData() (false when Pro 2.x is loaded; filter
 * `saue_show_pro_info`). No prices, badges or tracking parameters.
 */
const config = () => ( typeof window !== 'undefined' && window.SAUE_ADMIN ) || {};

// wp_localize_script() turns top-level booleans into strings: true is "1",
// false is "".
export const showProInfo = () => [ true, 1, '1' ].includes( config().showProInfo );

export const proInfoUrl = () => config().proInfoUrl || 'https://dhyansoftware.com/smart-addons/';

export const demoUrl = () => config().demoUrl || 'https://demo-smart-addons.dhyansoftware.com/';

export const forumUrl = () => config().forumUrl || 'https://wordpress.org/support/plugin/dhyan-product-options/';
