<?php
/**
 * Admin controller: the Dhyan Product Options menu, its pages and the admin script.
 *
 * The core registers its own pages (add-on groups, appearance, help).
 * Extensions add pages through the `saue_admin_pages` filter and script data
 * through `saue_admin_script_data` (D-14A S3a: the Pro module adds
 * Analytics, A/B Tests and License, plus licence data and the `can*` flags).
 * The admin script's dependencies go through `saue_admin_script_dependencies`
 * (S3b: the Pro admin bundle, which registers the Pro screens on the app's
 * JS hooks, loads first).
 *
 * @package SmartAddOns\Core\Admin
 */

declare(strict_types=1);

namespace SmartAddOns\Core\Admin;

use SmartAddOns\Core\Core\LegacyRuntime;
use SmartAddOns\Core\Importers\ProductAddons\ProductAddonsSource;

defined('ABSPATH') || exit;

class AdminController {

    /** Top-level menu slug; also the "Add-on groups" page. */
    public const MENU_SLUG = 'saue-dashboard';

    /*
     * Links shown on the Plugins screen and in the admin (onboarding plan
     * §5 S1/S5, approved 2026-11-25). Plain URLs: no tracking parameters.
     */
    public const DOCS_URL     = 'https://dhyansoftware.com/docs/smart-addons/';
    public const FORUM_URL    = 'https://wordpress.org/support/plugin/dhyan-product-options/';
    public const DEMO_URL     = 'https://demo-smart-addons.dhyansoftware.com/';
    public const PRO_INFO_URL = 'https://dhyansoftware.com/smart-addons/';

    /** @var callable(): ?string Pro's version (LegacyRuntime::saueVersion()), null when Pro is not loaded. */
    private $pro_version;

    /** Main file of this plugin relative to the plugins folder. */
    private string $basename;

    /**
     * @param callable|null $pro_version Returns Pro's version or null (tests replace it).
     * @param string|null   $basename    Plugin basename (defaults to SAUE_CORE_BASE).
     */
    public function __construct(?callable $pro_version = null, ?string $basename = null) {
        $this->pro_version = $pro_version ?? [LegacyRuntime::class, 'saueVersion'];
        $this->basename    = $basename ?? (defined('SAUE_CORE_BASE') ? (string) constant('SAUE_CORE_BASE') : '');
    }

    /**
     * Show information about Dhyan Product Options Pro (the Help section, the
     * two hints and "What Pro adds"): only while Pro 2.x is not loaded.
     */
    public function showProInfo(): bool {
        $version = ($this->pro_version)();
        $show    = $version === null || LegacyRuntime::isLegacyVersion($version);

        /**
         * Whether the free plugin shows what Pro adds.
         *
         * @param bool $show False while Dhyan Product Options Pro is active.
         */
        return (bool) apply_filters('saue_show_pro_info', $show);
    }

    /**
     * Plugins screen, before "Deactivate": a link to the add-on groups
     * (filter `plugin_action_links_{basename}`, so only our row).
     *
     * @param array<string|int, string> $links
     * @return array<string|int, string>
     */
    public function pluginActionLinks(array $links): array {
        $groups = sprintf(
            '<a href="%s">%s</a>',
            esc_url(admin_url('admin.php?page=' . self::MENU_SLUG)),
            esc_html__('Add-on groups', 'dhyan-product-options')
        );

        return ['saue_groups' => $groups] + $links;
    }

    /**
     * Plugins screen, after "View details": documentation, the support forum
     * and, without Pro, what Pro adds. Our row only; each opens in a new tab.
     *
     * @param array<int|string, string> $meta
     * @return array<int|string, string>
     */
    public function pluginRowMeta(array $meta, string $file): array {
        if ($this->basename === '' || $file !== $this->basename) {
            return $meta;
        }

        $links = [
            'saue_docs'  => [self::DOCS_URL, __('Documentation', 'dhyan-product-options')],
            'saue_forum' => [self::FORUM_URL, __('Support forum', 'dhyan-product-options')],
        ];

        if ($this->showProInfo()) {
            $links['saue_pro'] = [self::PRO_INFO_URL, __('What Pro adds', 'dhyan-product-options')];
        }

        foreach ($links as $key => [$url, $label]) {
            $meta[ $key ] = sprintf(
                '<a href="%s" target="_blank" rel="noopener noreferrer">%s</a>',
                esc_url($url),
                esc_html($label)
            );
        }

        return $meta;
    }

