<?php
/**
 * Registry of authoring policies consulted by AuthoringGuard.
 *
 * @package SmartAddOns\Core\Extensions
 */

declare(strict_types=1);

namespace SmartAddOns\Core\Extensions;

defined('ABSPATH') || exit;

class AuthoringPolicyRegistry {

    /** @var list<AuthoringPolicyInterface> */
    private array $policies = [];

    public function register(AuthoringPolicyInterface $policy): void {
        $this->policies[] = $policy;
    }

    /**
     * @return list<AuthoringPolicyInterface>
     */
    public function all(): array {
        return $this->policies;
    }
}
