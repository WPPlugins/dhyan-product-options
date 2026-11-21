<?php
/**
 * Maps appearance settings to CSS custom properties.
 *
 * @package SmartAddOns\Core\Appearance
 */

declare(strict_types=1);

namespace SmartAddOns\Core\Appearance;

defined('ABSPATH') || exit;

class AppearanceCssGenerator {

    /**
     * The storefront CSS block for the appearance settings.
     *
     * Every value is validated for CSS here, at output, with the same rules
     * as on save (AppearanceSanitizer): colours must be hex, sizes come from
     * the presets or a number with a unit, weights from a fixed list and the
     * font family from a strict character list. A stored value that fails
     * (an old or hand-edited option) falls back to its default. esc_attr() is
     * not used: it is an HTML-attribute escaper and does not make CSS safe.
     *
     * @param array<string, mixed>|null $settings
     */
    public static function render(?array $settings = null): string {
        $settings = (new AppearanceSanitizer())->sanitize($settings ?? AppearanceSettings::get());
        $colors   = is_array($settings['colors'] ?? null) ? $settings['colors'] : [];
        $typography = is_array($settings['typography'] ?? null) ? $settings['typography'] : [];
        $layout   = is_array($settings['layout'] ?? null) ? $settings['layout'] : [];

        $scale_key = sanitize_key((string) ($typography['scale'] ?? 'default'));
        $density_key = sanitize_key((string) ($layout['density'] ?? 'default'));
        $type_presets = AppearanceSettings::typographyPresets();
        $layout_presets = AppearanceSettings::layoutPresets();

        if (! isset($type_presets[$scale_key])) {
            $scale_key = 'default';
        }

        if (! isset($layout_presets[$density_key])) {
            $density_key = 'default';
        }

        $type = $type_presets[$scale_key];
        $spacing = $layout_presets[$density_key];
        $font_family = trim((string) ($typography['font_family'] ?? ''));
        $label_weight = (string) ($typography['label_weight'] ?? '600');
        $panel_max_width = trim((string) ($layout['panel_max_width'] ?? ''));

        $accent      = (string) ($colors['accent'] ?? '#00a3a3');
        $accent_soft = (string) ($colors['accent_soft'] ?? '#effafb');

        $vars = [
            '--saue-accent'            => $accent,
            '--saue-accent-dark'       => (string) ($colors['accent_dark'] ?? '#008585'),
            '--saue-accent-soft'       => $accent_soft,
            '--saue-accent-text'       => self::accentTextColor($accent, $accent_soft),
            '--saue-border'            => (string) ($colors['border'] ?? '#e2e8f0'),
            '--saue-text'              => (string) ($colors['text'] ?? '#0f172a'),
            '--saue-text-muted'        => (string) ($colors['text_muted'] ?? '#64748b'),
            '--saue-surface'           => (string) ($colors['surface'] ?? '#fafbfc'),
            '--saue-surface-elevated'  => (string) ($colors['surface_elevated'] ?? '#ffffff'),
            '--saue-font-family'       => $font_family !== '' ? $font_family : 'inherit',
            '--saue-font-size-eyebrow' => $type['font_size_eyebrow'],
            '--saue-font-size-title'   => $type['font_size_title'],
            '--saue-font-size-heading' => $type['font_size_heading'],
            '--saue-font-size-label'   => $type['font_size_label'],
            '--saue-font-size-body'    => $type['font_size_body'],
            '--saue-font-size-caption' => $type['font_size_caption'],
            '--saue-font-size-price'   => $type['font_size_price'],
            '--saue-font-weight-label' => $label_weight,
            '--saue-space-field'       => $spacing['space_field'],
            '--saue-space-group'     => $spacing['space_group'],
            '--saue-space-panel'     => $spacing['space_panel'],
            '--saue-control-height'    => $spacing['control_height'],
            '--saue-textarea-min-height' => $spacing['textarea_min_height'],
            '--saue-panel-max-width'   => $panel_max_width !== '' ? $panel_max_width : '100%',
        ];

        $lines = [];

        foreach ($vars as $name => $value) {
            $value = (string) $value;

            // Second guard: a value that could end the declaration, close the
            // rule or open a tag is never printed (the stylesheet falls back
            // to its own defaults for that variable).
            if ($value === '' || preg_match('/[;{}<>\\\\@]/', $value) === 1) {
                continue;
            }

            $lines[] = sprintf('  %s: %s;', $name, $value);
        }

        return ".saue-addon-wrapper {\n" . implode("\n", $lines) . "\n}";
    }

    /**
     * A text-safe version of the merchant's accent colour, for small text
     * (e.g. option prices) that must hit 4.5:1 against the selected-option
     * surface. --saue-accent itself is never touched, so fills, borders and
     * selected backgrounds keep the merchant's exact colour and shape.
     *
     * The shipped accent/accent_soft pair uses the verified literal default
     * (see AppearanceSettings::defaults()); any other pair is darkened until
     * it passes, or returned unchanged if it already does.
     */
    private static function accentTextColor(string $accent, string $accent_soft): string {
        $defaults = AppearanceSettings::defaults()['colors'];

        if (
            strtolower($accent) === strtolower((string) $defaults['accent'])
            && strtolower($accent_soft) === strtolower((string) $defaults['accent_soft'])
        ) {
            return (string) $defaults['accent_text'];
        }

        return self::deriveTextSafeColor($accent, $accent_soft, 4.5, (string) $defaults['accent_text']);
    }

