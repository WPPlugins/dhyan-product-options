<?php
/**
 * WooCommerce pricing hooks.
 *
 * @package SmartAddOns\Core\WooCommerce\Hooks
 */

declare(strict_types=1);

namespace SmartAddOns\Core\WooCommerce\Hooks;

use SmartAddOns\Core\Addons\AddonRepository;
use SmartAddOns\Core\Upload\UploadTokenStore;
use SmartAddOns\Core\WooCommerce\PriceCalculator;

defined('ABSPATH') || exit;

class PricingHooks {

    public function __construct(
        private AddonRepository $addon_repository,
        private PriceCalculator $price_calculator,
        private UploadTokenStore $token_store
    ) {}

    public function modifyCartItemPrices(\WC_Cart $cart): void {
        if (is_admin() && ! wp_doing_ajax()) {
            return;
        }

        // Items whose addon selection can no longer be honored — a quantity
        // that no longer matches any pricing tier, or a required upload
        // whose token has since expired — are collected here and removed in
        // a second pass. Never left in the cart silently priced at $0, and
        // never allowed to reach checkout missing a required upload.
        $to_remove = [];

        foreach ($cart->get_cart() as $cart_item_key => $cart_item) {
            if (empty($cart_item['saue_addons']) || ! is_array($cart_item['saue_addons'])) {
                continue;
            }

            $product = $cart_item['data'] ?? null;

            if (! $product instanceof \WC_Product) {
                continue;
            }

            $product_id = (int) ($cart_item['product_id'] ?? 0);
            $base       = $this->resolveBasePrice($cart_item);
            $groups     = $this->addon_repository->getForProduct($product_id);
            $fields     = [];

            foreach ($groups as $group) {
                foreach ($group['fields'] ?? [] as $field) {
                    $fields[] = $field;
                }
            }

            $quantity = max(1, (int) ($cart_item['quantity'] ?? 1));

            // Fail closed (D-14A §6 row 9, owner decision B): a selection for
            // a field that is no longer offered — its group is hidden because
            // Dhyan Product Options Pro is off (formula price, role/date rule, A/B
            // variant), or the merchant removed it — can no longer be priced
            // safely. Remove the line with a notice instead of charging a
            // wrong price or giving the add-on away.
            if (self::hasUnavailableSelection($fields, $cart_item['saue_addons'])) {
                $to_remove[ $cart_item_key ] = [[
                    'label'  => (string) $product->get_name(),
                    'reason' => 'unavailable',
                ]];
                continue;
            }

            $upload_issues = $this->checkRequiredFileUploads($fields, $cart_item['saue_addons']);

            if ($upload_issues !== []) {
                $to_remove[ $cart_item_key ] = $upload_issues;
                continue;
            }

            $result = $this->price_calculator->calculate(
                ['price' => $base, 'fields' => $fields],
                $cart_item['saue_addons'],
                $quantity
            );

            if (! empty($result['quantity_pricing_errors'])) {
                $to_remove[ $cart_item_key ] = array_map(
                    static fn (array $issue): array => $issue + ['reason' => 'quantity'],
                    $result['quantity_pricing_errors']
                );
                continue;
            }

            $per_unit_addon = (float) $result['addons_total'] / $quantity;
            $product->set_price($base + $per_unit_addon);
        }

        foreach ($to_remove as $cart_item_key => $issues) {
            $cart->remove_cart_item((string) $cart_item_key);

            foreach ($issues as $issue) {
                wc_add_notice($this->buildRemovalNotice($issue), 'error');
            }
        }
    }

