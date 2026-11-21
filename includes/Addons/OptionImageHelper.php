<?php
/**
 * Enriches option rows with attachment image URLs and resolves swatch visuals.
 *
 * @package SmartAddOns\Core\Addons
 */

declare(strict_types=1);

namespace SmartAddOns\Core\Addons;

defined('ABSPATH') || exit;

class OptionImageHelper {

    /**
     * @param array<int, array<string, mixed>> $options
     * @return array<int, array<string, mixed>>
     */
    public static function enrichOptions(array $options, string $field_type): array {
        if ($field_type !== 'image_select') {
            return $options;
        }

        $enriched = [];

        foreach ($options as $option) {
            if (! is_array($option)) {
                continue;
            }

            $image_id = absint($option['image_id'] ?? 0);

            if ($image_id > 0) {
                $url = wp_get_attachment_image_url($image_id, 'medium');

                if (is_string($url) && $url !== '') {
                    $option['image_url'] = $url;
                }
            }

            if (isset($option['color'])) {
                $color = sanitize_text_field((string) $option['color']);

                if (AddonValidator::isValidOptionColor($color)) {
                    $option['color'] = strtolower($color);
                } else {
                    unset($option['color']);
                }
            }

            $enriched[] = $option;
        }

        return $enriched;
    }

    /**
     * Resolve which visual a product-page / admin preview should use.
     *
     * Precedence: image_id / image_url wins over color when both are present.
     *
     * @param array<string, mixed> $option
     * @return array{type: 'image'|'color'|'none', image_url?: string, color?: string}
     */
    public static function resolveSwatchVisual(array $option): array {
        $image_url = isset($option['image_url']) ? (string) $option['image_url'] : '';

        if ($image_url === '' && absint($option['image_id'] ?? 0) > 0) {
            $url = wp_get_attachment_image_url(absint($option['image_id']), 'medium');
            $image_url = is_string($url) ? $url : '';
        }

        if ($image_url !== '') {
            return [
                'type'      => 'image',
                'image_url' => $image_url,
            ];
        }

        $color = isset($option['color']) ? (string) $option['color'] : '';

        if (AddonValidator::isValidOptionColor($color)) {
            return [
                'type'  => 'color',
                'color' => strtolower($color),
            ];
        }

        return ['type' => 'none'];
    }
}
