<?php

/**
 * Abstract Class Base
 * includes/class/Base.php
 * Base class of the plugin 
 */

namespace StockSyncWithGoogleSheetForWooCommerce;

defined('ABSPATH') or die('No script kiddies please!');

if (!class_exists("\StockSyncWithGoogleSheetForWooCommerce\Base")) {

    abstract class Base
    {
        /**
         * Utilities Trait to use in all classes globally
         */
        use Utilities;

        /**
         * Instance of the Core App
         */
        protected $app = null;

        public static  $instance = null;


        /**
         * Ajax constructor.
         */
        public function __construct()
        {
            $this->app = new App();
        }
 
    }
}
