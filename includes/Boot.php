<?php

/**
 * Base file for Stock Sync With Google Sheet For WooCommerce
 * Since 1.2.2
 */
defined('ABSPATH') or die('No script kiddies please!');

/**
 * Optional development mode
 */
define("SSGSW_DEBUG", false);

/**
 * Required constants for the plugin
 */
define('SSGSW_PREFIX', 'ssgsw_');
define('SSGSW_TEXT_DOMAIN', 'stock-sync-with-google-sheet-for-woocommerce');

define('SSGSW_PATH', plugin_dir_path(SSGSW_FILE));
define('SSGSW_URL', plugin_dir_url(SSGSW_FILE));

define('SSGSW_INCLUDES', SSGSW_PATH . 'includes/');
define('SSGSW_TEMPLATES', SSGSW_PATH . 'templates/');
define('SSGSW_PUBLIC', SSGSW_URL . 'public/');

/**
 * Requiring composer generated autoload file 
 */

if (file_exists(SSGSW_PATH . 'vendor/autoload.php')) {
    require_once SSGSW_PATH . 'vendor/autoload.php';
}


/**
 * Common functions outside OOP
 */
if (file_exists(SSGSW_INCLUDES . 'helper/Functions.php')) {
    require_once SSGSW_INCLUDES . 'helper/Functions.php';
}
if (file_exists(SSGSW_INCLUDES . 'helper/Utilities.php')) {
    require_once SSGSW_INCLUDES . 'helper/Utilities.php';
}
if (file_exists(SSGSW_INCLUDES . 'helper/wppool.product.php')) {
    require_once SSGSW_INCLUDES . 'helper/wppool.product.php';
}
if (file_exists(SSGSW_INCLUDES . 'appsero/Client.php')) {
    require_once SSGSW_INCLUDES . 'appsero/Client.php';
}


/**
 * Required classes
 */ 
if (file_exists(SSGSW_INCLUDES . 'classes/Base.php')) {
    require_once SSGSW_INCLUDES . 'classes/Base.php';
} 
if (file_exists(SSGSW_INCLUDES . 'classes/App.php')) {
    require_once SSGSW_INCLUDES . 'classes/App.php';
} 
if (file_exists(SSGSW_INCLUDES . 'classes/Install.php')) {
    require_once SSGSW_INCLUDES . 'classes/Install.php';
}
if (file_exists(SSGSW_INCLUDES . 'classes/Hooks.php')) {
    require_once SSGSW_INCLUDES . 'classes/Hooks.php';
}
if (file_exists(SSGSW_INCLUDES . 'classes/API.php')) {
    require_once SSGSW_INCLUDES . 'classes/API.php';
}
if (file_exists(SSGSW_INCLUDES . 'classes/Ajax.php') && wp_doing_ajax()) {
    require_once SSGSW_INCLUDES . 'classes/Ajax.php';
}
