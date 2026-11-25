<?php
/**
 * Add-ons REST controller.
 *
 * @package SmartAddOns\Core\REST\Controllers
 */

declare(strict_types=1);

namespace SmartAddOns\Core\REST\Controllers;

use SmartAddOns\Core\Addons\AddonRepository;
use SmartAddOns\Core\Addons\AddonValidator;
use SmartAddOns\Core\Addons\AssignmentError;
use SmartAddOns\Core\Addons\AssignmentRules;
use SmartAddOns\Core\Addons\GroupExchange;
use SmartAddOns\Core\Core\Container;
use SmartAddOns\Core\Extensions\AuthoringGuard;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

defined('ABSPATH') || exit;

class AddonsController {

    public function __construct(private Container $container) {}

    public function index(WP_REST_Request $request): WP_REST_Response {
        $rules  = $this->assignmentRules();
        $groups = array_map(
            static fn (array $group): array => $rules->withStatus($group),
            $this->container->make(AddonRepository::class)->getAllGroupsForAdmin()
        );

        return new WP_REST_Response(['groups' => $groups], 200);
    }

    public function show(WP_REST_Request $request): WP_REST_Response {
        $group_id = (int) $request->get_param('id');
        $group    = $this->container->make(AddonRepository::class)->getGroupById($group_id);

        if ($group === null) {
            return new WP_REST_Response(['message' => __('Group not found.', 'dhyan-product-options')], 404);
        }

        return new WP_REST_Response(['group' => $this->assignmentRules()->withStatus($group)], 200);
    }

    /**
     * Checks run in this order and nothing is written when one fails (P3 O1):
     * group name (422) → fields (422) → assignments (422) → Pro authoring guard (403).
     */
    public function create(WP_REST_Request $request): WP_REST_Response {
        $params    = (array) $request->get_json_params();
        $validator = $this->container->make(AddonValidator::class);
        $payload   = $validator->sanitizeGroupPayload($params);

        if ($payload === null) {
            return new WP_REST_Response(['message' => __('Group name is required.', 'dhyan-product-options')], 422);
        }

        $fields = $this->sanitizeFieldsFromRequest($request, $validator);

        if ($fields instanceof WP_Error) {
            return new WP_REST_Response(['message' => $fields->get_error_message()], 422);
        }

        // P3 A1–A7: a group never becomes store-wide because nothing was sent.
        $checked = $this->assignmentRules()->validate(
            array_key_exists('assignments', $params) ? $params['assignments'] : null,
            isset($params['scope']) ? (string) $params['scope'] : null
        );

        if ($checked instanceof AssignmentError) {
            return self::assignmentErrorResponse($checked);
        }

        $payload['scope'] = $checked['scope'];

        $blocked = $this->proGuard()->blockReasonForGroup($fields, is_array($payload['settings'] ?? null) ? $payload['settings'] : [], null);

        if ($blocked !== null) {
            return new WP_REST_Response(['message' => $blocked], 403);
        }

        $group_id = $this->container->make(AddonRepository::class)->createGroup(
            $payload,
            $fields,
            $checked['assignments']
        );

        $group = $this->container->make(AddonRepository::class)->getGroupById($group_id);

        return new WP_REST_Response(['group' => $group !== null ? $this->assignmentRules()->withStatus($group) : null], 201);
    }

