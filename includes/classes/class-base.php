<?php

/**
 * Base class for FlexStock.
 *
 * @package StockSyncWithGoogleSheetForWooCommerce
 * @since   1.0.0
 */
// Namespace.
namespace StockSyncWithGoogleSheetForWooCommerce;

// Exit if accessed directly.
defined('ABSPATH') || exit();

if ( ! class_exists('\StockSyncWithGoogleSheetForWooCommerce\Base') ) {

	abstract class Base {

		use Utilities;

		protected $app = null;

		public static $instance = null;

		public function __construct() {
			$this->app = new App();
		}
	}
}
