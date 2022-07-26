<?php

/**
 * Class App
 * includes/class/App.php
 * Holds the main application logic  
 */

namespace StockSyncWithGoogleSheetForWooCommerce;

defined('ABSPATH') or die('No script kiddies please!');


if (!class_exists("\StockSyncWithGoogleSheetForWooCommerce\App")) {

    final class App
    {

        /**
         * Utilities Trait to use in all classes globally
         */
        use Utilities;

        public $wooCommerce = "woocommerce/woocommerce.php";

        public $ultimate = "stock-sync-with-google-sheet-for-woocommerce-ultimate/stock-sync-with-google-sheet-for-woocommerce-ultimate.php";

        /**
         * Default options
         */
        public function get_default_options()
        {
            $options = [
                'credentials' => [],
                'spreadsheet_url' => '',
                'spreadsheet_id' => '',

                'sheet_tab' => 'Sheet1',
                'sheet_id' => '',

                'setup_step' => 0,

                'add_products_from_sheet' => false,
                'freeze_headers' => false,

                'show_sku' => false,
                'show_short_description' => false,
                'show_product_category' => false,
                'show_total_sales' => false,
                'show_attributes' => true,

                'token' => '',
            ];

            return apply_filters('ssgsw_options', $options);
        }

        /**
         * Get options
         */
        public function get_options()
        {
            $ssgsw_options = [];
            foreach ($this->get_default_options() as $key => $value) {
                $ssgsw_options[$key] = ssgsw_get_option($key);
            }

            $ssgsw_options = (object) $ssgsw_options;
            return $ssgsw_options;
        }

        /**
         * Is WooCommerce installed? 
         */
        public function is_woocommerce_installed()
        {
            // Check if WooCommerce is installed in plugin folder
            if (file_exists(WP_PLUGIN_DIR . '/' . $this->wooCommerce)) {
                return true;
            }

            return false;
        }

        /**
         * Is WooCommerce activated? 
         */
        public function is_woocommerce_activated()
        {
            // Check if WooCommerce is activated
            if (in_array( $this->wooCommerce , apply_filters('active_plugins', get_option('active_plugins')))) {
                return true;
            }

            return false;
        }

        /**
         * Is Ultimate version installed
         */
        public function is_ultimate_installed()
        {
            // Check if Ultimate is installed in plugin folder
            if (file_exists(WP_PLUGIN_DIR . '/' .  $this->ultimate)) {
                return true;
            }

            return false;
        }

        /**
         * Is Ultimate activated? 
         */
        public function is_ultimate_activated()
        {
            // Check if Ultimate is activated
            if ($this->is_ultimate_installed() && in_array( $this->ultimate , apply_filters('active_plugins', get_option('active_plugins')))) {
                return true;
            }

            return false;
        }

        /**
         * Is Ultimate License activated?  
         */
        public function is_ultimate_license_activated()
        { 
            return $this->is_ultimate_installed() && $this->is_ultimate_activated() && apply_filters( 'is_ssgsw_license_active', false);
        }

        /**
         * IF Setup Complete 
         */

        public function is_setup_complete()
        {
            $options = $this->get_options();
            return $options->setup_step >= 5;
        }

        /**
         * If Plugin Ready to use 
         */

        public function is_plugin_ready()
        {
            $options = $this->get_options();

            if(!$options) {
                return new \Exception( __('Setup not complete yet', SSGSW_TEXT_DOMAIN) ); 
            }

            if(empty($options->credentials)){
                return new \Exception( __('Credentials not set', SSGSW_TEXT_DOMAIN) );
            }

            if(empty($options->spreadsheet_url)){
                return new \Exception( __('Spreadsheet URL not set', SSGSW_TEXT_DOMAIN) ); 
            }

            if(empty($options->sheet_tab)){
                return new \Exception( __('Sheet tab not set', SSGSW_TEXT_DOMAIN) );
            } 

            if (!$this->is_woocommerce_activated()) {
                return new \Exception( __('WooCommerce not activated', SSGSW_TEXT_DOMAIN) );
            }
 
            return true;
        }

        /**
         * Localized Scripts 
         */

        public function localized_script()
        {
            $script_file = plugin_dir_path( SSGSW_FILE ) . '/public/js/AppsScript.js';
            $script = "";

            if(file_exists($script_file)) {
                $script = file_get_contents($script_file); 
            }

            $keys = [
                'ajax_url' => admin_url('admin-ajax.php'),
                'site_url' => site_url(),
                'nonce' => wp_create_nonce('ssgsw_nonce'),
                'is_ultimate_license_activated' => $this->is_ultimate_license_activated(),
                'is_ultimate_installed' => $this->is_ultimate_installed(),
                'is_woocommerce_activated' => $this->is_woocommerce_activated(),
                'is_woocommerce_installed' => $this->is_woocommerce_installed(),
                'is_setup_complete' => $this->is_setup_complete(),
                'is_plugin_ready' => $this->is_plugin_ready(),
                'options' => $this->get_options(),
                'public_url' => SSGSW_PUBLIC,
                'apps_script' => $script,
                'currentScreen' => get_current_screen(),
                'limit' => apply_filters('ssgsw_product_limit', 20)
            ];

            return apply_filters('ssgsw_localized_script', $keys);
        }

        /**
         * Reset options 
         */

        public function reset_options($force = false)
        {
            $options = $this->get_default_options();

            foreach ($options as $key => $value) {

                if ($force) {
                    delete_option(SSGSW_PREFIX . $key);
                }

                add_option(SSGSW_PREFIX . $key, $value);
            }
            return true;
        }


        /** 
         * All product columns
         */

        public function get_product_columns()
        {
            $columns = [
                'ID' => [
                    'label' => __('ID', 'ssgsw'),
                    'type' => 'number',
                    'description' => __('Product ID', 'ssgsw'),
                    'required' => true,
                ],
                'post_type' => 'Type',
                'post_title' => 'Name',
                'stock_status' => 'Stock Status',
                'post_excerpt' => 'Short description',
                'regular_price' => 'Regular Price',
                'sale_price' => 'Sale Price',
                'category' => 'Category',
                'sales' => 'Sales',
            ];

            return apply_filters('ssgsw_product_columns', $columns);
        }

        /**
         * Activate WooCommerce
         */
        public function activate_WooCommerce()
        {


            define('WP_ADMIN', TRUE);
            define('WP_NETWORK_ADMIN', TRUE); // Need for Multisite
            define('WP_USER_ADMIN', TRUE);


            $woocoomerce = ABSPATH . 'wp-content/plugins/woocommerce/woocommerce.php';

            if (file_exists($woocoomerce)) {


                require_once ABSPATH . 'wp-load.php';
                require_once ABSPATH . 'wp-admin/includes/admin.php';
                require_once ABSPATH . 'wp-admin/includes/upgrade.php';
                require_once ABSPATH . 'wp-admin/includes/plugin.php';



                activate_plugin($woocoomerce);
            } else {

                require_once(ABSPATH . 'wp-admin/includes/plugin-install.php');
                require_once(ABSPATH . 'wp-admin/includes/class-wp-upgrader.php');
                require_once(ABSPATH . 'wp-admin/includes/class-wp-ajax-upgrader-skin.php');
                require_once(ABSPATH . 'wp-admin/includes/class-plugin-upgrader.php');


                // Get Plugin Info
                $api = plugins_api(
                    'plugin_information',
                    array(
                        'slug' => 'woocommerce',
                        'fields' => array(
                            'short_description' => false,
                            'sections' => false,
                            'requires' => false,
                            'rating' => false,
                            'ratings' => false,
                            'downloaded' => false,
                            'last_updated' => false,
                            'added' => false,
                            'tags' => false,
                            'compatibility' => false,
                            'homepage' => false,
                            'donate_link' => false,
                        ),
                    )
                );
                $skin     = new \WP_Ajax_Upgrader_Skin();
                $upgrader = new \Plugin_Upgrader($skin);
                $upgrader->install($api->download_link);
                activate_plugin($woocoomerce);
            }

            return 1;
        }
    }
}