    public function update(WP_REST_Request $request): WP_REST_Response {
        $group_id  = (int) $request->get_param('id');
        $params    = (array) $request->get_json_params();
        $validator = $this->container->make(AddonValidator::class);
        $rules     = $this->assignmentRules();
        // The stored group: settings and price rows this site does not
        // understand keep their stored values (D-14A S4 decision C).
        $existing  = $this->container->make(AddonRepository::class)->getGroupById($group_id);

        if ($existing === null) {
            return new WP_REST_Response(['message' => __('Group not found.', 'dhyan-product-options')], 404);
        }

        $payload = $validator->sanitizeGroupPayload($params, $existing);

        if ($payload === null) {
            return new WP_REST_Response(['message' => __('Group name is required.', 'dhyan-product-options')], 422);
        }

        $fields = $this->sanitizeFieldsFromRequest($request, $validator, $existing);

        if ($fields instanceof WP_Error) {
            return new WP_REST_Response(['message' => $fields->get_error_message()], 422);
        }

        $sent_scope = isset($params['scope']) ? (string) $params['scope'] : null;

        if (array_key_exists('assignments', $params)) {
            // U2: an empty list is refused; the stored rows stay as they are.
            $checked = $rules->validate($params['assignments'], $sent_scope);

            if ($checked instanceof AssignmentError) {
                return self::assignmentErrorResponse($checked);
            }

            $assignments      = $checked['assignments'];
            $payload['scope'] = $checked['scope'];
            $has_assignment   = true;
        } else {
            // U1: no "assignments" key keeps the stored rows and scope (before,
            // a name-only PATCH replaced them with a store-wide row).
            $stored_scope = (string) ($existing['scope'] ?? 'product');

            if ($sent_scope !== null && sanitize_key($sent_scope) !== $stored_scope) {
                return self::assignmentErrorResponse(AssignmentError::scopeMismatch(sanitize_key($sent_scope), $stored_scope));
            }

            $assignments      = [];
            $payload['scope'] = $stored_scope;
            $has_assignment   = $rules->hasValidAssignment($existing);
        }

        // U3 / A8: only a group with somewhere to appear can be live.
        if (($payload['status'] ?? '') === 'active' && ! $has_assignment) {
            return self::assignmentErrorResponse(AssignmentError::needsAssignment());
        }

        $blocked  = $this->proGuard()->blockReasonForGroup($fields, is_array($payload['settings'] ?? null) ? $payload['settings'] : [], $existing);

        if ($blocked !== null) {
            return new WP_REST_Response(['message' => $blocked], 403);
        }

        $this->container->make(AddonRepository::class)->updateGroup(
            $group_id,
            $payload,
            $fields,
            $assignments
        );

        $group = $this->container->make(AddonRepository::class)->getGroupById($group_id);

        return new WP_REST_Response(['group' => $group !== null ? $rules->withStatus($group) : null], 200);
    }

    public function delete(WP_REST_Request $request): WP_REST_Response {
        $group_id = (int) $request->get_param('id');
        $this->container->make(AddonRepository::class)->deleteGroup($group_id);

        return new WP_REST_Response(['deleted' => true], 200);
    }

    public function duplicate(WP_REST_Request $request): WP_REST_Response {
        $group_id   = (int) $request->get_param('id');
        $repository = $this->container->make(AddonRepository::class);
        $source     = $repository->getGroupById($group_id);

        if ($source === null) {
            return new WP_REST_Response(['message' => __('Group not found.', 'dhyan-product-options')], 404);
        }

        $blocked = $this->proGuard()->blockReasonForClone($source);

        if ($blocked !== null) {
            return new WP_REST_Response(['message' => $blocked], 403);
        }

        // D1: the copy gets the source's assignments exactly; an unassigned
        // source gives an unassigned draft (AddonRepository::cloneGroup()).
        $new_group_id = $repository->duplicateGroup($group_id);

        if ($new_group_id <= 0) {
            return new WP_REST_Response(['message' => __('Group not found.', 'dhyan-product-options')], 404);
        }

        $group = $repository->getGroupById($new_group_id);

        return new WP_REST_Response(['group' => $group !== null ? $this->assignmentRules()->withStatus($group) : null], 201);
    }

    public function templates(WP_REST_Request $request): WP_REST_Response {
        unset($request);

        $templates = $this->container->make(AddonRepository::class)->getTemplates();

        return new WP_REST_Response(['templates' => $templates], 200);
    }

