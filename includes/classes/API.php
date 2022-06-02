<?php

/**
 * Class API
 * includes/class/API.php
 * Handles the API requests 
 */

namespace StockSyncWithGoogleSheetForWooCommerce;

defined('ABSPATH') or die('No script kiddies please!');

if (!class_exists("\StockSyncWithGoogleSheetForWooCommerce\API")) {

    final class API extends Base
    {

        /**
         * Singleton mode
         */
        public static $instance = null;

        /**
         * API init
         */
        static public function init()
        {
            if (!self::$instance) {
                self::$instance = new self();
            }

            self::$instance->register_routes();
        }

        /**
         * Register API  routes 
         */

        public function register_routes()
        {
            add_action('rest_api_init', array($this, 'add_api_routes'));
        }


        /**
         * Add API routes
         */
        public function add_api_routes()
        {

            $routes = [
                'action' => [
                    'methods' => ['GET', 'POST'],
                    'callback' => [$this, 'action_api_callback'],
                    'permission_callback' => [$this, 'permission_callback'],
                ],

                'update' => [
                    'methods' => ['GET', 'POST'],
                    'callback' => [$this, 'update_api_callback'],
                    'permission_callback' => [$this, 'permission_callback'],
                ],
            ];

            foreach ($routes as $route => $args) {
                register_rest_route('ssgsw/v1', $route, $args);
            }
        }


        /**
         * Permission callback
         * @param $request
         * @return bool
         */

        public function permission_callback()
        {
            if (defined('SSGSW_DEBUG')  && SSGSW_DEBUG) {
                return true;
            }

            $bearer = isset($_SERVER['HTTP_AUTHORIZATION']) ? $_SERVER['HTTP_AUTHORIZATION'] : '';
            $bearer = sanitize_text_field($bearer);

            if (empty($bearer)) {
                return false;
            }

            $bearer = str_replace('Bearer ', '', $bearer);

            $saved_token = ssgsw_get_option('token');

            if (empty($saved_token)) {
                return false;
            }

            if ($bearer !== $saved_token) {
                return false;
            }

            return true;
        }

        /**
         * Return response
         */

        public function response($success = true, $data = null)
        {
            $response = [
                'success' => $success,
            ];

            if ($data) {
                if (is_object($success) || is_array($success)) {
                    $response['data'] = $data;
                } else {
                    $response['message'] = $data;
                }
            }

            return new \WP_REST_Response($response);
        }

        /**
         * Request callback
         * @param $request
         * @return array
         */

        public function action_api_callback($request)
        {
            $params = $request->get_params();
            $action = $params['action'] ?? null;

            if (!$action) {
                return $this->response(
                    false,
                    __('No action specified', SSGSW_TEXT_DOMAIN)
                );
            }

            $action = strtolower($action);

            if (!method_exists($this, 'action_' . $action)) {
                return $this->response(
                    false,
                    __('Action not found', SSGSW_TEXT_DOMAIN)
                );
            }

            try {
                return $this->{'action_' . $action}($request);
            } catch (\Exception $e) {
                return $this->response(false, $e->getMessage());
            }
        }

        /**
         * Action sync
         * @param $request
         * @return array
         */

        public function action_sync($request)
        {
            $this->load_model('Product');

            try {
                $product = new Product();

                $product->sync_all();

                return $this->response(
                    true,
                    __('Stock fetched successfully', SSGSW_TEXT_DOMAIN)
                );
            } catch (\Exception $e) {
                return $this->response(false, $e->getMessage());
            }
        }

        /**
         * Action format
         * @param $request
         * @return array
         */

        // public function action_format($request)
        // {
        //     return $this->response(
        //         true,
        //         __('Sheet Formatted Successfully', SSGSW_TEXT_DOMAIN)
        //     );
        // }

        /**
         * Action test
         * @param $request
         * @return array 
         */

        // public function action_test($request)
        // {
        //     $params = $request->get_params();
        //     $options = $this->app->reset_options();

        //     return $this->response(true, $options);
        // }

        /**
         * Update api callback
         * @param $request
         * @return array
         */

        public function update_api_callback($request)
        {
            $body = $request->get_params();
            $products = $body['products'] ?? null;

            if ($products && is_array($products) && !empty($products)) {
                $this->load_model('Product');

                try {
                    $product = new Product();
                    $response = $product->bulk_update($products);

                    return $this->response(
                        true,
                        $response,
                        __('Product synced with WooCommerce successfully', SSGSW_TEXT_DOMAIN)
                    );
                } catch (\Exception $e) {
                    return $this->response(false, $e->getMessage());
                }
            } else {
                return $this->response(
                    false,
                    __('No products specified', SSGSW_TEXT_DOMAIN)
                );
            }

            return $this->response(true, $products);
        }
    }

    /**
     * API init 
     */
    API::init();
}
