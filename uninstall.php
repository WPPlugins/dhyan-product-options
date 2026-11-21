<?php
/**
 * Uninstall handler: drops add-on data only if the merchant ticked
 * "remove data on uninstall" (Core\Installer::uninstall()).
 *
 * @package SmartAddOns\Core
 */

declare(strict_types=1);

defined('WP_UNINSTALL_PLUGIN') || exit;

if (! defined('SAUE_CORE_DIR')) {
    define('SAUE_CORE_DIR', plugin_dir_path(__FILE__));
}

if (file_exists(SAUE_CORE_DIR . 'vendor/autoload.php')) {
    require_once SAUE_CORE_DIR . 'vendor/autoload.php';
}

\SmartAddOns\Core\Core\Installer::uninstall();
