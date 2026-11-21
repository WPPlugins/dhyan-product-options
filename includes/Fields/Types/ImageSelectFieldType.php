<?php
/**
 * Image swatch selection field type.
 *
 * @package SmartAddOns\Core\Fields\Types
 */

declare(strict_types=1);

namespace SmartAddOns\Core\Fields\Types;

use SmartAddOns\Core\Fields\AbstractOptionFieldType;

defined('ABSPATH') || exit;

class ImageSelectFieldType extends AbstractOptionFieldType {

    public function type(): string {
        return 'image_select';
    }

    public function adminSchema(): array {
        return array_merge(
            $this->baseAdminSchema(__('Image selection', 'dhyan-product-options'), true),
            [
                'supports_option_images' => true,
                'supports_option_colors' => true,
            ]
        );
    }
}
