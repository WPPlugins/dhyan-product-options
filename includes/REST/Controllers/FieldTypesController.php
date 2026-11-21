<?php
/**
 * REST controller for registered field types.
 *
 * @package SmartAddOns\Core\REST\Controllers
 */

declare(strict_types=1);

namespace SmartAddOns\Core\REST\Controllers;

use SmartAddOns\Core\Core\Container;
use SmartAddOns\Core\Fields\FieldTypeRegistry;
use WP_REST_Response;

defined('ABSPATH') || exit;

class FieldTypesController {

    public function __construct(private Container $container) {}

    public function index(): WP_REST_Response {
        $registry = $this->container->make(FieldTypeRegistry::class);

        return new WP_REST_Response(
            ['field_types' => $registry->toAdminList()],
            200
        );
    }
}
