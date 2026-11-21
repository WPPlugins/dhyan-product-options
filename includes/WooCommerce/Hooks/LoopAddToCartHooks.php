<?php
/**
 * Shop and category grid add-to-cart buttons for products with add-ons.
 *
 * @package SmartAddOns\Core\WooCommerce\Hooks
 */

declare(strict_types=1);

namespace SmartAddOns\Core\WooCommerce\Hooks;

use SmartAddOns\Core\Addons\AddonRepository;

defined('ABSPATH') || exit;

/**
 * A grid button cannot post add-on choices: its AJAX add-to-cart either fails
 * validation ("Size is required.") or adds the product without add-ons. For
 * products with add-ons the button therefore behaves like a variable
 * product's: "Select options", linking to the product page, no AJAX.
 *
 * Every grid reads the same WC_Product methods, so filtering those covers them
 * all: the classic loop template (supports('ajax_add_to_cart'),
 * add_to_cart_url(), add_to_cart_text()), the Product Collection's Product
 * Button block (same methods; without AJAX support it renders a plain link to
 * add_to_cart_url()) and the Store API product schema read by the All Products
 * block (has_options, add_to_cart.url/text/description).
 */
class LoopAddToCartHooks {

    /**
     * WooCommerce > Settings > Products: 'yes' keeps AJAX add to cart for
     * products whose add-on fields are all optional (added without add-ons).
     */
    public const OPTION_DIRECT_ADD_OPTIONAL = 'saue_loop_direct_add_optional_addons';

    /** @var array<int, bool> Product ID => needs the product page, per request. */
    private array $needs_product_page = [];

    public function __construct(private AddonRepository $repository) {}

    public function filterSupports(bool $supported, string $feature, mixed $product = null): bool {
        if (! $supported || $feature !== 'ajax_add_to_cart') {
            return $supported;
        }

        return ! $this->needsProductPage($product);
    }

    public function filterAddToCartUrl(string $url, mixed $product = null): string {
        return $this->needsProductPage($product) ? (string) $product->get_permalink() : $url;
    }

    public function filterAddToCartText(string $text, mixed $product = null): string {
        return $this->needsProductPage($product) ? $this->buttonText($product) : $text;
    }

    public function filterAddToCartDescription(string $description, mixed $product = null): string {
        if (! $this->needsProductPage($product)) {
            return $description;
        }

        return sprintf(
            /* translators: 1: button text, e.g. "Select options", 2: product name */
            __('%1$s: &ldquo;%2$s&rdquo;', 'dhyan-product-options'),
            $this->buttonText($product),
            (string) $product->get_name()
        );
    }

    /**
     * Store API has_options (All Products block) and grouped product children.
     *
     * Not applied to the product whose own page is being viewed: the Add to
     * Cart with Options block renders its button disabled while has_options()
     * is true, and that form is where the add-ons are chosen.
     */
    public function filterHasOptions(bool $has_options, mixed $product = null): bool {
        if ($has_options || ! $product instanceof \WC_Product) {
            return $has_options;
        }

        if (function_exists('is_product') && is_product() && (int) get_queried_object_id() === $product->get_id()) {
            return false;
        }

        return $this->needsProductPage($product);
    }

    /**
     * Safety net for themes whose loop template hardcodes the AJAX class
     * instead of asking supports('ajax_add_to_cart').
     */
    public function filterLoopAddToCartLink(string $html, mixed $product = null): string {
        if (! str_contains($html, 'ajax_add_to_cart') || ! $this->needsProductPage($product)) {
            return $html;
        }

        return (string) preg_replace_callback(
            '/\bclass=(["\'])(.*?)\1/s',
            static function (array $match): string {
                $classes = preg_split('/\s+/', trim($match[2])) ?: [];
                $classes = array_filter($classes, static fn (string $class): bool => $class !== 'ajax_add_to_cart');

                return 'class=' . $match[1] . implode(' ', $classes) . $match[1];
            },
            $html
        );
    }

