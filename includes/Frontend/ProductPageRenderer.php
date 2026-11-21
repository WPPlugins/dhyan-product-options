<?php
/**
 * Renders the add-on mount point on single product pages.
 *
 * @package SmartAddOns\Core\Frontend
 */

declare(strict_types=1);

namespace SmartAddOns\Core\Frontend;

use SmartAddOns\Core\Addons\AddonRepository;
use SmartAddOns\Core\Core\Container;

defined('ABSPATH') || exit;

class ProductPageRenderer {

    private static bool $rendered = false;

    public function __construct(private Container $container) {}

    public function renderAddonGroups(): void {
        echo wp_kses($this->getMountHtml(), self::allowedHtml());
    }

    /**
     * HTML allowed in the product-page output (D-14A S7 risk report F2): the
     * post allow-list (it keeps the mount div and its data-* attributes) plus
     * the form fields that `saue_addon_field_html` filters may add. Scripts,
     * event handlers and inline JavaScript are removed.
     *
     * @return array<string, array<string, bool>>
     */
    public static function allowedHtml(): array {
        $allowed = wp_kses_allowed_html('post');
        $field   = [
            'id'               => true,
            'class'            => true,
            'name'             => true,
            'value'            => true,
            'disabled'         => true,
            'required'         => true,
            'readonly'         => true,
            'autocomplete'     => true,
            'aria-label'       => true,
            'aria-describedby' => true,
            'aria-required'    => true,
            'aria-invalid'     => true,
            'data-*'           => true,
        ];

        $allowed['input']    = $field + [
            'type'        => true,
            'checked'     => true,
            'placeholder' => true,
            'min'         => true,
            'max'         => true,
            'step'        => true,
            'minlength'   => true,
            'maxlength'   => true,
            'pattern'     => true,
            'accept'      => true,
            'multiple'    => true,
            'size'        => true,
        ];
        $allowed['select']   = $field + ['multiple' => true, 'size' => true];
        $allowed['textarea'] = $field + ['rows' => true, 'cols' => true, 'placeholder' => true, 'minlength' => true, 'maxlength' => true];
        $allowed['option']   = ['value' => true, 'selected' => true, 'disabled' => true, 'label' => true];
        $allowed['optgroup'] = ['label' => true, 'disabled' => true];
        $allowed['label']    = ($allowed['label'] ?? []) + ['for' => true, 'id' => true, 'class' => true];
        $allowed['fieldset'] = ($allowed['fieldset'] ?? []) + ['id' => true, 'class' => true, 'disabled' => true];
        $allowed['legend']   = ($allowed['legend'] ?? []) + ['id' => true, 'class' => true];

        /**
         * Filter the HTML allowed in the add-on output on product pages.
         *
         * @param array<string, array<string, bool>> $allowed wp_kses() allow-list.
         */
        return (array) apply_filters('saue_product_page_allowed_html', $allowed);
    }

    public function injectIntoAddToCartBlock(string $content, array $block): string {
        if (self::$rendered) {
            return $content;
        }

        $block_name = (string) ($block['blockName'] ?? '');

        if (! in_array($block_name, ['woocommerce/add-to-cart-with-options', 'woocommerce/add-to-cart-form'], true)) {
            return $content;
        }

        if (! is_product()) {
            return $content;
        }

        $mount = wp_kses($this->getMountHtml(), self::allowedHtml());

        if ($mount === '') {
            return $content;
        }

        if (preg_match('/<form\b[^>]*>/i', $content, $matches, PREG_OFFSET_CAPTURE)) {
            $position = (int) $matches[0][1] + strlen((string) $matches[0][0]);

            return substr($content, 0, $position) . $mount . substr($content, $position);
        }

        return $mount . $content;
    }

    public function getMountHtml(): string {
        if (self::$rendered) {
            return '';
        }

        if (! is_product()) {
            return '';
        }

        $product_id = get_the_ID();

        if (! $product_id) {
            return '';
        }

        $addons = $this->container->make(AddonRepository::class)->getForProduct((int) $product_id);

        if ($addons === []) {
            return '';
        }

        /**
         * Fires before the storefront add-on UI is rendered on a product page.
         *
         * @param int $product_id
         */
        do_action('saue_before_render_product_addons', (int) $product_id);

        $config = wp_json_encode([
            'productId'   => (int) $product_id,
            'addonGroups' => $addons,
        ]);

        if (! is_string($config)) {
            return '';
        }

        self::$rendered = true;

        $custom_html = $this->getCustomFieldHtml((int) $product_id, $addons);

        return $custom_html . sprintf(
            '<div id="saue-addon-root" class="saue-addon-root" data-config="%s"></div>',
            esc_attr($config)
        );
    }

    /**
     * @param array<int, array<string, mixed>> $groups
     */
    private function getCustomFieldHtml(int $product_id, array $groups): string {
        $html = '';

        foreach ($groups as $group) {
            foreach ($group['fields'] ?? [] as $field) {
                if (! is_array($field)) {
                    continue;
                }

                $field_html = '';

                /**
                 * Filter supplemental HTML rendered before the React add-on UI for a field.
                 *
                 * Return markup from a custom plugin when you need PHP-rendered fields alongside
                 * the default React storefront.
                 *
                 * @param string               $field_html Empty by default.
                 * @param array<string, mixed> $field
                 * @param int                  $product_id
                 */
                $field_html = (string) apply_filters('saue_addon_field_html', $field_html, $field, $product_id);

                if ($field_html !== '') {
                    $html .= $field_html;
                }
            }
        }

        return $html;
    }
}
