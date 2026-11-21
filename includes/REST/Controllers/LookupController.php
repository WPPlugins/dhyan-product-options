<?php
/**
 * Lookup REST controller for admin pickers.
 *
 * @package SmartAddOns\Core\REST\Controllers
 */

declare(strict_types=1);

namespace SmartAddOns\Core\REST\Controllers;

use WP_REST_Request;
use WP_REST_Response;

defined('ABSPATH') || exit;

class LookupController {

    public function products(WP_REST_Request $request): WP_REST_Response {
        $search = sanitize_text_field((string) $request->get_param('search'));

        $query = new \WP_Query([
            'post_type'      => 'product',
            'post_status'    => 'publish',
            'posts_per_page' => 20,
            's'              => $search,
            'fields'         => 'ids',
        ]);

        $products = [];

        foreach ($query->posts as $product_id) {
            $products[] = [
                'id'    => (int) $product_id,
                'label' => self::decodeLabel(get_the_title((int) $product_id)),
            ];
        }

        return new WP_REST_Response(['products' => $products], 200);
    }

    public function categories(WP_REST_Request $request): WP_REST_Response {
        $search = sanitize_text_field((string) $request->get_param('search'));

        $terms = get_terms([
            'taxonomy'   => 'product_cat',
            'hide_empty' => false,
            'number'     => 20,
            'search'     => $search,
        ]);

        if (is_wp_error($terms)) {
            return new WP_REST_Response(['categories' => []], 200);
        }

        $categories = array_map(
            static fn (\WP_Term $term): array => [
                'id'    => (int) $term->term_id,
                'label' => self::decodeLabel($term->name),
            ],
            $terms
        );

        return new WP_REST_Response(['categories' => $categories], 200);
    }

    /**
     * WordPress stores term names HTML-encoded ("Food &amp; Drink") and
     * get_the_title() texturizes titles ("Salt &#038; Pepper"), but the
     * admin pickers render labels as plain text, so decode them here.
     */
    private static function decodeLabel(string $label): string {
        $charset = (string) get_bloginfo('charset');

        return html_entity_decode($label, ENT_QUOTES | ENT_HTML5, $charset !== '' ? $charset : 'UTF-8');
    }
}
