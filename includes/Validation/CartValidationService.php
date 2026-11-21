<?php
/**
 * Validates add-on selections before they enter the cart.
 *
 * @package SmartAddOns\Core\Validation
 */

declare(strict_types=1);

namespace SmartAddOns\Core\Validation;

use SmartAddOns\Core\Extensions\GroupResolverInterface;
use SmartAddOns\Core\Addons\AddonRepository;
use SmartAddOns\Core\Fields\Contracts\ValidationResult;
use SmartAddOns\Core\Rules\RuleEngine;
use SmartAddOns\Core\Upload\UploadSession;
use SmartAddOns\Core\WooCommerce\PriceCalculator;

defined('ABSPATH') || exit;

class CartValidationService {

    /**
     * @param GroupResolverInterface|null $resolvers Registered group resolvers (A/B); null = none.
     */
    public function __construct(
        private AddonRepository $repository,
        private StorefrontValidator $validator,
        private RuleEngine $rule_engine,
        private PriceCalculator $price_calculator,
        private ?GroupResolverInterface $resolvers = null
    ) {}

    /**
     * @param array<int|string, mixed> $submitted
     * @param array<int, string>       $ab_assignments test_id => a|b posted with the add-to-cart request
     */
    public function validate(
        int $product_id,
        array $submitted,
        int $variation_id = 0,
        int $quantity = 1,
        array $ab_assignments = []
    ): ValidationResult {
        // The shopper's own A/B variant only: the other group's required
        // fields must not block their add-to-cart, and its fields must not
        // be accepted from them.
        $groups           = $this->repository->getForVisitor($product_id, $ab_assignments, $submitted);
        $all_fields_by_id = $this->rule_engine->indexFields($groups);

        if ($all_fields_by_id === [] && $submitted !== []) {
            return ValidationResult::invalid([
                '_form' => __('Invalid add-on field submitted.', 'dhyan-product-options'),
            ]);
        }

        foreach ($submitted as $field_id => $value) {
            $field_id = (int) $field_id;

            if ($field_id <= 0 || ! isset($all_fields_by_id[ $field_id ])) {
                return ValidationResult::invalid([
                    '_form' => __('Invalid add-on field submitted.', 'dhyan-product-options'),
                ]);
            }

            if (! $this->rule_engine->shouldShowField($all_fields_by_id[ $field_id ], $submitted, $all_fields_by_id)) {
                return ValidationResult::invalid([
                    '_form' => __('Invalid add-on field submitted.', 'dhyan-product-options'),
                ]);
            }
        }

        $visible_groups   = $this->rule_engine->filterVisibleGroups($groups, $submitted);
        $visible_field_ids = $this->indexFieldIds($visible_groups);
        $errors           = [];
        $context          = $this->validationContext($product_id);

        foreach ($visible_field_ids as $field_id) {
            $field  = $all_fields_by_id[ $field_id ];
            $value  = $submitted[ $field_id ] ?? $submitted[ (string) $field_id ] ?? $this->defaultValue($field);
            $result = $this->validator->validateField($field, $value, $context);

            if (! $result->isValid()) {
                $errors = array_merge($errors, $result->errors());
            }
        }

        if ($errors === []) {
            $errors = array_merge(
                $errors,
                $this->validateQuantityPricing($product_id, $variation_id, $visible_groups, $submitted, max(1, $quantity))
            );
        }

        return $errors === []
            ? ValidationResult::valid()
            : ValidationResult::invalid($errors);
    }

    /**
     * Rejects a submission if a selected, priced option has no pricing tier
     * covering the given quantity — the previous behavior silently priced
     * such a selection at $0 instead of blocking it.
     *
     * @param array<int, array<string, mixed>> $visible_groups
     * @param array<int|string, mixed>         $submitted
     * @return array<string, string>
     */
    private function validateQuantityPricing(
        int $product_id,
        int $variation_id,
        array $visible_groups,
        array $submitted,
        int $quantity
    ): array {
        $lookup_id = $variation_id > 0 ? $variation_id : $product_id;
        $product   = wc_get_product($lookup_id);

        if (! $product instanceof \WC_Product) {
            return [];
        }

        $fields = [];

        foreach ($visible_groups as $group) {
            foreach ($group['fields'] ?? [] as $field) {
                $fields[] = $field;
            }
        }

        $result = $this->price_calculator->calculate(
            ['price' => (float) $product->get_price('edit'), 'fields' => $fields],
            $submitted,
            $quantity
        );

        $errors = [];

        foreach ($result['quantity_pricing_errors'] ?? [] as $issue) {
            $errors[ 'field_' . $issue['field_id'] ] = $this->formatQuantityPricingError($issue);
        }

        return $errors;
    }

