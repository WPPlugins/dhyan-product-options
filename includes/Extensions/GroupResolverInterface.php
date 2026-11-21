<?php
/**
 * Rewrites the list of groups resolved for a product before visibility and
 * translation are applied. The Pro module registers the A/B test resolver
 * (keeps one variant per test).
 *
 * @package SmartAddOns\Core\Extensions
 */

declare(strict_types=1);

namespace SmartAddOns\Core\Extensions;

defined('ABSPATH') || exit;

interface GroupResolverInterface {

    /**
     * Visitor-independent resolution (product page HTML, public product
     * route, pricing, order formatting). Must be safe to page-cache.
     *
     * @param array<int, array<string, mixed>> $groups
     * @return array<int, array<string, mixed>>
     */
    public function resolve(array $groups, int $product_id): array;

    /**
     * Resolution for one shopper (add-to-cart validation).
     *
     * @param array<int, array<string, mixed>> $groups
     * @param array<int, string>               $assignments Extension context posted with the form.
     * @param array<int|string, mixed>         $submitted   field_id => value.
     * @return array<int, array<string, mixed>>
     */
    public function resolveForVisitor(array $groups, array $assignments = [], array $submitted = []): array;

    /**
     * Normalizes the untrusted resolver context posted with the product form
     * (`saue_ab`) or read back from cart item data and order item meta. The
     * core stores and passes it on without knowing what it means. Return only
     * entries this resolver understands; [] when none.
     *
     * Added in D-14A S3a (ExtensionApi VERSION stays 1: no released
     * implementer outside this plugin).
     *
     * @return array<int, string>
     */
    public function sanitizeContext(mixed $raw): array;

    /**
     * The context to record on the shopper's cart and order item, given the
     * groups resolved for them and the context they posted. [] when nothing
     * should be recorded.
     *
     * @param array<int, array<string, mixed>> $resolved_groups As returned by resolveForVisitor().
     * @param array<int, string>               $context         Sanitized posted context.
     * @return array<int, string>
     */
    public function attribution(array $resolved_groups, array $context): array;
}
