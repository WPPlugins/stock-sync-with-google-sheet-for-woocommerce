<?php

/**
 * Class Ajax
 * includes/class/Ajax.php
 * Handles the ajax requests
 */

namespace StockSyncWithGoogleSheetForWooCommerce;

defined('ABSPATH') or die('No script kiddies please!');

if (!class_exists("\StockSyncWithGoogleSheetForWooCommerce\Ajax")) {

    final class Ajax extends Base
    {


        /**
         * Singleton mode
         */
        public static $instance = null;



        /**
         * Ajax init
         */
        static public function init()
        {
            if (!self::$instance) {
                self::$instance = new self();
            }
            self::$instance->add_ajax_actions();
        }


        /**
         * Add ajax actions
         */
        public function add_ajax_actions()
        {
            $actions = [
                'update_options' => [$this, 'update_options_callback'],
                'reset_options' => [$this, 'reset_options_callback'],
                'init_sheet' => [$this,  'init_sheet_callback'],
                'sync_sheet' => [$this, 'sync_sheet_callback'],
                'reset_sheet' => [$this, 'reset_sheet_callback'],
                'activate_WooCommerce' =>  [$this, 'activate_WooCommerce_callback'],
            ];

            foreach ($actions as $action => $callback) {

                add_action('wp_ajax_' . SSGSW_PREFIX . $action, $callback);

                /**
                 * For development mode 
                 */
                if ($this->is_development_mode())
                    add_action('wp_ajax_nopriv_' . SSGSW_PREFIX . $action, $callback);
            }
        }

        /**
         * Check nonce
         */
        public function check_nonce()
        {
            if (defined("SSGSW_DEBUG") && SSGSW_DEBUG === true) {
                return true;
            }

            $body = $this->get_body();
            $_wpnonce = $body->_wpnonce;
            if (!wp_verify_nonce($_wpnonce, 'ssgsw_none')) {
                $this->send_json(false, 'Invalid nonce');
            }
        }

        /**
         * Check permission
         */

        public function check_permission()
        {
            if (defined("SSGSW_DEBUG") && SSGSW_DEBUG === true) {
                return true;
            }

            if (!current_user_can('manage_options')) {
                $this->send_json(false, 'You do not have permission to do this');
            }
        }

        /**
         * Save options callback
         */
        public function update_options_callback()
        {

            $this->check_nonce();
            $this->check_permission();

            /**
             * Get body from request
             */

            $body = $this->get_body();

            if (!isset($body->options)) {
                $this->send_json(false, __("Options not set", SSGSW_TEXT_DOMAIN));
            }

            $option_keys = array_keys($this->app->get_default_options());

            foreach ($option_keys as $key) {
                $value = $body->options[$key] ?? null;

                if (isset($value)) {
                    ssgsw_update_option($key, $value);
                }
            }

            $this->send_json(true, $body, __("Options saved", SSGSW_TEXT_DOMAIN));
        }

        /**
         * Reset options callback
         */

        public function reset_options_callback()
        {
            $this->check_nonce();
            $this->check_permission();

            $this->app->reset_options(true);

            $this->send_json(true, __("Options reset", SSGSW_TEXT_DOMAIN));
        }

        /**
         * Check sheet access callback
         */

        public function init_sheet_callback()
        {
            $this->check_nonce();
            $this->check_permission();

            $this->load_model('Sheet');



            try {

                $sheet = new Sheet;

                $sheet_initialized = $sheet->initialize();             
 
                if ($sheet_initialized) {
                    $this->send_json(true, __("Sheet initialized", SSGSW_TEXT_DOMAIN));
                } else {
                    ssgsw_update_option('setup_step', 3);
                    $this->send_json(false, $sheet_initialized);
                }
            } catch (\Throwable $e) {
                ssgsw_update_option('setup_step', 3);
                $this->send_json(false, $e->getMessage());
            }
        }

        /**
         * Update sheet callback
         */

        public function sync_sheet_callback()
        {
            $this->check_nonce();
            $this->check_permission();

            $this->load_model('Product');

            $product = new Product;
            $column = new Column;

            try {
                $update = $product->sync_all();

 
                $this->send_json(true, $product->get_all_products());

                if ($update) {
                    $this->send_json(true, __("Sheet updated", SSGSW_TEXT_DOMAIN));
                } else {
                    $this->send_json(false, $update);
                }
            } catch (\Exception $e) {
                $this->send_json(false, $e->getMessage());
            }
        }

        /**
         * Reset sheet callback
         */

        public function reset_sheet_callback()
        {
            $this->check_nonce();
            $this->check_permission();

            $this->load_model('Sheet');
            $sheet = new Sheet;

            $reset = $sheet->reset_sheet();

            $this->send_json(true, $reset);

            if ($reset === true) {
                $this->send_json(true, __("Sheet reset", SSGSW_TEXT_DOMAIN));
            } else {
                $this->send_json(false, $reset);
            }
        }

        /**
         * Activate WooCommerce callback
         */

        public function activate_WooCommerce_callback()
        {
            $response = $this->app->activate_WooCommerce();

            $this->send_json($response,  $response ? __("WooCommerce activated", SSGSW_TEXT_DOMAIN) : __("WooCommerce not activated", SSGSW_TEXT_DOMAIN));
        }
    }

    /**
     * Initialize Ajax
     */

    Ajax::init();
}
