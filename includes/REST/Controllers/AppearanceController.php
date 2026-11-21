<?php
/**
 * Appearance settings REST controller.
 *
 * @package SmartAddOns\Core\REST\Controllers
 */

declare(strict_types=1);

namespace SmartAddOns\Core\REST\Controllers;

use SmartAddOns\Core\Appearance\AppearanceCssGenerator;
use SmartAddOns\Core\Appearance\AppearanceSanitizer;
use SmartAddOns\Core\Appearance\AppearanceSettings;
use SmartAddOns\Core\Core\Container;
use WP_REST_Request;
use WP_REST_Response;

defined('ABSPATH') || exit;

class AppearanceController {

    public function __construct(private Container $container) {}

    public function get(WP_REST_Request $request): WP_REST_Response {
        $settings = AppearanceSettings::get();

        return new WP_REST_Response([
            'settings' => $settings,
            'css'      => AppearanceCssGenerator::render($settings),
        ], 200);
    }

    public function update(WP_REST_Request $request): WP_REST_Response {
        $payload = $request->get_json_params();

        if (! is_array($payload)) {
            $payload = [];
        }

        $sanitizer = new AppearanceSanitizer();
        $settings  = $sanitizer->sanitize($payload);

        AppearanceSettings::save($settings);

        return new WP_REST_Response([
            'settings' => $settings,
            'css'      => AppearanceCssGenerator::render($settings),
        ], 200);
    }
}
