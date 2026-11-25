<?php
/**
 * Lookup REST controller for admin pickers.
 *
 * The group editor's product and category fields search as the merchant
 * types (`search`), and ask for the group's saved targets by ID (`include`)
 * so a saved product shows its name even when it is not among the first
 * results (onboarding plan W2, 2026-11-25). Products also carry their
 * permalink (`url`) for the "View product page" link after saving.
 *
 * @package SmartAddOns\Core\REST\Controllers
 */

declare(strict_types=1);

namespace SmartAddOns\Core\REST\Controllers;

use WP_REST_Request;
use WP_REST_Response;

defined('ABSPATH') || exit;

class LookupController {

    /** Results per search; the picker narrows them as the merchant types. */
    public const PER_PAGE = 20;

    /** At most this many IDs are resolved through `include`. */
    public const MAX_INCLUDE = 100;

    /**
     * Product statuses the picker lists: any but trash and auto-draft. A
     * group can be prepared before its product is published, and saving
     * accepts a product in any status (`AssignmentRules::productPostExists()`),
     * so searching finds drafts too (batch plan P9, found on the demo
     * 2026-11-25: a draft product could not be found by typing).
     */
    public const PRODUCT_STATUSES = ['publish', 'draft', 'pending', 'private', 'future'];

    public function products(WP_REST_Request $request): WP_REST_Response {
        $search  = sanitize_text_field((string) $request->get_param('search'));
        $include = self::includeIds($request->get_param('include'));
        $ids     = [];

        if ($include !== []) {
            $saved = new \WP_Query([
                'post_type'      => 'product',
                'post_status'    => self::PRODUCT_STATUSES,
                'post__in'       => $include,
                'orderby'        => 'post__in',
                'posts_per_page' => count($include),
                'fields'         => 'ids',
                'no_found_rows'  => true,
            ]);

            $ids = array_map('intval', is_array($saved->posts) ? $saved->posts : []);
        }

        $args = [
            'post_type'      => 'product',
            'post_status'    => self::PRODUCT_STATUSES,
            'posts_per_page' => self::PER_PAGE,
            'fields'         => 'ids',
            'no_found_rows'  => true,
        ];

        if ($search !== '') {
            $args['s'] = $search;
        }

        $query = new \WP_Query($args);
        $ids   = array_values(array_unique(array_merge($ids, array_map('intval', is_array($query->posts) ? $query->posts : []))));

        $products = array_map(
            static fn (int $product_id): array => [
                'id'    => $product_id,
                'label' => self::decodeLabel(get_the_title($product_id)),
                'url'   => (string) get_permalink($product_id),
            ],
            $ids
        );

        return new WP_REST_Response(['products' => $products], 200);
    }

    public function categories(WP_REST_Request $request): WP_REST_Response {
        $search  = sanitize_text_field((string) $request->get_param('search'));
        $include = self::includeIds($request->get_param('include'));
        $terms   = [];

        if ($include !== []) {
            $saved = get_terms([
                'taxonomy'   => 'product_cat',
                'hide_empty' => false,
                'include'    => $include,
            ]);

            $terms = is_array($saved) ? $saved : [];
        }

        $found = get_terms([
            'taxonomy'   => 'product_cat',
            'hide_empty' => false,
            'number'     => self::PER_PAGE,
            'search'     => $search,
        ]);

        if (is_wp_error($found) && $terms === []) {
            return new WP_REST_Response(['categories' => []], 200);
        }

        $categories = [];

        foreach (array_merge($terms, is_array($found) ? $found : []) as $term) {
            if (! $term instanceof \WP_Term || isset($categories[ (int) $term->term_id ])) {
                continue;
            }

            $categories[ (int) $term->term_id ] = [
                'id'    => (int) $term->term_id,
                'label' => self::decodeLabel($term->name),
            ];
        }

        return new WP_REST_Response(['categories' => array_values($categories)], 200);
    }

    /**
     * `include` as "12,40" or [12, 40]: positive IDs, at most MAX_INCLUDE.
     *
     * @return list<int>
     */
    private static function includeIds(mixed $include): array {
        if (is_string($include)) {
            $include = explode(',', $include);
        }

        if (! is_array($include)) {
            return [];
        }

        return array_slice(array_values(array_unique(array_filter(array_map('absint', $include)))), 0, self::MAX_INCLUDE);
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
