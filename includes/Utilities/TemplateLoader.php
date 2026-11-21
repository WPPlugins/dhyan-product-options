<?php
/**
 * Locate and render plugin PHP templates.
 *
 * @package SmartAddOns\Core\Utilities
 */

declare(strict_types=1);

namespace SmartAddOns\Core\Utilities;

defined('ABSPATH') || exit;

class TemplateLoader {

    public static function locate(string $template): string {
        $path = SAUE_CORE_DIR . 'templates/' . ltrim($template, '/');

        /**
         * Filter the filesystem path for a Dhyan Product Options PHP template.
         *
         * @param string $path     Default absolute path inside the plugin templates directory.
         * @param string $template Template filename relative to the templates directory.
         */
        return (string) apply_filters('saue_locate_template', $path, $template);
    }

    /**
     * Renders a template. The template reads its data from $saue_args (for
     * example $saue_args['uploads']); no variables are extracted into its scope.
     *
     * @param array<string, mixed> $args
     */
    public static function render(string $template, array $args = []): void {
        $path = self::locate($template);

        if (! is_readable($path)) {
            return;
        }

        self::includeTemplate($path, $args);
    }

    /**
     * Includes the file in a scope that holds only $saue_template and $saue_args.
     *
     * @param array<string, mixed> $saue_args
     */
    private static function includeTemplate(string $saue_template, array $saue_args): void {
        include $saue_template;
    }
}