    public function saveTemplate(WP_REST_Request $request): WP_REST_Response {
        $group_id   = (int) $request->get_param('id');
        $repository = $this->container->make(AddonRepository::class);
        $source     = $repository->getGroupById($group_id);

        if ($source === null) {
            return new WP_REST_Response(['message' => __('Group not found.', 'dhyan-product-options')], 404);
        }

        $blocked = $this->proGuard()->blockReasonForClone($source);

        if ($blocked !== null) {
            return new WP_REST_Response(['message' => $blocked], 403);
        }

        $template_id = $repository->saveAsTemplate($group_id);

        if ($template_id <= 0) {
            return new WP_REST_Response(['message' => __('Group not found.', 'dhyan-product-options')], 404);
        }

        return new WP_REST_Response([
            'template' => $repository->getGroupById($template_id),
            'group'    => $repository->getGroupById($group_id),
        ], 201);
    }

    public function createFromTemplate(WP_REST_Request $request): WP_REST_Response {
        $template_id = (int) $request->get_param('id');
        $params      = $request->get_json_params();
        $repository  = $this->container->make(AddonRepository::class);
        $template    = $repository->getGroupById($template_id);

        if ($template === null) {
            return new WP_REST_Response(['message' => __('Template not found.', 'dhyan-product-options')], 404);
        }

        $blocked = $this->proGuard()->blockReasonForClone($template);

        if ($blocked !== null) {
            return new WP_REST_Response(['message' => $blocked], 403);
        }

        $overrides = is_array($params) ? $params : [];

        // T1: without "assignments" or "scope" the new draft has no assignment
        // (it is shown nowhere until someone chooses). With either, A1–A7 apply.
        if (array_key_exists('assignments', $overrides) || isset($overrides['scope'])) {
            $checked = $this->assignmentRules()->validate(
                self::templateAssignments($overrides),
                isset($overrides['scope']) && array_key_exists('assignments', $overrides) ? (string) $overrides['scope'] : null
            );

            if ($checked instanceof AssignmentError) {
                return self::assignmentErrorResponse($checked);
            }

            $overrides['assignments'] = $checked['assignments'];
            $overrides['scope']       = $checked['scope'];
        } else {
            unset($overrides['assignments'], $overrides['scope'], $overrides['target_id']);
        }

        $new_group_id = $repository->createFromTemplate($template_id, $overrides);

        if ($new_group_id <= 0) {
            return new WP_REST_Response(['message' => __('Could not create group from template.', 'dhyan-product-options')], 500);
        }

        $group = $repository->getGroupById($new_group_id);

        return new WP_REST_Response(['group' => $group !== null ? $this->assignmentRules()->withStatus($group) : null], 201);
    }

    public function export(WP_REST_Request $request): WP_REST_Response {
        $group_id   = (int) $request->get_param('id');
        $repository = $this->container->make(AddonRepository::class);
        $group      = $repository->getGroupById($group_id);

        if ($group === null) {
            return new WP_REST_Response(['message' => __('Group not found.', 'dhyan-product-options')], 404);
        }

        $payload = $this->container->make(GroupExchange::class)->export($group);

        return new WP_REST_Response($payload, 200);
    }