    /**
     * Darkens $hex (preserving hue and saturation) until it reaches
     * $min_contrast against $background_hex, per the WCAG 2.x contrast
     * formula. Returns $hex unchanged if it already passes, or $fallback if
     * either colour cannot be parsed.
     */
    private static function deriveTextSafeColor(string $hex, string $background_hex, float $min_contrast, string $fallback): string {
        $rgb = self::hexToRgb($hex);
        $bg_rgb = self::hexToRgb($background_hex);

        if ($rgb === null || $bg_rgb === null) {
            return $fallback;
        }

        if (self::contrastRatio($rgb, $bg_rgb) >= $min_contrast) {
            return strtolower($hex);
        }

        [$h, $s, $l] = self::rgbToHsl($rgb);

        for ($step = 1; $step <= 100; $step++) {
            $candidate_l = max(0.0, $l - ($step / 100));
            $candidate_rgb = self::hslToRgb($h, $s, $candidate_l);

            if (self::contrastRatio($candidate_rgb, $bg_rgb) >= $min_contrast) {
                return self::rgbToHex($candidate_rgb);
            }

            if ($candidate_l <= 0.0) {
                break;
            }
        }

        return $fallback;
    }

    /**
     * @return array{0: int, 1: int, 2: int}|null
     */
    private static function hexToRgb(string $hex): ?array {
        $hex = ltrim(trim($hex), '#');

        if (preg_match('/^[a-fA-F0-9]{3}$/', $hex) === 1) {
            $hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
        }

        if (preg_match('/^[a-fA-F0-9]{6}$/', $hex) !== 1) {
            return null;
        }

        return [
            hexdec(substr($hex, 0, 2)),
            hexdec(substr($hex, 2, 2)),
            hexdec(substr($hex, 4, 2)),
        ];
    }

    /**
     * @param array{0: int, 1: int, 2: int} $rgb
     */
    private static function relativeLuminance(array $rgb): float {
        $channels = array_map(static function (int $value): float {
            $c = $value / 255;

            return $c <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
        }, $rgb);

        return 0.2126 * $channels[0] + 0.7152 * $channels[1] + 0.0722 * $channels[2];
    }

    /**
     * @param array{0: int, 1: int, 2: int} $rgb_a
     * @param array{0: int, 1: int, 2: int} $rgb_b
     */
    private static function contrastRatio(array $rgb_a, array $rgb_b): float {
        $l_a = self::relativeLuminance($rgb_a);
        $l_b = self::relativeLuminance($rgb_b);
        $lighter = max($l_a, $l_b);
        $darker  = min($l_a, $l_b);

        return ($lighter + 0.05) / ($darker + 0.05);
    }

    /**
     * @param array{0: int, 1: int, 2: int} $rgb
     * @return array{0: float, 1: float, 2: float} Hue in degrees, saturation and lightness in [0, 1].
     */
    private static function rgbToHsl(array $rgb): array {
        [$r, $g, $b] = array_map(static fn (int $v): float => $v / 255, $rgb);
        $max = max($r, $g, $b);
        $min = min($r, $g, $b);
        $l = ($max + $min) / 2;

        if ($max === $min) {
            return [0.0, 0.0, $l];
        }

        $d = $max - $min;
        $s = $l > 0.5 ? $d / (2 - $max - $min) : $d / ($max + $min);

        if ($max === $r) {
            $h = fmod(($g - $b) / $d, 6);
        } elseif ($max === $g) {
            $h = ($b - $r) / $d + 2;
        } else {
            $h = ($r - $g) / $d + 4;
        }

        $h *= 60;

        if ($h < 0) {
            $h += 360;
        }

        return [$h, $s, $l];
    }

    /**
     * @return array{0: int, 1: int, 2: int}
     */
    private static function hslToRgb(float $h, float $s, float $l): array {
        if ($s === 0.0) {
            $v = (int) round($l * 255);

            return [$v, $v, $v];
        }

        $c = (1 - abs(2 * $l - 1)) * $s;
        $x = $c * (1 - abs(fmod($h / 60, 2) - 1));
        $m = $l - $c / 2;

        if ($h < 60) {
            [$r, $g, $b] = [$c, $x, 0];
        } elseif ($h < 120) {
            [$r, $g, $b] = [$x, $c, 0];
        } elseif ($h < 180) {
            [$r, $g, $b] = [0, $c, $x];
        } elseif ($h < 240) {
            [$r, $g, $b] = [0, $x, $c];
        } elseif ($h < 300) {
            [$r, $g, $b] = [$x, 0, $c];
        } else {
            [$r, $g, $b] = [$c, 0, $x];
        }

        return [
            (int) round(($r + $m) * 255),
            (int) round(($g + $m) * 255),
            (int) round(($b + $m) * 255),
        ];
    }

    /**
     * @param array{0: int, 1: int, 2: int} $rgb
     */
    private static function rgbToHex(array $rgb): string {
        return sprintf('#%02x%02x%02x', $rgb[0], $rgb[1], $rgb[2]);
    }
}
