<?php
/**
 * WooCommerce checkout hooks.
 *
 * @package SmartAddOns\Core\WooCommerce\Hooks
 */

declare(strict_types=1);

namespace SmartAddOns\Core\WooCommerce\Hooks;

use SmartAddOns\Core\Addons\AddonRepository;
use SmartAddOns\Core\Extensions\GroupResolverInterface;
use SmartAddOns\Core\Upload\UploadTokenStore;
use SmartAddOns\Core\WooCommerce\AddonItemFormatter;
use SmartAddOns\Core\WooCommerce\Hooks\PricingHooks;
use WC_Order_Item_Product;

defined('ABSPATH') || exit;

class CheckoutHooks {

    /** Order statuses that claim the uploads on a status change. */
    private const PLACED_STATUSES = ['processing', 'on-hold', 'completed'];

    /**
     * @param GroupResolverInterface|null $resolvers Registered group resolvers (A/B); null = none.
     */
    public function __construct(
        private AddonItemFormatter $formatter,
        private AddonRepository $addon_repository,
        private UploadTokenStore $token_store,
        private ?GroupResolverInterface $resolvers = null
    ) {}

    public function saveAddonMetaToOrderItem(
        WC_Order_Item_Product $item,
        string $cart_item_key,
        array $values
    ): void {
        unset($cart_item_key);

        // Resolver context (A/B assignments) carried from the cart item; the
        // `_saue_ab` meta key is part of the stored data contract.
        $ab_assignments = $this->resolvers?->sanitizeContext($values['saue_ab'] ?? []) ?? [];

        if ($ab_assignments !== []) {
            $item->add_meta_data('_saue_ab', wp_json_encode($ab_assignments), true);
        }

        if (empty($values['saue_addons']) || ! is_array($values['saue_addons'])) {
            return;
        }

        $product_id = (int) ($values['product_id'] ?? 0);
        $quantity   = max(1, (int) ($values['quantity'] ?? 1));
        $base_price = PricingHooks::resolveBasePrice($values);
        $summary    = $this->formatter->buildSummary($product_id, $values['saue_addons'], $base_price, $quantity);

        $item->add_meta_data('_saue_addons', wp_json_encode($values['saue_addons']), true);
        $item->add_meta_data('_saue_addon_revenue', (string) ($summary['addons_total'] ?? 0), true);
        $item->add_meta_data('_saue_base_price', (string) $base_price, true);

        foreach ($this->formatter->formatOrderMeta($product_id, $values['saue_addons'], $base_price, $quantity) as $row) {
            $item->add_meta_data($row['key'], $row['value'], true);
        }

        $this->recordFileUploads($product_id, $values['saue_addons'], $item);
    }

    /**
     * Claims the upload tokens of an order once it is placed (D-14A S6.6
     * fix). Not at line-item creation: block checkout creates a draft order
     * with these line items as soon as the checkout page loads, and a token
     * claimed then made the cart drop the item before the shopper could place
     * the order. Hooked to woocommerce_checkout_order_processed (classic,
     * order ID), woocommerce_store_api_checkout_order_processed (blocks,
     * WC_Order) and woocommerce_order_status_changed (orders placed by any
     * other path, once they are paid or confirmed).
     */
    public function claimOrderUploads(mixed $order): void {
        if (! $order instanceof \WC_Order) {
            $order = function_exists('wc_get_order') ? wc_get_order(absint($order)) : false;
        }

        if (! $order instanceof \WC_Order) {
            return;
        }

        // A draft is skipped, because block checkout builds one when the
        // checkout page loads. The Store API action fires only when the
        // shopper places the order, but WooCommerce before 9.9 still hands it
        // over with status checkout-draft (newer versions set pending first),
        // and a declined payment then leaves status failed, which no later
        // hook claims.
        if ($order->has_status('checkout-draft') && ! $this->placingStoreApiOrder()) {
            return;
        }

        foreach ($order->get_items() as $item) {
            if (! $item instanceof WC_Order_Item_Product) {
                continue;
            }

            foreach ($item->get_meta_data() as $meta) {
                if (! str_starts_with((string) ($meta->key ?? ''), '_saue_upload_')) {
                    continue;
                }

                $upload = json_decode((string) $meta->value, true);
                $token  = is_array($upload) ? (string) ($upload['token'] ?? '') : '';

                if ($token !== '') {
                    $this->token_store->claim($token, (int) $order->get_id());
                }
            }
        }
    }

    /**
     * True while the Store API action woocommerce_store_api_checkout_order_processed
     * runs: the shopper is placing the order, so a checkout-draft status is
     * not a page-load draft.
     */
    private function placingStoreApiOrder(): bool {
        return function_exists('doing_action') && doing_action('woocommerce_store_api_checkout_order_processed');
    }

    /**
     * woocommerce_order_status_changed: claim when an order is paid or
     * confirmed. Not on cancelled, refunded or failed: an order that did not
     * go through never takes the upload from another order.
     */
    public function claimOrderUploadsOnStatusChange(int $order_id, string $from, string $to, mixed $order = null): void {
        unset($from);

        if (! in_array($to, self::PLACED_STATUSES, true)) {
            return;
        }

        $this->claimOrderUploads($order instanceof \WC_Order ? $order : $order_id);
    }

    /**
     * Keep internal bookkeeping meta (raw addon selections, cached price
     * breakdown, upload tokens) out of the admin order screen and customer
     * emails/account view - `formatOrderMeta()` above already writes a
     * friendly, human-readable row for every selection (and an "Add-ons
     * subtotal" row), so the `_saue_*` keys saved in
     * saveAddonMetaToOrderItem() are pure duplicates that only exist for
     * this plugin's own re-render/refund/recalculation logic to read back
     * later. Prefix match (not an exact-key list) so it also covers the
     * dynamic `_saue_upload_{field_id}` key per file-upload field without
     * needing to enumerate field IDs here.
     *
     * @param array<int, object{key: string, value: mixed}> $formatted_meta
     * @return array<int, object{key: string, value: mixed}>
     */
    public function hideInternalOrderItemMeta(array $formatted_meta): array {
        foreach ($formatted_meta as $id => $meta) {
            if (str_starts_with((string) ($meta->key ?? ''), '_saue_')) {
                unset($formatted_meta[ $id ]);
            }
        }

        return $formatted_meta;
    }

    /**
     * @param array<int|string, mixed> $addons
     */
    private function recordFileUploads(
        int $product_id,
        array $addons,
        WC_Order_Item_Product $item
    ): void {
        foreach ($this->addon_repository->getForProduct($product_id) as $group) {
            foreach ($group['fields'] ?? [] as $field) {
                if (! is_array($field) || (string) ($field['type'] ?? '') !== 'file') {
                    continue;
                }

                $field_id = (int) ($field['id'] ?? 0);

                if ($field_id <= 0) {
                    continue;
                }

                $token = (string) ($addons[ $field_id ] ?? $addons[ (string) $field_id ] ?? '');

                if ($token === '') {
                    continue;
                }

                $data = $this->token_store->get($token);

                if ($data === null) {
                    continue;
                }

                $item->add_meta_data(
                    '_saue_upload_' . $field_id,
                    wp_json_encode([
                        'token'         => $token,
                        'label'         => (string) ($field['label'] ?? ''),
                        'original_name' => (string) ($data['original_name'] ?? ''),
                        'stored_name'   => (string) ($data['stored_name'] ?? ''),
                        'mime'          => (string) ($data['mime'] ?? ''),
                        'size'          => (int) ($data['size'] ?? 0),
                    ]),
                    true
                );
            }
        }
    }
}