    /**
     * Re-checks every required file-type addon still recorded against this
     * cart item. saue_addons only ever contains keys for fields that were
     * genuinely visible/applicable at add-to-cart time (sanitizeSubmission()
     * already filters to that set), so no conditional-visibility re-check is
     * needed here — only whether the stored upload token is still valid.
     *
     * @param array<int, array<string, mixed>> $fields
     * @param array<int|string, mixed>         $addons
     * @return list<array{label: string, reason: string}>
     */
    private function checkRequiredFileUploads(array $fields, array $addons): array {
        $issues     = [];
        $session_id = function_exists('WC') && WC()->session
            ? (string) WC()->session->get_customer_id()
            : '';

        foreach ($fields as $field) {
            if (! is_array($field) || (string) ($field['type'] ?? '') !== 'file' || empty($field['required'])) {
                continue;
            }

            $field_id = (int) ($field['id'] ?? 0);

            if ($field_id <= 0 || (! array_key_exists($field_id, $addons) && ! array_key_exists((string) $field_id, $addons))) {
                // Never submitted for this cart item (wasn't applicable at
                // add-to-cart time) — not this check's concern.
                continue;
            }

            $token = (string) ($addons[ $field_id ] ?? $addons[ (string) $field_id ] ?? '');

            if ($token !== '' && $this->token_store->validateForField($token, $field_id, $session_id)) {
                continue;
            }

            $issues[] = [
                'label'  => (string) ($field['label'] ?? ''),
                'reason' => 'upload_expired',
            ];
        }

        return $issues;
    }

    /**
     * Whether the cart item holds a chosen value for a field that is not in
     * the groups resolved for its product now.
     *
     * @param array<int, array<string, mixed>> $fields Fields of the resolved groups.
     * @param array<int|string, mixed>         $addons field_id => value stored on the cart item.
     */
    public static function hasUnavailableSelection(array $fields, array $addons): bool {
        $offered = [];

        foreach ($fields as $field) {
            if (is_array($field) && isset($field['id'])) {
                $offered[ (int) $field['id'] ] = true;
            }
        }

        foreach ($addons as $field_id => $value) {
            if (isset($offered[ (int) $field_id ])) {
                continue;
            }

            if ($value === null || $value === '' || $value === [] || $value === false) {
                continue;
            }

            return true;
        }

        return false;
    }

    /**
     * @param array{label?: string, reason?: string} $issue
     */
    private function buildRemovalNotice(array $issue): string {
        $label = (string) ($issue['label'] ?? '');
        $label = $label !== '' ? $label : __('An add-on', 'dhyan-product-options');

        if (($issue['reason'] ?? '') === 'unavailable') {
            return sprintf(
                /* translators: %s: product name */
                __('The options for %s have changed, so it was removed from your cart. Please add it to your cart again.', 'dhyan-product-options'),
                $label
            );
        }

        if (($issue['reason'] ?? '') === 'upload_expired') {
            return sprintf(
                /* translators: %s: add-on label */
                __('%s was removed from your cart because its uploaded file is no longer available (uploads expire after 24 hours). Please add the item again and upload the file again.', 'dhyan-product-options'),
                $label
            );
        }

        return sprintf(
            /* translators: %s: add-on label */
            __('%s was removed from your cart because it is not available at the selected quantity. Please update the quantity or your selection and try again.', 'dhyan-product-options'),
            $label
        );
    }

    /**
     * The product's own price right now, before any add-on is added.
     *
     * Read from a freshly loaded product, never from the cart item's own
     * product object (modifyCartItemPrices() overwrites that price with base
     * plus add-ons) and never from a copy kept on the cart item: a copy goes
     * stale when the merchant changes the price, a sale starts or ends, or a
     * currency switcher changes the currency, and the cart then charges the
     * old amount. The price filters WooCommerce itself applies (sales,
     * currency, role-based prices) apply here too, as in the price preview.
     *
     * @param array<string, mixed> $cart_item
     */
    public static function resolveBasePrice(array $cart_item): float {
        $lookup_id = ! empty($cart_item['variation_id'])
            ? (int) $cart_item['variation_id']
            : (int) ($cart_item['product_id'] ?? 0);

        if ($lookup_id <= 0) {
            return 0.0;
        }

        $product = wc_get_product($lookup_id);

        if (! $product instanceof \WC_Product) {
            return 0.0;
        }

        return (float) $product->get_price();
    }
}