    /**
     * @param array{field_id: int, label: string, min_quantity: int|null, max_quantity: int|null} $issue
     */
    private function formatQuantityPricingError(array $issue): string {
        $label = $issue['label'] !== '' ? $issue['label'] : __('This add-on', 'dhyan-product-options');
        $min   = $issue['min_quantity'];
        $max   = $issue['max_quantity'];

        if ($min !== null && $max !== null) {
            return sprintf(
                /* translators: 1: add-on label, 2: minimum quantity, 3: maximum quantity */
                __('%1$s is only available for quantities between %2$d and %3$d.', 'dhyan-product-options'),
                $label,
                $min,
                $max
            );
        }

        if ($min !== null) {
            return sprintf(
                /* translators: 1: add-on label, 2: minimum quantity */
                __('%1$s requires a minimum quantity of %2$d.', 'dhyan-product-options'),
                $label,
                $min
            );
        }

        if ($max !== null) {
            return sprintf(
                /* translators: 1: add-on label, 2: maximum quantity */
                __('%1$s is only available up to a quantity of %2$d.', 'dhyan-product-options'),
                $label,
                $max
            );
        }

        return sprintf(
            /* translators: %s: add-on label */
            __('%s is not available at the selected quantity.', 'dhyan-product-options'),
            $label
        );
    }

    /**
     * Resolver context (today: A/B assignments) to store on the cart item
     * and order item, as decided by the registered group resolvers. Empty
     * when no resolver is registered.
     *
     * @param array<int, string>       $ab_assignments Sanitized posted context.
     * @param array<int|string, mixed> $submitted
     * @return array<int, string>
     */
    public function abAssignments(int $product_id, array $ab_assignments = [], array $submitted = []): array {
        if ($this->resolvers === null) {
            return [];
        }

        return $this->resolvers->attribution(
            $this->repository->getForVisitor($product_id, $ab_assignments, $submitted),
            $ab_assignments
        );
    }

    /**
     * Normalizes the untrusted resolver context (`saue_ab`) posted with a
     * product form or read back from cart / order data.
     *
     * @return array<int, string>
     */
    public function sanitizeContext(mixed $raw): array {
        return $this->resolvers?->sanitizeContext($raw) ?? [];
    }

    /**
     * @param array<int|string, mixed> $submitted
     * @param array<int, string>       $ab_assignments test_id => a|b posted with the add-to-cart request
     * @return array<int, mixed>
     */
    public function sanitizeSubmission(int $product_id, array $submitted, array $ab_assignments = []): array {
        $groups           = $this->repository->getForVisitor($product_id, $ab_assignments, $submitted);
        $all_fields_by_id = $this->rule_engine->indexFields($groups);
        $visible_groups   = $this->rule_engine->filterVisibleGroups($groups, $submitted);
        $visible_field_ids = $this->indexFieldIds($visible_groups);
        $clean            = [];

        foreach ($submitted as $field_id => $value) {
            $field_id = (int) $field_id;

            if ($field_id <= 0 || ! isset($all_fields_by_id[ $field_id ])) {
                continue;
            }

            if (! in_array($field_id, $visible_field_ids, true)) {
                continue;
            }

            if (! $this->rule_engine->shouldShowField($all_fields_by_id[ $field_id ], $submitted, $all_fields_by_id)) {
                continue;
            }

            $clean[ $field_id ] = $this->validator->sanitizeField($all_fields_by_id[ $field_id ], $value);
        }

        return $clean;
    }

    /**
     * @param array<int, array<string, mixed>> $groups
     * @return array<int, int>
     */
    private function indexFieldIds(array $groups): array {
        $ids = [];

        foreach ($groups as $group) {
            foreach ($group['fields'] ?? [] as $field) {
                if (! is_array($field)) {
                    continue;
                }

                $field_id = (int) ($field['id'] ?? 0);

                if ($field_id > 0) {
                    $ids[] = $field_id;
                }
            }
        }

        return $ids;
    }

    /**
     * @param array<string, mixed> $field
     */
    private function defaultValue(array $field): mixed {
        $type = (string) ($field['type'] ?? '');

        if ($type === 'checkbox_group') {
            return [];
        }

        return $type === 'checkbox' ? '0' : '';
    }

    /**
     * @return array<string, mixed>
     */
    private function validationContext(int $product_id): array {
        unset($product_id);

        // Same server-side source as UploadController, so upload tokens match.
        $session_id = UploadSession::currentId();

        return [
            'session_id' => $session_id,
        ];
    }
}