    public function import(WP_REST_Request $request): WP_REST_Response {
        $params   = $request->get_json_params();
        $payload  = is_array($params) ? $params : [];
        $exchange = $this->container->make(GroupExchange::class);
        $validator = $this->container->make(AddonValidator::class);
        $parsed   = $exchange->parseImportPayload($payload, $validator);

        if ($parsed === null) {
            return new WP_REST_Response(['message' => __('Invalid import payload. Group name and fields are required.', 'dhyan-product-options')], 422);
        }

        if ($parsed['fields'] === []) {
            return new WP_REST_Response(['message' => __('Import must include at least one field.', 'dhyan-product-options')], 422);
        }

        // An imported group is new here, so nothing in it is grandfathered.
        $blocked = $this->proGuard()->blockReasonForGroup(
            array_map(
                static fn (array $item): array => [
                    'id'      => 0,
                    'label'   => (string) ($item['payload']['label'] ?? ''),
                    'pricing' => is_array($item['pricing'] ?? null) ? $item['pricing'] : [],
                ],
                $parsed['fields']
            ),
            is_array($parsed['group']['settings'] ?? null) ? $parsed['group']['settings'] : [],
            null
        );

        if ($blocked !== null) {
            return new WP_REST_Response(['message' => $blocked], 403);
        }

        // I1: targets this store does not have are left out and reported;
        // with nothing usable left the draft has no assignment (never store-wide).
        $import                   = $this->assignmentRules()->forImport($parsed['assignments']);
        $parsed['assignments']    = $import['assignments'];
        $parsed['group']['scope'] = $import['scope'];

        $repository = $this->container->make(AddonRepository::class);
        $group_id   = $repository->importFromExchange($parsed, $exchange);

        if ($group_id <= 0) {
            return new WP_REST_Response(['message' => __('Import failed.', 'dhyan-product-options')], 500);
        }

        $group = $repository->getGroupById($group_id);

        return new WP_REST_Response([
            'group'    => $group !== null ? $this->assignmentRules()->withStatus($group) : null,
            'warnings' => $import['warnings'],
        ], 201);
    }

    public function forProduct(WP_REST_Request $request): WP_REST_Response {
        $product_id = (int) $request->get_param('product_id');

        if (! self::isProductViewable($product_id)) {
            return new WP_REST_Response(['message' => __('Product not found.', 'dhyan-product-options')], 404);
        }

        $groups = $this->container->make(AddonRepository::class)->getForProduct($product_id);

        return new WP_REST_Response(['groups' => $groups], 200);
    }

    /**
     * The product route is public, so it answers only for products a visitor
     * could open on the storefront: published, or private for users allowed to
     * read private products. Store managers may look up any existing product.
     * Drafts, pending, scheduled and trashed products get the same 404 as a
     * missing ID, so the route does not reveal they exist.
     */
    public static function isProductViewable(int $product_id): bool {
        if ($product_id <= 0 || ! function_exists('wc_get_product')) {
            return false;
        }

        $product = wc_get_product($product_id);

        if (! is_object($product) || ! method_exists($product, 'get_status')) {
            return false;
        }

        if (current_user_can('manage_woocommerce')) {
            return true;
        }

        $status   = (string) $product->get_status();
        $viewable = $status === 'publish'
            || ($status === 'private' && current_user_can('read_private_products'));

        if (! $viewable) {
            return false;
        }

        // A variation is only as visible as its parent product.
        $parent_id = method_exists($product, 'get_parent_id') ? (int) $product->get_parent_id() : 0;

        return $parent_id > 0 ? self::isProductViewable($parent_id) : true;
    }

    /**
     * A variation sent with a product (price preview) must be a child of that
     * product and viewable itself. WooCommerce stores a disabled variation as
     * `private` and only sells a variation whose own status and whose parent
     * are published (WC_Product_Variation::variation_is_visible(),
     * WC_Product::is_viewable()); isProductViewable() applies the same rule.
     */
    public static function isVariationOfViewableProduct(int $variation_id, int $product_id): bool {
        if ($variation_id <= 0 || $product_id <= 0 || ! function_exists('wc_get_product')) {
            return false;
        }

        $variation = wc_get_product($variation_id);

        if (! is_object($variation) || ! method_exists($variation, 'get_parent_id')) {
            return false;
        }

        return (int) $variation->get_parent_id() === $product_id && self::isProductViewable($variation_id);
    }

    private function proGuard(): AuthoringGuard {
        return $this->container->make(AuthoringGuard::class);
    }

