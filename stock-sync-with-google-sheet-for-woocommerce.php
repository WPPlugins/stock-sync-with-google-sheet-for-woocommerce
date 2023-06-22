<?php
/**
 * Plugin Name:             Stock Sync with Google Sheet for WooCommerce
 * Plugin URI:              https://wppool.dev/stock-sync-with-google-sheet-for-woocommerce/
 * Description:             Sync your WooCommerce product stock with Google Sheets.
 * Version:                 3.1.1
 * Author:                  WPPOOL
 * Author URI:              https://wppool.dev/
 * Text Domain:             stock-sync-with-google-sheet-for-woocommerce
 * Domain Path:             /languages
 * WC requires at least:    3.0.0
 * WC tested up to:         3.6.0
 * License:                 GPLv2 or later
 * License URI:             http://www.gnu.org/licenses/gpl-2.0.html
 *
 * @package StockSyncWithGoogleSheetForWooCommerce
 * @since 1.0.0
 */

// Exit if accessed directly.
defined('ABSPATH') || exit;

// If not SSGSW_FILE defined, then define it.
if ( ! defined('SSGSW_FILE') ) {
	// File.
	define('SSGSW_FILE', __FILE__);

	// Version.
	define( 'SSGSW_VERSION', '3.1.1' );


	/**
	 * Loading base file
	 * If you are a developer, please don't change this file location
	 */
	if ( file_exists(dirname(__FILE__) . '/includes/boot.php') ) {
		require_once dirname(__FILE__) . '/includes/boot.php';
	}
}


/**
 * Manipulating the plugin code WILL NOT ALLOW you to use the premium features.
 * Please download the free version of the plugin from https://wordpress.org/plugins/stock-sync-with-google-sheet-for-woocommerce/
 * Powered by WPPOOL
 * https://wppool.dev/
 */