    /**
     * Adds the direct add-to-cart option under Products > General > Add to
     * cart behaviour, right after "Enable AJAX add to cart buttons on archives".
     *
     * @param array<int, array<string, mixed>> $settings
     * @return array<int, array<string, mixed>>
     */
    public function addProductSettings(array $settings): array {
        foreach ($settings as $index => $setting) {
            if (($setting['id'] ?? '') !== 'woocommerce_enable_ajax_add_to_cart') {
                continue;
            }

            $ends_group = ($setting['checkboxgroup'] ?? '') === 'end';

            if ($ends_group) {
                $settings[ $index ]['checkboxgroup'] = '';
            }

            array_splice($settings, $index + 1, 0, [[
                'desc'          => __('Keep AJAX add to cart on archives for products whose Dhyan Product Options fields are all optional', 'dhyan-product-options'),
                'desc_tip'      => __('When unchecked, every product with add-ons links to its product page ("Select options") so shoppers can choose them. When checked, only products with a required add-on field do; the rest are added to the cart without add-ons.', 'dhyan-product-options'),
                'id'            => self::OPTION_DIRECT_ADD_OPTIONAL,
                'default'       => 'no',
                'type'          => 'checkbox',
                'checkboxgroup' => $ends_group ? 'end' : '',
                'autoload'      => true,
            ]]);

            return $settings;
        }

        return $settings;
    }

    /**
     * Whether a grid button for this product must send the shopper to the
     * product page instead of adding it to the cart.
     */
    public function needsProductPage(mixed $product): bool {
        // Products WooCommerce already sends to their page ("Read more",
        // "Select options", "View products", "Buy product") are left alone.
        if (
            ! $product instanceof \WC_Product
            || $product->is_type(['variable', 'grouped', 'external'])
            || ! $product->is_purchasable()
            || ! $product->is_in_stock()
        ) {
            return false;
        }

        $product_id = $product->is_type('variation') ? $product->get_parent_id() : $product->get_id();

        if ($product_id <= 0) {
            return false;
        }

        if (! array_key_exists($product_id, $this->needs_product_page)) {
            // getForProduct() already applies the license, visibility and
            // exclude-global checks, and caches the group query.
            $groups = $this->repository->getForProduct($product_id);
            $needs  = self::hasFields($groups)
                && (! self::directAddWhenOptional() || self::hasRequiredField($groups));

            /**
             * Filter whether shop/category grid buttons for a product link to
             * its product page ("Select options") instead of adding to cart.
             *
             * @param bool                             $needs
             * @param \WC_Product                      $product
             * @param array<int, array<string, mixed>> $groups  Add-on groups for the product.
             */
            $this->needs_product_page[ $product_id ] = (bool) apply_filters(
                'saue_loop_requires_product_page',
                $needs,
                $product,
                $groups
            );
        }

        return $this->needs_product_page[ $product_id ];
    }

    private function buttonText(\WC_Product $product): string {
        /**
         * Filter the grid button text for products with add-ons, e.g. "Customize".
         *
         * @param string      $text
         * @param \WC_Product $product
         */
        return (string) apply_filters('saue_loop_add_to_cart_text', __('Select options', 'dhyan-product-options'), $product);
    }

    private static function directAddWhenOptional(): bool {
        return get_option(self::OPTION_DIRECT_ADD_OPTIONAL, 'no') === 'yes';
    }

    /**
     * @param array<int, array<string, mixed>> $groups
     */
    private static function hasFields(array $groups): bool {
        foreach ($groups as $group) {
            if (! empty($group['fields']) && is_array($group['fields'])) {
                return true;
            }
        }

        return false;
    }

    /**
     * Any required field counts, including one shown only by conditional
     * logic or in one A/B variant: when in doubt the shopper goes to the
     * product page rather than hitting a validation error on the grid.
     *
     * @param array<int, array<string, mixed>> $groups
     */
    private static function hasRequiredField(array $groups): bool {
        foreach ($groups as $group) {
            foreach ($group['fields'] ?? [] as $field) {
                if (is_array($field) && ! empty($field['required'])) {
                    return true;
                }
            }
        }

        return false;
    }
}