    /**
     * @return array<int, array<string, mixed>>|WP_Error
     */
    /**
     * @param array<string, mixed>|null $existing Stored group when updating.
     */
    private function sanitizeFieldsFromRequest(WP_REST_Request $request, AddonValidator $validator, ?array $existing = null): array|WP_Error {
        $params = (array) $request->get_json_params();
        $fields = $params['fields'] ?? [];

        if (! is_array($fields)) {
            return [];
        }

        // Stored price rows by field ID, only for fields of this group.
        $stored_pricing = [];

        foreach (is_array($existing['fields'] ?? null) ? $existing['fields'] : [] as $stored_field) {
            if (is_array($stored_field) && isset($stored_field['id'])) {
                $stored_pricing[ (int) $stored_field['id'] ] = is_array($stored_field['pricing'] ?? null) ? $stored_field['pricing'] : [];
            }
        }

        $sanitized = [];

        foreach ($fields as $index => $field) {
            if (! is_array($field)) {
                continue;
            }

            $clean = $validator->sanitizeFieldPayload($field);

            if ($clean === null) {
                $error = $validator->getLastError();

                if ($error !== null) {
                    return new WP_Error('saue_invalid_option_color', $error, ['status' => 422]);
                }

                continue;
            }

            $clean['sort_order'] = absint($field['sort_order'] ?? $index);

            $settings = $validator->sanitizeFieldSettings(
                is_array($field['settings'] ?? null) ? $field['settings'] : [],
                (string) ($clean['type'] ?? 'checkbox')
            );

            $pricing   = is_array($field['pricing'] ?? null) ? $field['pricing'] : [];
            $field_id  = isset($field['id']) ? (int) $field['id'] : 0;
            $clean_pricing = $validator->sanitizePricingPayload(
                $pricing,
                (string) ($clean['type'] ?? 'checkbox'),
                is_array($field['options'] ?? null) ? $field['options'] : [],
                $stored_pricing[ $field_id ] ?? null
            );

            // A price type this site cannot evaluate is never turned into a
            // fixed price (D-14A S4 decision C).
            $unavailable = $validator->getUnavailablePriceTypes();

            if ($unavailable !== []) {
                return new WP_Error(
                    'saue_price_type_unavailable',
                    sprintf(
                        /* translators: %s: price type key, e.g. formula */
                        __('The price type "%s" is not available on this site. Activate Dhyan Product Options Pro to use it, or choose a fixed or percentage price.', 'dhyan-product-options'),
                        $unavailable[0]
                    ),
                    ['status' => 422]
                );
            }

            $sanitized[] = array_merge($clean, [
                'settings_json' => wp_json_encode($settings) ?: '{}',
                'pricing'       => $clean_pricing,
                'conditions'    => $this->sanitizeConditionsFromField($field),
            ]);
        }

        return $sanitized;
    }

    private function assignmentRules(): AssignmentRules {
        return $this->container->make(AssignmentRules::class);
    }

    /**
     * HTTP 422 for a refused assignment list (P3 §4.3). `message` stays where
     * the admin app reads it; `code` and `data.field` let scripts branch.
     */
    public static function assignmentErrorResponse(AssignmentError $error): WP_REST_Response {
        return new WP_REST_Response([
            'code'    => $error->code,
            'message' => $error->message,
            'data'    => ['status' => 422, 'field' => 'assignments'],
        ], 422);
    }

    /**
     * Create-from-template accepts "assignments", or the older "scope" plus
     * "target_id" (AddonGroupDisplayOrderTest sends `scope: global`).
     *
     * @param array<string, mixed> $overrides
     */
    private static function templateAssignments(array $overrides): mixed {
        if (array_key_exists('assignments', $overrides)) {
            return $overrides['assignments'];
        }

        $scope = sanitize_key((string) ($overrides['scope'] ?? ''));

        return [[
            'target_type' => $scope,
            'target_id'   => $scope === 'global' ? null : ($overrides['target_id'] ?? null),
        ]];
    }

    /**
     * @param array<string, mixed> $field
     * @return array<string, mixed>|null
     */
    private function sanitizeConditionsFromField(array $field): ?array {
        $conditions = $field['conditions'] ?? null;

        if (! is_array($conditions) || ($conditions['rules'] ?? []) === []) {
            return null;
        }

        return $conditions;
    }
}
