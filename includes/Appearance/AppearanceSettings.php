<?php
/**
 * Global storefront appearance settings.
 *
 * @package SmartAddOns\Core\Appearance
 */

declare(strict_types=1);

namespace SmartAddOns\Core\Appearance;

defined('ABSPATH') || exit;

class AppearanceSettings {

    public const OPTION_KEY = 'saue_appearance';

    /**
     * @return array<string, mixed>
     */
    public static function defaults(): array {
        return [
            'colors' => [
                'accent'           => '#00a3a3',
                'accent_dark'      => '#008585',
                'accent_soft'      => '#effafb',
                // Verified contrast-safe text colour for the shipped accent, used for
                // small text (e.g. option prices) instead of --saue-accent itself.
                // 4.57:1 on accent_soft, 4.86:1 on white (see Task 4 plan). Not an
                // editable setting: AppearanceCssGenerator derives a replacement
                // whenever the merchant customises accent or accent_soft.
                'accent_text'      => '#0a7f78',
                'text'             => '#0f172a',
                'text_muted'       => '#64748b',
                'border'           => '#e2e8f0',
                'surface'          => '#fafbfc',
                'surface_elevated' => '#ffffff',
            ],
            'typography' => [
                'font_family'  => '',
                'scale'        => 'default',
                'label_weight' => '600',
            ],
            'layout' => [
                'density'         => 'default',
                'panel_max_width' => '',
                'group_style'     => 'card',
            ],
        ];
    }

    /**
     * Typography scale presets (font sizes in rem).
     *
     * @return array<string, array<string, string>>
     */
    public static function typographyPresets(): array {
        return [
            'compact' => [
                'font_size_eyebrow'  => '0.6875rem',
                'font_size_title'    => '1rem',
                'font_size_heading'  => '0.875rem',
                'font_size_label'    => '0.75rem',
                'font_size_body'     => '0.8125rem',
                'font_size_caption'  => '0.6875rem',
                'font_size_price'    => '0.75rem',
            ],
            'default' => [
                'font_size_eyebrow'  => '0.75rem',
                'font_size_title'    => '1.125rem',
                'font_size_heading'  => '0.9375rem',
                'font_size_label'    => '0.8125rem',
                'font_size_body'     => '0.875rem',
                'font_size_caption'  => '0.75rem',
                'font_size_price'    => '0.8125rem',
            ],
            'comfortable' => [
                'font_size_eyebrow'  => '0.8125rem',
                'font_size_title'    => '1.25rem',
                'font_size_heading'  => '1.0625rem',
                'font_size_label'    => '0.875rem',
                'font_size_body'     => '1rem',
                'font_size_caption'  => '0.8125rem',
                'font_size_price'    => '0.875rem',
            ],
        ];
    }

    /**
     * Layout density presets (spacing in rem).
     *
     * @return array<string, array<string, string>>
     */
    public static function layoutPresets(): array {
        return [
            'compact' => [
                'space_field'         => '0.5rem',
                'space_group'         => '0.75rem',
                'space_panel'         => '0.75rem',
                'textarea_min_height' => '4.5rem',
                'control_height'      => '2.25rem',
            ],
            'default' => [
                'space_field'         => '0.625rem',
                'space_group'         => '1rem',
                'space_panel'         => '0.875rem',
                'textarea_min_height' => '5.5rem',
                'control_height'      => '2.5rem',
            ],
            'comfortable' => [
                'space_field'         => '0.75rem',
                'space_group'         => '1.25rem',
                'space_panel'         => '1rem',
                'textarea_min_height' => '6.5rem',
                'control_height'      => '2.75rem',
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function get(): array {
        $saved = get_option(self::OPTION_KEY, []);

        if (! is_array($saved)) {
            $saved = [];
        }

        return self::mergeRecursive(self::defaults(), $saved);
    }

    /**
     * @param array<string, mixed> $settings
     */
    public static function save(array $settings): bool {
        $sanitizer = new AppearanceSanitizer();

        return update_option(self::OPTION_KEY, $sanitizer->sanitize($settings), false);
    }

    /**
     * @param array<string, mixed> $base
     * @param array<string, mixed> $override
     * @return array<string, mixed>
     */
    private static function mergeRecursive(array $base, array $override): array {
        foreach ($override as $key => $value) {
            if (is_array($value) && isset($base[$key]) && is_array($base[$key])) {
                $base[$key] = self::mergeRecursive($base[$key], $value);
                continue;
            }

            $base[$key] = $value;
        }

        return $base;
    }
}
