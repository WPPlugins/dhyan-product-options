<?php
/**
 * WooCommerce cart hooks.
 *
 * @package SmartAddOns\Core\WooCommerce\Hooks
 */

declare(strict_types=1);

namespace SmartAddOns\Core\WooCommerce\Hooks;

use SmartAddOns\Core\Validation\CartValidationService;
use SmartAddOns\Core\WooCommerce\AddonItemFormatter;

defined('ABSPATH') || exit;

class CartHooks {

    public function __construct(
        private AddonItemFormatter $formatter,
        private CartValidationService $cart_validation
    ) {}

    /**
     * @param array<int|string, mixed> $submitted
     * @return array<int|string, mixed>
     */
    private function submittedAddonsFromRequest(array $submitted = []): array {
        // No nonce: this is WooCommerce's public add-to-cart form, which has
        // none (product pages are often cached for every visitor). The values
        // are only the shopper's add-on choices; they are sanitised here and
        // then sanitised and validated again per field type.
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- see above.
        if ($submitted === [] && ! empty($_POST['saue_addons']) && is_array($_POST['saue_addons'])) {
            // wp_unslash() is required, not optional: WordPress backslash-escapes
            // every superglobal on every request (wp_magic_quotes(), independent
            // of PHP's own long-removed magic_quotes_gpc). Skipping it here meant
            // any apostrophe or quote a customer typed into a text/textarea
            // add-on field (e.g. "Dhyan's Software") was stored with a literal
            // backslash baked in - sanitize_text_field()/sanitize_textarea_field()
            // do not strip slashes, only wp_unslash() does.
            // sanitize_textarea_field() keeps line breaks for textarea fields;
            // every field type then applies its own, stricter sanitiser.
            // phpcs:ignore WordPress.Security.NonceVerification.Missing -- see above.
            $submitted = map_deep(wp_unslash($_POST['saue_addons']), 'sanitize_textarea_field');
        }

        return is_array($submitted) ? $submitted : [];
    }

    /**
     * A/B variants the storefront script rendered for this form (hidden
     * saue_ab[test_id] inputs). Falls back to the cookie in the resolver.
     *
     * @return array<int, string>
     */
    private function abAssignmentsFromRequest(): array {
        // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput
        return $this->cart_validation->sanitizeContext(isset($_POST['saue_ab']) ? wp_unslash($_POST['saue_ab']) : []);
    }

    public function validateAddToCart(
        bool $passed,
        int $product_id,
        int $quantity,
        int $variation_id = 0,
        array $variations = [],
        array $cart_item_data = []
    ): bool {
        unset($variations);

        if (! $passed) {
            return false;
        }

        $submitted = $this->submittedAddonsFromRequest();
        $requested = $this->abAssignmentsFromRequest();

        // Store API (block add to cart): a JSON body leaves $_POST empty, and
        // WooCommerce passes the cart item data StoreApiCartBridge built from
        // the request instead. Without this a product with a required add-on
        // could never be added from a block (D-14A S6.6, found by checkout.sh).
        if ($submitted === [] && is_array($cart_item_data['saue_addons'] ?? null)) {
            $submitted = $cart_item_data['saue_addons'];

            if ($requested === []) {
                $requested = $this->cart_validation->sanitizeContext($cart_item_data['saue_ab'] ?? []);
            }
        }

        $result = $this->cart_validation->validate(
            $product_id,
            $submitted,
            $variation_id,
            max(1, $quantity),
            $requested
        );

        if ($result->isValid()) {
            return true;
        }

        foreach ($result->errors() as $message) {
            wc_add_notice((string) $message, 'error');
        }

        return false;
    }

    /**
     * @param array<string, mixed> $cart_item_data
     * @return array<string, mixed>
     */
    public function attachAddonData(array $cart_item_data, int $product_id, int $variation_id = 0): array {
        $submitted = $this->submittedAddonsFromRequest();
        $requested = $this->abAssignmentsFromRequest();

        // Tagged even when no add-on was chosen, so a variant that sells the
        // product without add-ons still counts as an order for that variant.
        $ab_assignments = $this->cart_validation->abAssignments($product_id, $requested, $submitted);

        if ($ab_assignments !== []) {
            $cart_item_data['saue_ab'] = $ab_assignments;
        }

        if ($submitted === []) {
            return $cart_item_data;
        }

        $addons = $this->cart_validation->sanitizeSubmission($product_id, $submitted, $requested);

        if ($addons === []) {
            return $cart_item_data;
        }

        $cart_item_data['saue_addons'] = $addons;

        $lookup_id = $variation_id > 0 ? $variation_id : $product_id;
        $product   = wc_get_product($lookup_id);

        if ($product instanceof \WC_Product) {
            $cart_item_data['saue_base_price'] = (float) $product->get_price('edit');
        }

        return $cart_item_data;
    }

    /**
     * @param array<string, mixed> $cart_item
     * @param array<string, mixed> $values
     * @return array<string, mixed>
     */
    public function restoreCartItemFromSession(array $cart_item, array $values): array {
        if (isset($values['saue_addons'])) {
            $cart_item['saue_addons'] = $values['saue_addons'];
        }

        if (isset($values['saue_ab'])) {
            $cart_item['saue_ab'] = $this->cart_validation->sanitizeContext($values['saue_ab']);
        }

        if (isset($values['saue_base_price'])) {
            $cart_item['saue_base_price'] = (float) $values['saue_base_price'];
        }

        return $cart_item;
    }

    /**
     * @param array<int, array<string, mixed>> $item_data
     * @return array<int, array<string, mixed>>
     */
    public function displayAddonData(array $item_data, array $cart_item): array {
        if (empty($cart_item['saue_addons']) || ! is_array($cart_item['saue_addons'])) {
            return $item_data;
        }

        $product_id = (int) ($cart_item['product_id'] ?? 0);
        $quantity   = max(1, (int) ($cart_item['quantity'] ?? 1));
        $base_price = PricingHooks::resolveBasePrice($cart_item);

        return array_merge(
            $item_data,
            $this->formatter->formatCartItemData(
                $product_id,
                $cart_item['saue_addons'],
                $base_price,
                $quantity
            )
        );
    }
}
