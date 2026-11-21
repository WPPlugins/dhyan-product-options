<?php
/**
 * Sanitizes global appearance settings.
 *
 * @package SmartAddOns\Core\Appearance
 */

declare(strict_types=1);

namespace SmartAddOns\Core\Appearance;

defined('ABSPATH') || exit;

class AppearanceSanitizer {

    private const ALLOWED_SCALES = ['compact', 'default', 'comfortable'];
    private const ALLOWED_GROUP_STYLES = ['card', 'flat'];

    /**
     * @param array<string, mixed> $settings
     * @return array<string, mixed>
     */
    public function sanitize(array $settings): array {
        $defaults = AppearanceSettings::defaults();
        $colors   = is_array($settings['colors'] ?? null) ? $settings['colors'] : [];
        $typography = is_array($settings['typography'] ?? null) ? $settings['typography'] : [];
        $layout   = is_array($settings['layout'] ?? null) ? $settings['layout'] : [];

        $scale = sanitize_key((string) ($typography['scale'] ?? 'default'));

        if (! in_array($scale, self::ALLOWED_SCALES, true)) {
            $scale = 'default';
        }

        $density = sanitize_key((string) ($layout['density'] ?? 'default'));

        if (! in_array($density, self::ALLOWED_SCALES, true)) {
            $density = 'default';
        }

        $group_style = sanitize_key((string) ($layout['group_style'] ?? 'card'));

        if (! in_array($group_style, self::ALLOWED_GROUP_STYLES, true)) {
            $group_style = 'card';
        }

        $label_weight = (string) ($typography['label_weight'] ?? '600');
        $allowed_weights = ['500', '600', '700'];

        if (! in_array($label_weight, $allowed_weights, true)) {
            $label_weight = '600';
        }

        $font_family = self::sanitizeFontFamily((string) ($typography['font_family'] ?? ''));
        $panel_max_width = $this->sanitizeMaxWidth((string) ($layout['panel_max_width'] ?? ''));

        return [
            'colors' => [
                'accent'           => $this->sanitizeHex((string) ($colors['accent'] ?? ''), (string) $defaults['colors']['accent']),
                'accent_dark'      => $this->sanitizeHex((string) ($colors['accent_dark'] ?? ''), (string) $defaults['colors']['accent_dark']),
                'accent_soft'      => $this->sanitizeHex((string) ($colors['accent_soft'] ?? ''), (string) $defaults['colors']['accent_soft']),
                'text'             => $this->sanitizeHex((string) ($colors['text'] ?? ''), (string) $defaults['colors']['text']),
                'text_muted'       => $this->sanitizeHex((string) ($colors['text_muted'] ?? ''), (string) $defaults['colors']['text_muted']),
                'border'           => $this->sanitizeHex((string) ($colors['border'] ?? ''), (string) $defaults['colors']['border']),
                'surface'          => $this->sanitizeHex((string) ($colors['surface'] ?? ''), (string) $defaults['colors']['surface']),
                'surface_elevated' => $this->sanitizeHex((string) ($colors['surface_elevated'] ?? ''), (string) $defaults['colors']['surface_elevated']),
            ],
            'typography' => [
                'font_family'  => $font_family,
                'scale'        => $scale,
                'label_weight' => $label_weight,
            ],
            'layout' => [
                'density'         => $density,
                'panel_max_width' => $panel_max_width,
                'group_style'     => $group_style,
            ],
        ];
    }

    /** Longest font-family value kept. */
    public const FONT_FAMILY_MAX_LENGTH = 200;

    /**
     * A CSS font-family list, or '' (use the theme's font).
     *
     * The value is printed inside the storefront stylesheet, so only
     * characters that cannot end a declaration or start a new rule are
     * allowed: letters, digits, spaces, commas, dots, hyphens, underscores
     * and single quotes (balanced). Double quotes become single quotes.
     * Anything else (`;`, `{`, `}`, `(`, `:`, `/`, `\`, `<`, `@` …) rejects
     * the whole value.
     */
    public static function sanitizeFontFamily(string $value): string {
        $value = trim(str_replace('"', "'", $value));

        if ($value === '' || strlen($value) > self::FONT_FAMILY_MAX_LENGTH) {
            return '';
        }

        if (preg_match("/^[\\p{L}\\p{N} ,'._-]+$/u", $value) !== 1) {
            return '';
        }

        if (substr_count($value, "'") % 2 !== 0) {
            return '';
        }

        return $value;
    }

    private function sanitizeHex(string $value, string $fallback): string {
        $value = trim($value);

        if ($value === '') {
            return strtolower($fallback);
        }

        if (preg_match('/^#([a-fA-F0-9]{3}|[a-fA-F0-9]{6})$/', $value) === 1) {
            return strtolower($value);
        }

        return strtolower($fallback);
    }

    private function sanitizeMaxWidth(string $value): string {
        $value = trim($value);

        if ($value === '') {
            return '';
        }

        if (preg_match('/^\d+(\.\d+)?(rem|em|px|%)$/', $value) === 1) {
            return $value;
        }

        return '';
    }
}
