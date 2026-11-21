<?php
/**
 * Radio button option field type.
 *
 * @package SmartAddOns\Core\Fields\Types
 */

declare(strict_types=1);

namespace SmartAddOns\Core\Fields\Types;

use SmartAddOns\Core\Fields\AbstractOptionFieldType;

defined('ABSPATH') || exit;

class RadioFieldType extends AbstractOptionFieldType {

    public function type(): string {
        return 'radio';
    }

    public function adminSchema(): array {
        return $this->baseAdminSchema(__('Radio', 'dhyan-product-options'), true);
    }
}
