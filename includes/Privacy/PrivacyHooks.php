<?php
/**
 * WordPress privacy tools for shopper uploads (D-14A S7 §2.2 item 4):
 * suggested privacy-policy text, and a personal-data exporter and eraser
 * for the files shoppers uploaded with their orders.
 *
 * @package SmartAddOns\Core\Privacy
 */

declare(strict_types=1);

namespace SmartAddOns\Core\Privacy;

use SmartAddOns\Core\Upload\OrderUploadRepository;
use SmartAddOns\Core\Upload\UploadStorage;
use SmartAddOns\Core\Upload\UploadTokenStore;
use WC_Order_Item_Product;

defined('ABSPATH') || exit;

class PrivacyHooks {

    public const EXPORTER = 'smart-add-ons-uploads';

    public const ERASER = 'smart-add-ons-uploads';

    /** Orders handled per exporter or eraser page, as WooCommerce does. */
    public const PAGE_SIZE = 10;

    /** @var \Closure(string, int): list<object> */
    private \Closure $find_orders;

    /**
     * @param \Closure(string, int): list<object>|null $find_orders Orders of an email address, one page at a time.
     */
    public function __construct(
        private OrderUploadRepository $repository,
        private UploadStorage $storage,
        private UploadTokenStore $tokens,
        ?\Closure $find_orders = null
    ) {
        $this->find_orders = $find_orders ?? static function (string $email, int $page): array {
            if (! function_exists('wc_get_orders')) {
                return [];
            }

            // The same query WooCommerce's own order exporter and eraser use.
            $customer = [$email];
            $user     = get_user_by('email', $email);

            if ($user instanceof \WP_User) {
                $customer[] = (int) $user->ID;
            }

            $orders = wc_get_orders([
                'limit'    => self::PAGE_SIZE,
                'page'     => $page,
                'customer' => $customer,
            ]);

            return is_array($orders) ? array_values($orders) : [];
        };
    }

    public function register(): void {
        add_action('admin_init', [$this, 'addPolicyContent']);
        add_filter('wp_privacy_personal_data_exporters', [$this, 'registerExporter']);
        add_filter('wp_privacy_personal_data_erasers', [$this, 'registerEraser']);
    }

    public function addPolicyContent(): void {
        if (! function_exists('wp_add_privacy_policy_content')) {
            return;
        }

        wp_add_privacy_policy_content('Dhyan Product Options', wp_kses_post(self::policyText()));
    }

    public static function policyText(): string {
        return '<p class="privacy-policy-tutorial">'
            . esc_html__('Dhyan Product Options does not send any data to external services. It stores the product options shoppers choose and the files they upload on this website.', 'dhyan-product-options')
            . '</p>'
            . '<p><strong class="privacy-policy-tutorial">' . esc_html__('Suggested text:', 'dhyan-product-options') . ' </strong>'
            . esc_html__('When you choose product options, such as an engraving text, a date or a colour, your choices are saved with your order, like the rest of the order details.', 'dhyan-product-options')
            . '</p><p>'
            . esc_html__('If you upload a file with a product, we store it on this website under a random name, in a folder that is not publicly accessible, and only store staff can download it from your order. A file that is not used in an order is deleted after 48 hours. Files used in an order are kept with the order.', 'dhyan-product-options')
            . '</p><p>'
            . esc_html__('You can ask us to export or erase your personal data. An export lists the files you uploaded with your orders. An erasure deletes those files when this store removes personal data from orders on request.', 'dhyan-product-options')
            . '</p>';
    }

    /**
     * @param array<string, mixed> $exporters
     * @return array<string, mixed>
     */
    public function registerExporter(array $exporters): array {
        $exporters[ self::EXPORTER ] = [
            'exporter_friendly_name' => __('Dhyan Product Options uploaded files', 'dhyan-product-options'),
            'callback'               => [$this, 'export'],
        ];

        return $exporters;
    }

    /**
     * @param array<string, mixed> $erasers
     * @return array<string, mixed>
     */
    public function registerEraser(array $erasers): array {
        $erasers[ self::ERASER ] = [
            'eraser_friendly_name' => __('Dhyan Product Options uploaded files', 'dhyan-product-options'),
            'callback'             => [$this, 'erase'],
        ];

        return $erasers;
    }