    /**
     * Admin pages in menu order.
     *
     * Each page: slug, title, menu_title, view (data-view for the React app),
     * root (element id), icon (dashicon for the in-page tab bar), order.
     *
     * @return list<array{slug: string, title: string, menu_title: string, view: string, root: string, icon: string, order: int}>
     */
    public function pages(): array {
        $pages = [
            [
                'slug'       => self::MENU_SLUG,
                'title'      => __('Add-On Groups', 'dhyan-product-options'),
                'menu_title' => __('Add-On Groups', 'dhyan-product-options'),
                'nav_label'  => __('Add-on groups', 'dhyan-product-options'),
                'view'       => 'dashboard',
                'root'       => 'saue-admin-root',
                'icon'       => 'screenoptions',
                'order'      => 0,
            ],
            [
                'slug'       => 'saue-appearance',
                'title'      => __('Appearance', 'dhyan-product-options'),
                'menu_title' => __('Appearance', 'dhyan-product-options'),
                'nav_label'  => __('Appearance', 'dhyan-product-options'),
                'view'       => 'appearance',
                'root'       => 'saue-admin-root',
                'icon'       => 'art',
                'order'      => 40,
            ],
            [
                'slug'       => 'saue-help',
                'title'      => __('Help & Support', 'dhyan-product-options'),
                'menu_title' => __('Help', 'dhyan-product-options'),
                'nav_label'  => __('Help', 'dhyan-product-options'),
                'view'       => 'help',
                'root'       => 'saue-help-root',
                'icon'       => 'editor-help',
                'order'      => 60,
            ],
        ];

        /**
         * Pages shown in the Dhyan Product Options menu and the in-page tab bar.
         *
         * @param list<array<string, mixed>> $pages
         */
        $pages = (array) apply_filters('saue_admin_pages', $pages);

        $pages = array_values(array_filter(
            $pages,
            static fn ($page): bool => is_array($page) && ! empty($page['slug']) && ! empty($page['view'])
        ));

        usort($pages, static fn (array $a, array $b): int => ((int) ($a['order'] ?? 100)) <=> ((int) ($b['order'] ?? 100)));

        return $pages;
    }

    public function registerMenus(): void {
        add_menu_page(
            __('Dhyan Product Options', 'dhyan-product-options'),
            __('Dhyan Product Options', 'dhyan-product-options'),
            'manage_woocommerce',
            self::MENU_SLUG,
            [$this, 'renderDashboard'],
            'dashicons-cart',
            56
        );

        foreach ($this->pages() as $page) {
            // The submenu entry that shares the top-level slug gets no
            // callback: both would hook `toplevel_page_saue-dashboard`, so the
            // page would print two roots and the admin app (which mounts every
            // root) would render the screen twice. renderDashboard() covers it.
            $callback = (string) $page['slug'] === self::MENU_SLUG
                ? ''
                : function () use ($page): void {
                    $this->renderPage($page);
                };

            add_submenu_page(
                self::MENU_SLUG,
                (string) ($page['title'] ?? ''),
                (string) ($page['menu_title'] ?? $page['title'] ?? ''),
                'manage_woocommerce',
                (string) $page['slug'],
                $callback
            );
        }
    }

    public function renderDashboard(): void {
        $this->renderPage(['view' => 'dashboard', 'root' => 'saue-admin-root']);
    }

    /**
     * @param array<string, mixed> $page
     */
    private function renderPage(array $page): void {
        printf(
            '<div class="wrap saue-admin"><div id="%s" data-view="%s"></div></div>',
            esc_attr((string) ($page['root'] ?? 'saue-admin-root')),
            esc_attr((string) $page['view'])
        );
    }

    /**
     * The plugin's own pages, in menu order, for the in-page tab bar.
     *
     * @return list<array{view: string, label: string, url: string, icon: string}>
     */
    private function navItems(): array {
        return array_map(
            static fn (array $page): array => [
                'view'  => (string) $page['view'],
                'label' => (string) ($page['nav_label'] ?? $page['menu_title'] ?? ''),
                'url'   => admin_url('admin.php?page=' . $page['slug']),
                'icon'  => (string) ($page['icon'] ?? ''),
            ],
            $this->pages()
        );
    }

    public function adminBodyClass(string $classes): string {
        $screen = function_exists('get_current_screen') ? get_current_screen() : null;

        if ($screen && str_contains((string) $screen->id, 'saue')) {
            $classes .= ' saue-admin-page';
        }

        return $classes;
    }

