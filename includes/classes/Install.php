<?php

/**
 * Class Install
 * includes/class/Install.php
 * Executes the installation process  
 */

namespace StockSyncWithGoogleSheetForWooCommerce;

defined('ABSPATH') or die('No script kiddies please!');

if (!class_exists("\StockSyncWithGoogleSheetForWooCommerce\Install")) {

    final class Install extends Base
    {

        /**
         * Singleton mode
         */
        public static $instance = null;

        /**
         * Install init
         */

        static public function init()
        {
            if (!self::$instance) {
                self::$instance = new self();
            }


            register_activation_hook(SSGSW_FILE, array(self::$instance, 'activate'));
            register_deactivation_hook(SSGSW_FILE, array(self::$instance, 'deactivate'));

            add_action('pre_current_active_plugins', array(self::$instance, 'admin_notices')); 

            self::$instance->app->reset_options(false);
        }
 
        /**
         * Activate the plugin
         */
        public function activate()
        {
            $this->reset_auto_redirection();
            $this->initialize_authorization_token();           
        }

        /**
         * Deactivate the plugin
         */
        public function deactivate()
        {
            $this->reset_auto_redirection();
        }

        /**
         * Reset the auto redirection
         */

        public function reset_auto_redirection()
        {
            ssgsw_update_option('redirect_to_admin_page', 1);
        }

        /**
         * Initialize the authorization token
         */

        public function initialize_authorization_token()
        {
            $token = ssgsw_get_option('token');
            if (empty($token)) {
                $token = bin2hex(random_bytes(14));
                ssgsw_update_option('token', $token);
            }
        }

        /**
         * Admin notices
         */

        public function admin_notices()
        {

            if (ssgsw()->is_woocommerce_activated()) {
                return;
            }

            if (!current_user_can('activate_plugins')) {
                return;
            }

            $woocommerce = 'woocommerce/woocommerce.php';
            $pluginName  = __('Stock Sync with Google Sheet for WooCommerce', SSGSW_TEXT_DOMAIN);

            if (ssgsw()->is_woocommerce_installed()) {
                $activation_url = wp_nonce_url('plugins.php?action=activate&amp;plugin=' . $woocommerce . '&amp;plugin_status=all&amp;paged=1&amp;s', 'activate-plugin_' . $woocommerce);

                $message     = sprintf(__('<strong>%s</strong> requires <strong>WooCommerce</strong> plugin to be activated.', SSGSW_TEXT_DOMAIN), $pluginName);
                $button_text = __('Activate WooCommerce', SSGSW_TEXT_DOMAIN);
            } else {
                $activation_url = wp_nonce_url(self_admin_url('update.php?action=install-plugin&plugin=woocommerce'), 'install-plugin_woocommerce');
                $message        = sprintf(__('<strong>%s</strong> requires <strong>WooCommerce</strong> plugin to be installed and activated.', SSGSW_TEXT_DOMAIN), $pluginName);
                $button_text    = __('Install WooCommerce', SSGSW_TEXT_DOMAIN);
            }

            $button = '<p><a href="' . $activation_url . '" class="button-primary">' . $button_text . '</a></p>';

            printf('<div class="error"><p>%1$s %2$s</p></div>', $message, $button);
        }
    }

    /**
     * Initialize the plugin 
     */
    Install::init();
}
