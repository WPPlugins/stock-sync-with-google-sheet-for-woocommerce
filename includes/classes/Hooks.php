<?php

/**
 * Class Hook
 * includes/class/Hook.php
 * Handle the actions and filters 
 */

namespace StockSyncWithGoogleSheetForWooCommerce;

defined('ABSPATH') or die('No script kiddies please!');

if (!class_exists("\StockSyncWithGoogleSheetForWooCommerce\Hooks")) {

    final class Hooks extends Base
    {

        /**
         * Singleton mode
         */
        public static $instance = null;

        /**
         * Hook init
         */
        static public function init()
        {
            if (!self::$instance) {
                self::$instance = new self();
            }
            self::$instance->add_actions();
            self::$instance->add_filters();

            self::$instance->load_model('Column');
        }


        /**
         * Add actions
         */
        public function add_actions()
        {
            # Admin menu
            add_action('admin_menu', array($this, 'add_admin_menu'));

            # Redirect to admin page
            add_action('admin_init', array($this, 'redirect_to_admin_page'), 1);

            # Footer CSS for admin menu icon
            add_action('admin_head', array($this, 'admin_menu_icon_css'));

            # Admin enqueue scripts
            add_action('admin_enqueue_scripts', array($this, 'admin_enqueue_scripts'));

            # Parse ID from Sheet URL and save for later use
            add_action('ssgsw_updated_spreadsheet_url',  array($this, 'updated_spreadsheet_url_callback'));
            add_action('ssgsw_updated_show_sku',  array($this, 'ssgsw_sync_sheet_callback'));
            add_action('ssgsw_updated_show_short_description',  array($this, 'ssgsw_sync_sheet_callback'));
            add_action('ssgsw_updated_show_product_category',  array($this, 'ssgsw_sync_sheet_callback'));
            add_action('ssgsw_updated_show_attributes',  array($this, 'ssgsw_sync_sheet_callback'));
            add_action('ssgsw_updated_show_total_sales',  array($this, 'ssgsw_sync_sheet_callback'));

            // add_action('ssgsw_before_save_option_freeze_headers',  array($this, 'ssgsw_save_option_freeze_headers_callback'));

            /**
             * Plugins loaded
             */
            add_action('plugins_loaded', array($this, 'init_appsero_client'));


            /**
             * Updating sheet hooks
             */

            /**
             * When a post type product is created or updated
             */
            add_action('woocommerce_new_product', array($this, 'ssgsw_sync_sheet_callback'), 10, 1);

            add_action('woocommerce_update_product', array($this, 'ssgsw_sync_sheet_callback'), 10, 1);

            /**
             * When stock is updated 
             */
            add_action('woocommerce_product_set_stock', array($this, 'ssgsw_sync_sheet_callback'), 10, 1);

            /**
             * When product is moved to trash 
             */
            add_action('trashed_post', array($this, 'trashed_post_callback'), 10, 1);

            /**
             * When product is restored from trash 
             */
            add_action('untrashed_post', array($this, 'trashed_post_callback'), 10, 1);


            /**
             * When product is restored 
             */

            add_action('woocommerce_restore_product_stock', array($this, 'ssgsw_sync_sheet_callback'), 10, 1);

            /**
             * When product is trashed 
             */

            add_action('woocommerce_trash_product', array($this, 'ssgsw_sync_sheet_callback'), 10, 1);

            /**
             * When a product category is created or updated 
             */

            //  add_action('created_term', array($this, 'ssgsw_sync_sheet_callback'), 10, 1);
            //     add_action('edit_term', array($this, 'ssgsw_sync_sheet_callback'), 10, 1);

            /**
             * When a product category is deleted 
             */
            add_action('delete_term', array($this, 'ssgsw_sync_sheet_callback'), 10, 1);

            /**
             * When a product category is restored 
             */
            add_action('woocommerce_restore_product_category', array($this, 'ssgsw_sync_sheet_callback'), 10, 1);

            /**
             * When a product category is trashed 
             */

            add_action('woocommerce_trash_product_category', array($this, 'ssgsw_sync_sheet_callback'), 10, 1);

            /**
             * order placed with items
             */
            add_action('woocommerce_order_status_completed', array($this, 'ssgsw_sync_sheet_callback'), 10, 1);

            /**
             * order placed with items
             */

            add_action('woocommerce_order_status_processing', array($this, 'ssgsw_sync_sheet_callback'), 10, 1);

 
        }

        /**
         * Add filters
         */
        public function add_filters()
        {
            # Add promotional link to plugin action links
            add_filter('plugin_action_links_' . plugin_basename(SSGSW_FILE), array($this, 'add_plugin_action_links'));

            # Add promotional link to plugin meta links
            add_filter('plugin_row_meta', array($this, 'add_plugin_meta_links'), 10, 2);

            # ssgsw_save_option_credentials_callback
            // add_filter('ssgsw_update_credentials', 'json_encode');
            add_filter('ssgsw_get_credentials',  array($this, 'ssgsw_get_credentials_callback'));

            # ssgs_get_column
            add_filter('ssgs_get_column', array($this, 'ssgsw_get_column_callback'), 10, 3);
        }

        /**
         * Add admin menu
         */
        public function add_admin_menu()
        {
            add_menu_page(
                __('Stock Sync with Google Sheet for WooCommerce', SSGSW_TEXT_DOMAIN),
                __('Stock Sync with Google Sheet', SSGSW_TEXT_DOMAIN),
                'manage_options',
                'ssgsw-admin',
                [$this, $this->app->is_setup_complete() ? 'render_admin_page' : 'render_setup_page'],
                SSGSW_PUBLIC . 'images/logo.svg',
                56
            );

            if (!$this->app->is_setup_complete()) {
                add_submenu_page(
                    'ssgsw-admin',
                    __('Stock Sync with Google Sheet for WooCommerce', SSGSW_TEXT_DOMAIN),
                    __('Setup', SSGSW_TEXT_DOMAIN),
                    'manage_options',
                    'ssgsw-admin',
                    array($this, 'render_setup_page'),
                    0
                );

                add_submenu_page(
                    'ssgsw-admin',
                    __('Stock Sync with Google Sheet for WooCommerce', SSGSW_TEXT_DOMAIN),
                    __('Settings', SSGSW_TEXT_DOMAIN),
                    'manage_options',
                    'ssgsw-settings',
                    array($this, 'render_admin_page'),
                    99
                );
            } else {
                add_submenu_page(
                    'ssgsw-admin',
                    __('Stock Sync with Google Sheet for WooCommerce', SSGSW_TEXT_DOMAIN),
                    __('Settings', SSGSW_TEXT_DOMAIN),
                    'manage_options',
                    'ssgsw-admin',
                    array($this, 'render_admin_page'),
                    99
                );
            }
        }

        /**
         * Render admin page
         */
        public function render_admin_page()
        {
            $this->load_template('dashboard/base');
        }

        /**
         * Render setup page
         */

        public function render_setup_page()
        {
            $this->app->reset_options(false);
            $this->load_template('setup/base');
        }


        /**
         * Redirect to admin page
         */
        public function redirect_to_admin_page()
        {
            $redirect_to_admin_page = ssgsw_get_option('redirect_to_admin_page', 0);

            if ($redirect_to_admin_page == 1) {
                ssgsw_update_option('redirect_to_admin_page', 0);
                wp_redirect(admin_url('admin.php?page=ssgsw-admin'));
                exit;
            }
        }

        /**
         * Add settings link
         *
         * @param $links
         * @return array
         */
        public function add_plugin_action_links($links)
        {

            if ($this->app->is_setup_complete()) {
                $links[] = '<a href="' . admin_url('admin.php?page=ssgsw-admin') . '">' . __('Settings', SSGSW_TEXT_DOMAIN) . '</a>';
            } else {
                $links[] = '<a href="' . admin_url('admin.php?page=ssgsw-admin') . '">' . __('Setup', SSGSW_TEXT_DOMAIN) . '</a>';
            }

            if (!$this->app->is_ultimate_license_activated()) {
                $links[] = '<a class="ssgsw-promo ssgsw-ultimate-button small" href="javascript:;"' . __('<span class="ssgsw-ultimate-button">Get Ultimate</span>', SSGSW_TEXT_DOMAIN) . '</a>';
            }



            return $links;
        }

        /**
         * Add settings link
         *
         * @param $links
         * @param $file
         * @return array
         */
        public function add_plugin_meta_links($links, $file)
        {
            if ($file == plugin_basename(SSGSW_FILE)) {
                $links[] = '<a target="_blank" href="https://wppool.dev/docs-category/stock-sync-with-google-sheet-for-woocommerce/"> <span class="dashicons dashicons-media-document" aria-hidden="true" style="font-size:16px;line-height:1.2"></span>'  . __('Docs', SSGSW_TEXT_DOMAIN) . '</a>';
                $links[] = '<a target="_blank" href="https://wppool.dev/contact/"> <span class="dashicons dashicons-editor-help" aria-hidden="true" style="font-size:16px;line-height:1.2"></span>' . __(($this->app->is_ultimate_license_activated() ? 'Premium ' : '') . 'Support', SSGSW_TEXT_DOMAIN) . '</a>';
            }
            return $links;
        }

        /**
         * Add admin menu icon
         */
        public function admin_menu_icon_css()
        {
            echo '<style>                
                #adminmenu .toplevel_page_ssgsw-admin div.wp-menu-image img { 
                    width: 18px;
                    height: 18px;
                }
            </style>';
        }


        /**
         * Admin enqueue scripts
         *
         * @param $hook
         */

        public function admin_enqueue_scripts($hook)
        {
            $pages = array('toplevel_page_ssgsw-admin', 'stock-sync-with-google-sheet_page_ssgsw-settings', 'edit.php', 'plugins.php');


            if (!in_array($hook, $pages)) return;

            if ($hook === 'edit.php' && (!isset($_GET['post_type']) || $_GET['post_type'] !== 'product')) {
                return;
            }

            wp_enqueue_style('ssgsw-admin-css', SSGSW_PUBLIC . 'css/admin.min.css');
            wp_enqueue_script('ssgsw-admin-js', SSGSW_PUBLIC . 'js/admin.min.js', array('jquery'), microtime(), true);

            // localize script

            wp_localize_script('ssgsw-admin-js', 'ssgsw_script', $this->app->localized_script());

            add_action('admin_footer', [$this, 'load_ssgsw_global_template']);
        }

        /**
         * Save sheet url
         */

        public function updated_spreadsheet_url_callback($spreadsheet_url)
        {
            /**
             * Get Sheet ID from Sheet URL Regex
             */
            $sheet_id = preg_replace('/^.*\/d\/(.*)\/.*$/', '$1', $spreadsheet_url);

            /**
             * Get Sheet ID from Sheet URL
             */

            if (empty($sheet_id)) {
                $sheet_id = preg_replace('/^.*\/d\/(.*)$/', '$1', $spreadsheet_url);

                if (empty($sheet_id)) {
                    $sheet_id = preg_replace('/^.*\/(.*)$/', '$1', $spreadsheet_url);
                }
            }

            ssgsw_update_option('spreadsheet_id', $sheet_id);
        }

        /**
         * Filtering credentials before saving
         */

        public function ssgsw_get_credentials_callback($credentials)
        {
            $credentials = json_decode($credentials, true);

            return array_map('wp_unslash', $credentials);
        }


        /**
         * ssgs_get_column_callback
         *
         * @param $option
         * @param $value
         */

        public function ssgsw_get_column_callback($value, $key, $row)
        {

            /**
             * Stock
             */

            $column = new Column;

            if ($key === '_stock') {

                if (isset($row->_stock) && is_numeric($row->_stock) && $row->_stock > 0) {
                    return (int) $row->_stock;
                }

                if (isset($row->_stock_status)) {
                    return $column->get_stock_status($row->_stock_status);
                }
            }

            /** ID */

            if ($key === 'ID' || $key === 'total_sales') {
                return (int) $value;
            }

            /**
             * Prices
             */

            if ($key === '_regular_price' || $key === '_sale_price' || $key === '_price') {
                if ($value > 0) return round($value, 2);
                return '';
            }

            /**
             * Product Category
             */

            if ($key === 'product_cat') {
                return  $column->get_first_term($value);
            }

            /**
             * get product type
             */

            if ($key === 'product_type') {
                return  $column->get_product_type($value);
            }

            if ($key === 'post_excerpt') {
                return $row->_variation_description ?? $value;
            }

            if ($key === '_product_attributes') {

                if ($value) {
                    $value = maybe_unserialize($value);

                    $attributes = [];

                    foreach ($value as $attribute) {
                        if ($attribute['is_taxonomy']) {
                            $taxonomyValues = wp_get_post_terms($row->ID, $attribute['name'], ['fields' => 'slugs']);
                            $attributes[] = $attribute['name'] . ': ' . implode(' | ', $taxonomyValues);
                        } elseif (!empty($attribute['value'])) {
                            $attributes[] = $attribute['name'] . ': ' . $attribute['value'];
                        }
                    }

                    $attributes = array_filter($attributes);

                    return implode(', ', $attributes);
                }

                $attributes = array_filter((array) $row, function ($key) {
                    return strpos($key, 'attribute_') !== false;
                }, ARRAY_FILTER_USE_KEY);

                $attributes = array_map(function ($key, $value) {
                    if ($value) {
                        return str_replace('attribute_', '', $key) . ': ' . $value;
                    } else {
                        return '';
                    }
                }, array_keys($attributes), $attributes);

                $attributes = array_filter($attributes);

                return implode(', ', $attributes);
            }

            return (string) $value;
        }


        /**
         * ssgsw_save_option_freeze_headers_callback
         */

        public function ssgsw_save_option_freeze_headers_callback($value)
        {
            $this->load_model('Sheet');
            $sheet = new Sheet;
            $updated = $sheet->freeze_headers($value == true || $value == 1);
            $this->send_json($updated);
        }

        /**
         * ssgsw_sync_sheet_callback
         */

        public function ssgsw_sync_sheet_callback()
        {

            $skip_sync = apply_filters('ssgsw_skip_sync', false);

            if ($skip_sync) return;


            $this->load_model('Product');
            $product = new Product;
            $product->sync_all();
        }

        /**
         * Load SSGSW Global Templates at Footer
         */
        function load_ssgsw_global_template()
        {
            $wppool_product = new \WPPool\Product('stock-sync-with-google-sheet-for-woocommerce');
            $offer = $wppool_product->offer();
            $this->load_template('promo', [
                'offer' => $offer
            ]);
        }


        /**
         * Init appsero client
         */

        public function init_appsero_client()
        {
            $client = new \StockSyncWithGoogleSheetForWooCommerce\Appsero\Client(
                '2153b02c-08d6-45e0-8295-6afc39509fe5',
                'Stock Sync with Google Sheet for WooCommerce',
                SSGSW_FILE
            );

            // Active insights
            $client->insights()->init();

            // Active automatic updater
            $client->updater();
        }

        /**
         * trashed_post_callback
         */

        function trashed_post_callback($post_id)
        {
            if (get_post_type($post_id) == 'product') {
                $this->ssgsw_sync_sheet_callback();
            }
        }
    }

    /**
     * Initialize Hook
     */

    Hooks::init();
}
