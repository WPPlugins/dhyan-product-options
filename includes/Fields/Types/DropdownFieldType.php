<?php
/**
 * Dropdown option field type.
 *
 * @package SmartAddOns\Core\Fields\Types
 */

declare(strict_types=1);

namespace SmartAddOns\Core\Fields\Types;

use SmartAddOns\Core\Fields\AbstractOptionFieldType;

defined('ABSPATH') || exit;

class DropdownFieldType extends AbstractOptionFieldType {

    public function type(): string {
        return 'dropdown';
    }

    public function adminSchema(): array {
        return $this->baseAdminSchema(__('Dropdown', 'dhyan-product-options'), true);
    }
}