    public function enqueueAssets(string $hook): void {
        if (! str_contains($hook, 'saue')) {
            return;
        }

        $asset_file = SAUE_CORE_DIR . 'assets/admin-app.asset.php';
        $deps       = ['wp-element', 'wp-components', 'wp-api-fetch', 'wp-hooks', 'wp-i18n'];
        $version    = SAUE_CORE_VERSION;

        if (file_exists($asset_file)) {
            /** @var array{dependencies?: list<string>, version?: string} $asset */
            $asset   = include $asset_file;
            $deps    = $asset['dependencies'] ?? $deps;
            $version = $asset['version'] ?? $version;
        }

        $deps = $this->scriptDependencies($deps);

        // Blocking footer load — required so wp-api-fetch / wp-components after-inline
        // scripts (nonce middleware, locale data) run after the wp.* packages exist.
        wp_enqueue_script(
            'saue-admin',
            SAUE_CORE_URL . 'assets/admin-app.js',
            $deps,
            $version,
            true
        );

        // JS strings use the plugin's text domain; WordPress loads the
        // language pack's JSON file for this handle (WordPress.org packs live
        // in wp-content/languages/plugins, so no path is passed).
        wp_set_script_translations('saue-admin', 'dhyan-product-options');

        wp_enqueue_style(
            'saue-admin',
            SAUE_CORE_URL . 'assets/admin.css',
            ['wp-components'],
            $version
        );

        // assets/admin-rtl.css is built alongside admin.css; without this,
        // right-to-left locales silently get the left-to-right stylesheet.
        wp_style_add_data('saue-admin', 'rtl', 'replace');

        // Inter ships with the plugin (assets/fonts, SIL OFL 1.1): WordPress.org
        // plugins load no fonts from external services (D-14A S5.3).
        wp_enqueue_style(
            'saue-admin-font',
            SAUE_CORE_URL . 'assets/fonts/inter.css',
            [],
            SAUE_CORE_VERSION
        );

        if (str_contains($hook, 'saue-appearance')) {
            wp_enqueue_style(
                'saue-frontend',
                SAUE_CORE_URL . 'assets/style-frontend.css',
                [],
                \SmartAddOns\Core\Frontend\AssetLoader::styleVersion($version, SAUE_CORE_DIR . 'assets/style-frontend.css')
            );

            wp_style_add_data('saue-frontend', 'rtl', 'replace');
        }

        wp_enqueue_media();

        wp_localize_script('saue-admin', 'SAUE_ADMIN', $this->scriptData());

        /**
         * Fires after the Dhyan Product Options admin script and stylesheet are
         * enqueued, on Dhyan Product Options admin pages only. Extensions enqueue
         * their own admin styles here, depending on `saue-admin` so they
         * load after it (Pro: assets/pro-admin.css, D-14A S3c).
         *
         * @param string $hook Admin page hook suffix.
         */
        do_action('saue_admin_assets_enqueued', $hook);
    }

    /**
     * Script handles the admin app loads after. Extensions add the bundle
     * that registers their screens on the app's JS hooks (D-14A S3b: the Pro
     * admin bundle), so it runs before the app mounts whatever the page's
     * script loading or optimisation does.
     *
     * @param list<string> $deps Dependencies from admin-app.asset.php.
     * @return list<string>
     */
    public function scriptDependencies(array $deps): array {
        /**
         * Script handles the Dhyan Product Options admin app depends on.
         *
         * @param list<string> $deps
         */
        $deps = (array) apply_filters('saue_admin_script_dependencies', $deps);

        return array_values(array_unique(array_filter($deps, 'is_string')));
    }

    /**
     * Data for the admin script (window.SAUE_ADMIN). Extensions add their own
     * keys through `saue_admin_script_data`.
     *
     * @return array<string, mixed>
     */
    public function scriptData(): array {
        $data = [
            // Must be wp_rest — cookie auth for /wp-json/ validates this action.
            // Admin UI REST calls use wp.apiFetch middleware; this is for integrators.
            'nonce'        => wp_create_nonce('wp_rest'),
            'apiUrl'       => rest_url('saue/v1/'),
            'restUrl'      => esc_url_raw(rest_url()),
            'brandName'    => __('Dhyan Product Options', 'dhyan-product-options'),
            'brandVendor'  => __('by Dhyan Software', 'dhyan-product-options'),
            'docsUrl'      => self::DOCS_URL,
            'supportEmail' => 'support@dhyansoftware.com',
            // Onboarding W5: Help page cards and, without Pro, the Free/Pro
            // section and the two hints (false while Pro 2.x is active).
            'demoUrl'      => self::DEMO_URL,
            'forumUrl'     => self::FORUM_URL,
            'proInfoUrl'   => self::PRO_INFO_URL,
            'showProInfo'  => $this->showProInfo(),
            // No customer-portal URL: only Pro has licences, so Pro adds
            // appPortalUrl through this filter (D-14A S5).
            // "From WooCommerce Product Add-Ons" tab in Import (importer plan
            // §4.1): only while that extension is active; its scan checks the
            // extension's REST API v2.
            'productAddonsImport' => ProductAddonsSource::extensionActive(),
            'pluginUrl'    => SAUE_CORE_URL,
            'menu'         => $this->navItems(),
        ];

        /**
         * Data passed to the admin script as window.SAUE_ADMIN.
         *
         * @param array<string, mixed> $data
         */
        return (array) apply_filters('saue_admin_script_data', $data);
    }
}
