<?php
/**
 * Product-level add-on settings in the WooCommerce product editor.
 *
 * @package SmartAddOns\Core\Admin
 */

declare(strict_types=1);

namespace SmartAddOns\Core\Admin;

use SmartAddOns\Core\Addons\AddonCacheInvalidator;

defined('ABSPATH') || exit;

class ProductAddonSettings {

    public function renderFields(): void {
        global $post;

        if (! $post instanceof \WP_Post || $post->post_type !== 'product') {
            return;
        }

        echo '<div class="options_group saue-product-addon-settings">';

        woocommerce_wp_checkbox([
            'id'          => '_saue_exclude_global_addons',
            'label'       => __('Exclude global add-on groups', 'dhyan-product-options'),
            'description' => __('Hide globally assigned add-on groups on this product.', 'dhyan-product-options'),
            'value'       => get_post_meta($post->ID, '_saue_exclude_global_addons', true) === 'yes' ? 'yes' : 'no',
        ]);

        echo '</div>';
    }

    public function saveProduct(\WC_Product $product): void {
        // Runs on woocommerce_admin_process_product_object, which WooCommerce
        // fires only after checking its own product-save nonce
        // (woocommerce_meta_nonce) and the user's edit permission.
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- see above.
        $posted  = isset($_POST['_saue_exclude_global_addons']) ? sanitize_text_field(wp_unslash($_POST['_saue_exclude_global_addons'])) : '';
        $exclude = wc_string_to_bool($posted) ? 'yes' : 'no';
        $product->update_meta_data('_saue_exclude_global_addons', $exclude);
        $product->save();

        AddonCacheInvalidator::invalidateProduct($product->get_id());
    }
}
