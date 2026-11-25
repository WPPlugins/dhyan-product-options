<?php
/**
 * A refused assignment list: the error code and message P3 §4.3 defines.
 * REST answers it with HTTP 422 (AddonsController::assignmentErrorResponse()).
 *
 * @package SmartAddOns\Core\Addons
 */

declare(strict_types=1);

namespace SmartAddOns\Core\Addons;

defined('ABSPATH') || exit;

final class AssignmentError {

    // Not readonly: the plugin supports PHP 8.0.
    public function __construct(
        public string $code,
        public string $message
    ) {}

    public static function required(): self {
        return new self(
            'saue_assignments_required',
            __('Choose where this group appears: one or more products, one or more categories, or all products. Send them in "assignments".', 'dhyan-product-options')
        );
    }

    public static function invalid(): self {
        return new self(
            'saue_assignments_invalid',
            __('"assignments" must be a list of objects with "target_type" and "target_id".', 'dhyan-product-options')
        );
    }

    public static function typeInvalid(string $type): self {
        return new self(
            'saue_assignment_type_invalid',
            sprintf(
                /* translators: %s: the assignment type that was sent */
                __('Unknown assignment type "%s". Use "product", "category" or "global".', 'dhyan-product-options'),
                $type
            )
        );
    }

    public static function targetRequired(string $type): self {
        return new self(
            'saue_assignment_target_required',
            $type === 'category'
                ? __('Choose a category for this group.', 'dhyan-product-options')
                : __('Choose a product for this group.', 'dhyan-product-options')
        );
    }

    public static function targetNotFound(string $type, int $target_id): self {
        return new self(
            'saue_assignment_target_not_found',
            $type === 'category'
                /* translators: %d: category ID */
                ? sprintf(__('Category #%d does not exist.', 'dhyan-product-options'), $target_id)
                /* translators: %d: product ID */
                : sprintf(__('Product #%d does not exist.', 'dhyan-product-options'), $target_id)
        );
    }

    public static function globalExclusive(): self {
        return new self(
            'saue_assignment_global_exclusive',
            __('A group shown on all products cannot also be assigned to products or categories.', 'dhyan-product-options')
        );
    }

    public static function mixedTypes(): self {
        return new self(
            'saue_assignment_mixed_types',
            __('Assign a group to products or to categories, not both.', 'dhyan-product-options')
        );
    }

    public static function scopeMismatch(string $scope, string $assignments): self {
        return new self(
            'saue_scope_mismatch',
            sprintf(
                /* translators: 1: the scope that was sent, 2: the scope the assignments give */
                __('The scope "%1$s" does not match the assignments (%2$s). Send matching values, or leave "scope" out.', 'dhyan-product-options'),
                $scope,
                $assignments
            )
        );
    }

    public static function needsAssignment(): self {
        return new self(
            'saue_group_needs_assignment',
            __('This group is not assigned to any product, category or to all products, so it cannot be made live. Choose where it appears first.', 'dhyan-product-options')
        );
    }
}
