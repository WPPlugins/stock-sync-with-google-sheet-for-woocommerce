<?php

/**
 * Trait Utilities
 * includes/helper/Utilities.php
 * Utilities Trait to use in all classes globally 
 */

namespace StockSyncWithGoogleSheetForWooCommerce;

defined('ABSPATH') or die('No script kiddies please!');


if (!trait_exists('\StockSyncWithGoogleSheetForWooCommerce\Utilities')) {

    trait Utilities
    {
 
        /**
         * Is Development Mode 
         */

        public function is_development_mode()
        {
            return (defined('SSGSW_DEBUG') && SSGSW_DEBUG === true);
        }

        /**
         * Log message
         */
        public function log($message)
        {
            if (!$this->is_development_mode()) {
                return;
            }

            $args = func_get_args();

            foreach ($args as $arg) {
                if (is_array($arg) || is_object($arg)) {
                    error_log(print_r($arg, true));
                } else {
                    error_log($arg);
                }
            }
        }

        /**
         * Debug message
         */
        public function debug()
        {
            if (!$this->is_development_mode()) {
                return;
            }

            $args = func_get_args();

            echo '<pre>';
            foreach ($args as $arg) {
                if (is_array($arg) || is_object($arg)) {
                    print_r($arg);
                } else {
                    var_dump($arg);
                }
            }
            echo '</pre>';
        }


        /**
         * Send json response
         */
        public function send_json($success, $data = null)
        {
            $response = [
                'success' => $success,
            ];

            if ($data) {
                if (is_array($data) || is_object($data)) {
                    $response['data'] = $data;
                } else {
                    $response['message'] = $data;
                }
            }

            wp_send_json($response, 200);
            wp_die();
        }

        /**
         * Recursive sanitizer  
         */

        public function sanitize($array)
        {
            foreach ($array as $key => $value) {
                if (is_array($value)) {
                    $array[$key] = $this->sanitize($value);
                } else {
                    $array[$key] = sanitize_text_field($value);
                }
            }

            return $array;
        }

        /**
         * get request body  
         */

        public function get_body()
        {
            $inputs = json_decode(file_get_contents('php://input') , true);
            
            if (is_array($inputs)) {
                return (object) $this->sanitize($inputs);
            }

            return (object) [];
        }


        /**
         * Load a template file
         *
         * @param string $template
         * @param array $data
         * @return void
         */
        public function load_template($template, $data = [])
        {
            if (file_exists(SSGSW_TEMPLATES . $template . '.php')) {
                extract($data);
                include SSGSW_TEMPLATES . $template . '.php';
            }
        }

        /**
         * Load Class 
         */

        public function load_class($class_name)
        {
            if (file_exists(SSGSW_INCLUDES . 'classes/' . $class_name . '.php')) {
                include SSGSW_INCLUDES . 'classes/' . $class_name . '.php';
            }
        }

        /**
         * Load Model 
         */

        public function load_model($model_name)
        {
            if (file_exists(SSGSW_INCLUDES . 'models/' . $model_name . '.php')) {
                include SSGSW_INCLUDES . 'models/' . $model_name . '.php'; 
            }
        }

    }
}
