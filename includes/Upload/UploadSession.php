<?php
/**
 * Resolves the shopper's upload session on the server.
 *
 * @package SmartAddOns\Core\Upload
 */

declare(strict_types=1);

namespace SmartAddOns\Core\Upload;

defined('ABSPATH') || exit;

/**
 * Upload tokens used to be bound to `window.SAUE_DATA.sessionId`, a value
 * baked into the product page HTML. Page caches (LiteSpeed on the demo store)
 * serve that HTML to every guest, and even an uncached first visit could print
 * an ID that differed from the WooCommerce session cookie set on the same
 * response. Add to cart then compared the token against the real session
 * (CartValidationService::validationContext()) and rejected the upload with
 * "Please upload a valid file for …".
 *
 * Both sides now derive the ID from the WooCommerce session cookie on the
 * server, so cached HTML can't influence it. WooCommerce doesn't start a
 * session for non-Store-API REST requests, so it's initialized here, and a
 * guest without a session cookie gets one on the upload response.
 */
class UploadSession {

    public static function currentId(): string {
        if (! function_exists('WC')) {
            return '';
        }

        $woocommerce = WC();

        if ($woocommerce->session === null && method_exists($woocommerce, 'initialize_session')) {
            $woocommerce->initialize_session();
        }

        if ($woocommerce->session === null) {
            return '';
        }

        if (! $woocommerce->session->has_session()) {
            $woocommerce->session->set_customer_session_cookie(true);
        }

        return (string) $woocommerce->session->get_customer_id();
    }
}