    /**
     * @return array{data: list<array<string, mixed>>, done: bool}
     */
    public function export(string $email, int $page = 1): array {
        $orders = ($this->find_orders)($email, max(1, $page));
        $data   = [];

        foreach ($orders as $order) {
            foreach ($this->productItems($order) as $item_id => $item) {
                foreach ($this->repository->getUploadsForItem($item) as $upload) {
                    if (! empty($upload['erased'])) {
                        continue;
                    }

                    $data[] = [
                        'group_id'    => 'smart-add-ons-uploads',
                        'group_label' => __('Uploaded files', 'dhyan-product-options'),
                        'item_id'     => sprintf('saue-upload-%d-%d-%d', (int) $order->get_id(), $item_id, (int) $upload['field_id']),
                        'data'        => [
                            ['name' => __('Order', 'dhyan-product-options'), 'value' => self::orderNumber($order)],
                            ['name' => __('Field', 'dhyan-product-options'), 'value' => (string) $upload['label']],
                            ['name' => __('File name', 'dhyan-product-options'), 'value' => (string) $upload['original_name']],
                            ['name' => __('File size (bytes)', 'dhyan-product-options'), 'value' => (string) (int) $upload['size']],
                            ['name' => __('Still stored', 'dhyan-product-options'), 'value' => $upload['available'] ? __('Yes', 'dhyan-product-options') : __('No', 'dhyan-product-options')],
                        ],
                    ];
                }
            }
        }

        return [
            'data' => $data,
            'done' => count($orders) < self::PAGE_SIZE,
        ];
    }

    /**
     * Deletes the files and their original names only when the store removes
     * personal data from orders on request (WooCommerce → Settings → Accounts
     * & Privacy), the same rule WooCommerce applies to the order itself.
     *
     * @return array{items_removed: bool, items_retained: bool, messages: list<string>, done: bool}
     */
    public function erase(string $email, int $page = 1): array {
        $orders   = ($this->find_orders)($email, max(1, $page));
        $removed  = 0;
        $retained = 0;

        foreach ($orders as $order) {
            $allowed = get_option('woocommerce_erasure_request_removes_order_data', 'no') === 'yes';

            /**
             * Whether the uploads on this order may be erased for a personal-data
             * erasure request. Defaults to WooCommerce's "Remove personal data
             * from orders on request" setting.
             *
             * @param bool   $allowed
             * @param object $order
             */
            $allowed = (bool) apply_filters('saue_privacy_erase_order_uploads', $allowed, $order);

            foreach ($this->productItems($order) as $item) {
                foreach ($this->repository->getUploadsForItem($item) as $upload) {
                    if (! empty($upload['erased'])) {
                        continue;
                    }

                    if (! $allowed) {
                        ++$retained;
                        continue;
                    }

                    $this->eraseUpload($item, $upload);
                    ++$removed;
                }
            }
        }

        $messages = [];

        if ($retained > 0) {
            $messages[] = sprintf(
                /* translators: %d: number of uploaded files. */
                _n(
                    '%d uploaded file was kept because the store keeps order data (WooCommerce → Settings → Accounts & Privacy).',
                    '%d uploaded files were kept because the store keeps order data (WooCommerce → Settings → Accounts & Privacy).',
                    $retained,
                    'dhyan-product-options'
                ),
                $retained
            );
        }

        return [
            'items_removed'  => $removed > 0,
            'items_retained' => $retained > 0,
            'messages'       => $messages,
            'done'           => count($orders) < self::PAGE_SIZE,
        ];
    }

    /**
     * Deletes the file, forgets its upload token and blanks the original file
     * name. The random stored name stays, so the daily cleanup still knows
     * the order once referenced it and the order screen shows the field as
     * "file not available".
     *
     * @param array<string, mixed> $upload
     */
    private function eraseUpload(WC_Order_Item_Product $item, array $upload): void {
        if ((string) $upload['path'] !== '') {
            $this->storage->deleteFile((string) $upload['path']);
        }

        if ((string) $upload['token'] !== '') {
            $this->tokens->delete((string) $upload['token']);
        }

        $key   = '_saue_upload_' . (int) $upload['field_id'];
        $raw   = $item->get_meta($key, true);
        $data  = is_string($raw) ? json_decode($raw, true) : $raw;
        $data  = is_array($data) ? $data : [];

        $data['original_name'] = '';
        $data['token']         = '';
        $data['erased']        = true;

        $item->update_meta_data($key, is_string($raw) ? (string) wp_json_encode($data) : $data);
        $item->save();
    }

    /**
     * @return array<int, WC_Order_Item_Product>
     */
    private function productItems(object $order): array {
        $items = [];

        foreach ((array) $order->get_items() as $item_id => $item) {
            if ($item instanceof WC_Order_Item_Product) {
                $items[ method_exists($item, 'get_id') ? (int) $item->get_id() : (int) $item_id ] = $item;
            }
        }

        return $items;
    }

    private static function orderNumber(object $order): string {
        return method_exists($order, 'get_order_number') ? (string) $order->get_order_number() : (string) $order->get_id();
    }
}
