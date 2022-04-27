<?php

/**
 * Plugin Name:       Stock Sync with Google Sheet for WooCommerce
 * Plugin URI:        https://wppool.dev/stock-sync-with-google-sheet-for-woocommerce/
 * Description:       Auto-sync WooCommerce products from Google Sheets. An easy, powerful and simple solution to handle your WooCommerce products from one place.
 * Version:           1.2.1
 * Requires at least: 5.4
 * Requires PHP:      5.6
 * Author:            WPPOOL
 * Author URI:        https://wppool.dev/
 * Text Domain:       wsmgs
 * License:           GPL-2.0+
 * License URI:       http://www.gnu.org/licenses/gpl-2.0.txt
 */

/* if accessed directly exit from plugin */
defined('ABSPATH') || wp_die(__('You can\'t access this page', 'wsmgs'));

if (!defined('WSMGS_TEXT_DOMAIN')) {
    define('WSMGS_TEXT_DOMAIN', 'wsmgs');
}

if (!defined('WSMGS_BASE_PATH')) {
    define('WSMGS_BASE_PATH', plugin_dir_path(__FILE__));
}

if (!defined('WSMGS_BASE_URL')) {
    define('WSMGS_BASE_URL', plugin_dir_url(__FILE__));
}

if (!defined('WSMGS_PlUGIN_NAME')) {
    define('WSMGS_PlUGIN_NAME', 'Stock Sync with Google Sheet for WooCommerce');
}
if (!defined('WSMGS_PlUGIN_MODE')) {
    $development = false;

    if ($development) {
        define('WSMGS_PlUGIN_MODE', 'dev');
    } else {
        define('WSMGS_PlUGIN_MODE', 'prod');
    }
}

if (!defined('WSMGS_VERSION')) {
    if (WSMGS_PlUGIN_MODE === 'prod') {
        define('WSMGS_VERSION', '1.2.1');
    } else {
        define('WSMGS_VERSION', time());
    }
}

define( 'SSGS_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );
define( 'SSGS_APP_SCRIPT_VIDEO_URL', 'https://www.youtube.com/watch?v=S8z-5cXEpXE' );
define( 'SSGS_ACTIONS_PRO_LINK', 'https://go.wppool.dev/Dr3j' );
define( 'SSGS_POPUP_LINK', 'https://go.wppool.dev/dr8d' );


if (!file_exists(WSMGS_BASE_PATH . 'vendor/autoload.php')) {
    return;
}

require_once WSMGS_BASE_PATH . 'includes/lib/wppool.product.php';
require_once WSMGS_BASE_PATH . 'vendor/autoload.php';

if ( ! function_exists( 'ssgs_appsero_init_tracker' ) ) {
    /**
     * Initialize the plugin appsero tracker
     *
     * @since  1.0.1
     * @return void
     */
    function ssgs_appsero_init_tracker() {
        $client = new \Appsero\Client(
            '2153b02c-08d6-45e0-8295-6afc39509fe5',
            'Stock Sync with Google Sheet for WooCommerce',
            __FILE__
        );

        // Active insights
        $client->insights()->init();
    }

    ssgs_appsero_init_tracker();
}




if ( ! function_exists( 'isSSGSProActive' ) ) {
    function isSSGSProActive() {
        return is_plugin_active( 'stock-sync-with-google-sheet-for-woocommerce-pro/stock-sync-with-google-sheet-for-woocommerce-pro.php' );
    }
}

if ( ! isSSGSProActive() && ! function_exists( 'ssgsGetPro' ) ) {
    add_filter( 'plugin_action_links_' . SSGS_PLUGIN_BASENAME, 'ssgsGetPro' );

    function ssgsGetPro( $links ) {
        $links[] = sprintf( '<span class="gs-pro-link display-promo" href="%s" target="_blank" style="cursor: pointer;color: #f60000; font-weight: bold;">%s</span>', SSGS_ACTIONS_PRO_LINK, __( 'Get Pro!', 'wsmgs' ) );
        return $links;
    }
}

final class WSMGS {

    /**
     * @var string
     */
    public $noticeMessage = 'This is a notice message';

    /**
     * @return null
     */
    public function __construct() {

        if ($this->versionCheck() == 'version_low') {
            return;
        }

        if (!$this->pluginsCheck()) {
            return;
        }

        $this->initiatePlugin();

        add_action( 'admin_footer', array( $this, 'loadPromo' ) );
    }

    /**
     * Initialte the plugin after all check is complete
     * @return null
     */
    public function initiatePlugin() {

        if (get_option('wsmgsRedirect')) {
            delete_option('wsmgsRedirect');
            wp_redirect(admin_url('admin.php?page=wsmgs-page'));
        }

        // Include the base file of this plugin
        require_once WSMGS_BASE_PATH . 'includes/plugin.php';

        new WSMGS\Plugin;

    }

    public function pluginsCheck() {
        require_once ABSPATH . 'wp-admin/includes/plugin.php';

        if (!is_plugin_active(plugin_basename(__FILE__)) || !class_exists('WooCommerce')) {
            $this->noticeMessage = "<b>" . WSMGS_PlUGIN_NAME . "</b>" . "&nbsp" . __("deactivated because <b>WooCommerce</b> plugin is not active.", WSMGS_TEXT_DOMAIN);
            $this->deactivatePlugin();
            return false;
        }

        return true;
    }

    /**
     * @return null
     */
    public function versionCheck() {

        if (version_compare(PHP_VERSION, '5.4') < 0) {

            if (is_plugin_active(plugin_basename(__FILE__))) {

                $this->noticeMessage = "<b>" . WSMGS_PlUGIN_NAME . "</b>" . "&nbsp" . __("cannot be activated. Requires at least PHP 5.6. Plugin automatically deactivated.", WSMGS_TEXT_DOMAIN);
                $this->deactivatePlugin();
                return 'version_low';
            }
        }
    }

    /**
     * @param  $noticeMessage
     * @return null
     */
    public function deactivatePlugin() {

        deactivate_plugins(plugin_basename(__FILE__));

        add_action('admin_notices', function () {
            printf('<div class="notice notice-error is-dismissible"><p>%s</p></div>', $this->noticeMessage);
            return;
        });
    }

    public function loadPromo() {
        $screen = get_current_screen();

        if ( 'edit-product' === $screen->id && 'edit.php?post_type=product' === $screen->parent_file && ! isSSGSProActive() ) {
            load_template(WSMGS_BASE_PATH . 'templates/promo_large.php', true);
        }

        if ( 'plugins' === $screen->id && 'plugins.php' === $screen->parent_file && ! isSSGSProActive() ) {
            load_template(WSMGS_BASE_PATH . 'templates/promo_large.php', true);
        }
    }

}

if (!class_exists('WSMGS')) {
    return;
}

add_action('plugins_loaded', 'woocommerceStockManagementWithSheet');

if (!function_exists('woocommerceStockManagementWithSheet')) {

    function woocommerceStockManagementWithSheet() {
        return new WSMGS();
    }
}

register_activation_hook(__FILE__, function () {
    if (!get_option('wsmgsToken')) {
        add_option('wsmgsToken', wp_generate_uuid4());
    }
    add_option('wsmgsRedirect', true);
    update_option('configureMode', true);
});