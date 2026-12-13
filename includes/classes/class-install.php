<?php
/**
 * Handles the plugin activation and deactivation process and admin notices for FlexStock.
 *
 * @package StockSyncWithGoogleSheetForWooCommerce
 * @since 1.2.2
 */
// Namespace.
namespace StockSyncWithGoogleSheetForWooCommerce;

// Exit if accessed directly.
defined('ABSPATH') || exit;

if ( ! class_exists('\StockSyncWithGoogleSheetForWooCommerce\Install') ) {

	class Install extends Base {

		public static $instance;

		public static function init() {
			if ( ! self::$instance ) {
				self::$instance = new self();
			}

			// self::$instance->shop_recovery();
			$active_table = get_option('ssgsw_table_active', false);
			if ( ! $active_table ) {
				self::$instance->create_a_table();
			}

			$vendor_settting = get_option('ssgsw_vendor_setting_options_on', false);
			if ( ! $vendor_settting ) {
				self::$instance->create_a_table_for_vendor_setting();
			}

			$add_new_columns = get_option('ssgsw_table_active_new_columns_new_uniq', false);
			if ( ! $add_new_columns ) {
				self::$instance->add_new_columns();
			}

			$db_version = get_option( 'ssgsw_db_version', '1.0' );
			if ( version_compare( $db_version, '1.1', '<' ) ) {
				self::$instance->add_product_id_index();
				update_option( 'ssgsw_db_version', '1.1' );
			}

			register_activation_hook(SSGSW_FILE, [ self::$instance, 'activate' ]);
			register_deactivation_hook(SSGSW_FILE, [ self::$instance, 'deactivate' ]);

			add_action('pre_current_active_plugins', [ self::$instance, 'admin_notices' ]);

			self::$instance->app->reset_options(false);
		}

		/**
		 * Activate the plugin.
		 *
		 * @return void
		 */
		public function activate() {

			$this->reset_auto_redirection();
			$this->initialize_authorization_token();
			$sheet_url = ssgsw_get_option( 'spreadsheet_url', '');
			if ( empty($sheet_url) ) {
				update_option( 'ssgsw_new_user_activated_key15', '1' );
			}
			if ( ! get_option( 'ssgsw_hide_upgrade_notice' ) ) {
				set_transient( 'ssgsw_hide_upgrade_notice', true, DAY_IN_SECONDS * 7 );
			}
		}
		/**
		 * Create SSGSW table for Sheet update table optimization
		 *
		 * @return void
		 * @version 1.0.0
		 */
		public function add_new_columns() {
			global $wpdb;
			$existing_columns = $wpdb->get_results("SHOW COLUMNS FROM {$wpdb->prefix}ssgsw_products", ARRAY_A);
			$existing_column_names = wp_list_pluck($existing_columns, 'Field');
			$alter_statements = [];

			if ( ! in_array('product_current_info', $existing_column_names) ) {
				$alter_statements[] = "ADD COLUMN product_current_info LONGTEXT DEFAULT '' AFTER product_information";
			}
			if ( ! in_array('product_info_previous', $existing_column_names) ) {
				$alter_statements[] = "ADD COLUMN product_info_previous LONGTEXT DEFAULT '' AFTER product_current_info";
			}
			if ( ! in_array('product_info_previous_2', $existing_column_names) ) {
				$alter_statements[] = "ADD COLUMN product_info_previous_2 LONGTEXT DEFAULT '' AFTER product_info_previous";
			}
			if ( ! in_array('current_tag', $existing_column_names) ) {
				$alter_statements[] = "ADD COLUMN current_tag VARCHAR(255) DEFAULT '' AFTER product_info_previous_2";
			}
			if ( ! in_array('previous_tag', $existing_column_names) ) {
				$alter_statements[] = "ADD COLUMN previous_tag VARCHAR(255) DEFAULT '' AFTER current_tag";
			}
			if ( ! in_array('previous_tag_2', $existing_column_names) ) {
				$alter_statements[] = "ADD COLUMN previous_tag_2 VARCHAR(255) DEFAULT '' AFTER previous_tag";
			}

			// Ensure product_id is INT and not excessively large.
			$wpdb->query("ALTER TABLE {$wpdb->prefix}ssgsw_products MODIFY COLUMN product_id INT NOT NULL");

			// Add the unique key with a character limit for VARCHAR if needed.
			$alter_statements[] = 'ADD UNIQUE KEY (product_id)';

			if ( ! empty($alter_statements) ) {
				foreach ( $alter_statements as $statement ) {
					// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter
					$result = $wpdb->query("ALTER TABLE {$wpdb->prefix}ssgsw_products $statement;");
					if ( $result === false ) {
						echo 'No result set';
					} else {
						update_option('ssgsw_table_active_new_columns_new_uniq', 1);
					}
				}
			}
		}

		/**
		 * Create SSGSW table for formula value performance optimization
		 *
		 * @return void
		 * @version 1.0.0
		 */
		public function create_a_table_for_vendor_setting() {
			global $wpdb;
			$wpdb->hide_errors();
			$table_name = $wpdb->prefix . 'ssgsw_setting';
			$sql = "CREATE TABLE IF NOT EXISTS $table_name (
				id int(11) unsigned NOT NULL AUTO_INCREMENT,
				vender_id int(11),
				global_setting int(11),
				setting_option LONGTEXT,
				product_sync int(11),
				date DATETIME DEFAULT CURRENT_TIMESTAMP,
				PRIMARY KEY(id)
			)";
			include_once ABSPATH . 'wp-admin/includes/upgrade.php';
			dbDelta($sql);
			update_option( 'ssgsw_vendor_setting_options_on', 1 );
		}

		/**
		 * Create SSGSW table for formula value performance optimization
		 *
		 * @return void
		 * @version 1.0.0
		 */
		public function create_a_table() {
			global $wpdb;
			$wpdb->hide_errors();
			$table_name = $wpdb->prefix . 'ssgsw_products';
			$sql = "CREATE TABLE IF NOT EXISTS $table_name (
				id int(11) unsigned NOT NULL AUTO_INCREMENT,
				product_id int(11),
				product_information LONGTEXT,
				date DATETIME DEFAULT CURRENT_TIMESTAMP,
				PRIMARY KEY(id),
				KEY `idx_product_id` (`product_id`)
			)";
			include_once ABSPATH . 'wp-admin/includes/upgrade.php';
			dbDelta($sql);
			update_option( 'ssgsw_table_active', 1 );
		}

		/**
		 * Add performance index on product_id column for existing installations.
		 *
		 * @return void
		 */
		public function add_product_id_index() {
			global $wpdb;
			$table_name = $wpdb->prefix . 'ssgsw_products';

			$index_exists = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT INDEX_NAME FROM INFORMATION_SCHEMA.STATISTICS
					 WHERE TABLE_SCHEMA = %s
					 AND TABLE_NAME = %s
					 AND INDEX_NAME = 'idx_product_id'",
					DB_NAME,
					$table_name
				)
			);

			if ( empty( $index_exists ) ) {
				$wpdb->query( "ALTER TABLE `{$wpdb->prefix}ssgsw_products` ADD INDEX `idx_product_id` (`product_id`)" );
			}
		}

		/**
		 * Deactivate the plugin.
		 *
		 * @return void
		 */
		public function deactivate() {
			$this->reset_auto_redirection();
			if ( get_option('ssgsw_install_times') ) {
				delete_option('ssgsw_install_times');
			}
		}

		/**
		 * Reset auto redirection.
		 *
		 * @return void
		 */
		public function reset_auto_redirection() {
			update_option('ssgsw_redirect_to_admin_page', 1);
		}

		/**
		 * Initializes the authorization token.
		 *
		 * @return void
		 */
		public function initialize_authorization_token() {
			$token = get_option('ssgsw_token');
			if ( empty($token) ) {
				$token = bin2hex(random_bytes(14));
				update_option('ssgsw_token', $token);
			}
		}

		/**
		 * Prints admin notices.
		 *
		 * @return void
		 */
		public function admin_notices() {

			if ( ssgsw()->is_woocommerce_activated() ) {
				return;
			}

			if ( ! current_user_can('activate_plugins') ) {
				return;
			}

			$woocommerce = 'woocommerce/woocommerce.php';
			$plugin_name = __('FlexStock', 'stock-sync-with-google-sheet-for-woocommerce');

			if ( ssgsw()->is_woocommerce_installed() ) {
				$activation_url = wp_nonce_url('plugins.php?action=activate&amp;plugin=' . $woocommerce . '&amp;plugin_status=all&amp;paged=1&amp;s', 'activate-plugin_' . $woocommerce);

				$message     = wp_sprintf( '<strong>%s</strong> requires <strong>WooCommerce</strong> plugin to be activated.', $plugin_name );
				$button_text = __('Activate WooCommerce', 'stock-sync-with-google-sheet-for-woocommerce');
			} else {
				$activation_url = wp_nonce_url(self_admin_url('update.php?action=install-plugin&plugin=woocommerce'), 'install-plugin_woocommerce');
				$message        = wp_sprintf( '<strong>%s</strong> requires <strong>WooCommerce</strong> plugin to be installed and activated.', $plugin_name );
				$button_text    = __('Install WooCommerce', 'stock-sync-with-google-sheet-for-woocommerce');
			}

			$button = '<p><a href="' . $activation_url . '" class="button-primary">' . $button_text . '</a></p>';

			printf('<div class="error"><p>%1$s %2$s</p></div>', wp_kses_post( $message ), wp_kses_post ( $button ) );
		}
	}

	Install::init();
}
