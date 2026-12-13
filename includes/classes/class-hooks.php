<?php
/**
 * Routes all the hooks to their respective actions and filters.
 *
 * @package StockSyncWithGoogleSheetForWooCommerce
 * @since 1.0.0
 */
// Namespace.
namespace StockSyncWithGoogleSheetForWooCommerce;

use Error;

// Exit if accessed directly.
defined('ABSPATH') || exit();

if ( ! class_exists('\StockSyncWithGoogleSheetForWooCommerce\Hooks') ) {

	class Hooks extends Base {
		public static $instance = null;
		public $ult_version = 'stock-sync-with-google-sheet-for-woocommerce-ultimate/stock-sync-with-google-sheet-for-woocommerce-ultimate.php';
		public static $sync_run_once = false;
		/**
		 * Whether the React mount node has already been printed on this request.
		 *
		 * @var bool
		 */
		private static $react_root_rendered = false;
		public static function init() {
			if ( ! self::$instance ) {
				self::$instance = new self();
			}

			self::$instance->add_filters();
			self::$instance->add_actions();
		}
		public function add_actions() {

			add_action( 'init', [ $this, 'init_appsero_client' ] );

			add_action('admin_menu', [ $this, 'add_admin_menu' ]);
			add_action('admin_init', [ $this, 'redirect_to_admin_page' ], 1);
			add_action('admin_init', [ $this, 'redirect_legacy_analytics' ], 2);
			add_action('admin_init', [ $this, 'migrate_pro_options' ]);
			add_action('ssgsw_pro_deactivated_cron', [ $this, 'handle_pro_deactivated' ]);
			add_action('admin_notices', [ $this, 'outdated_ultimate_notice' ]);
			// No product cap in any edition (react-conver.md §23.7), like FlexOrder's no_limit().
			add_filter('ssgsw_product_limit', '__return_false', 99);
			add_action('current_screen', [ $this, 'redirect_to_admin_pag_sync' ], 10, 1);
			add_action('init', [ $this, 'check_ssgsw_synced' ], 99999);
			add_action('admin_head', [ $this, 'admin_menu_icon_css' ]);
			add_action('admin_enqueue_scripts', [ $this, 'admin_enqueue_scripts' ]);
			add_action('wp_enqueue_scripts', [ $this, 'wp_enqueue_scripts' ]);

			add_action('ssgsw_updated_spreadsheet_url', [ $this, 'updated_spreadsheet_url_callback' ]);
			add_action('admin_footer', [ $this, 'add_some_css' ] );
			add_action( 'multissaf_delete_sheet_row_for_product', [ $this, 'delete_sheet_row_for_product' ], 10, 1 );
			add_action('woocommerce_product_set_stock', [ $this, 'ssgs_woocommerce_product_set_stock' ], 10, 1);
			add_action('trashed_post', [ $this, 'trashed_post_callback' ], 10, 1);
			add_action('untrashed_post', [ $this, 'untashed_post_callback' ], 10, 1);
			add_action('woocommerce_before_product_object_save', [ $this, 'capture_old_sku_before_save' ], 10, 1 );
			add_action('woocommerce_after_product_object_save', [ $this, 'after_save_product' ], 10, 2 );
			add_action('woocommerce_order_status_changed', [ $this, 'woocommerce_order_status_changed' ], 10, 4);
			// add_action('woocommerce_new_order_refund', [ $this, 'woocommerce_new_order_refund' ], 10, 2);
			add_action('woocommerce_product_bulk_edit_save', [ $this, 'after_product_quick_edit' ], 10, 1 );
			// add_action('woocommerce_new_product_variation', [ $this,'after_save_product' ], 10, 2 );.
			add_action('woocommerce_save_product_variation', [ $this,'after_update_product_variation' ], 10, 2 );
			add_action('woocommerce_product_quick_edit_save', [ $this, 'after_product_quick_edit' ], 10, 1 );
			add_action('wp_ajax_sssgw_appscript_improved', [ $this, 'sssgw_appscript_improved' ] );
			add_action('wp_ajax_sssgw_already_updated', [ $this, 'ssgsw_already_updated_keyd' ] );
			add_action('woocommerce_before_delete_product_variation', [ $this, 'trashed_post_callback' ]);
			add_action('ssgsw_sales_update', [ $this, 'ssgsw_sales_to_sheet' ], 10, 1);
			add_action('ssgsw_vendor_product_update', [ $this, 'ssgsw_vendor_product_update_to_sheet' ], 10, 1);
			add_action('ssgsw_retry_row_update', [ $this, 'retry_row_update' ], 10, 1);
			add_action('woocommerce_thankyou', [ $this, 'woocommerce_order_thankyou_handler' ], 10, 1);
			add_action('init', [ $this, 'ssgsw_initial_setup_vendor_cron' ] );

			// Invalidate sheet cache on product updates to prevent stale data issues
			add_action( 'woocommerce_update_product', [ $this, 'invalidate_sheet_cache_on_product_update' ], 10, 1 );
			add_action( 'woocommerce_product_set_stock', [ $this, 'invalidate_sheet_cache_on_product_update' ], 10, 1 );

			// "No of Sales" on Dokan is counted once and cached per product: clear the cache before the sheet re-reads it.
			$flush_sales = [ '\StockSyncWithGoogleSheetForWooCommerce\Product', 'flush_marketplace_sales_for_order' ];
			add_action( 'woocommerce_order_status_changed', $flush_sales, 1, 1 );
			add_action( 'woocommerce_order_refunded', $flush_sales, 1, 1 );
			add_action( 'woocommerce_trash_order', $flush_sales, 1, 1 );
			add_action( 'woocommerce_untrash_order', $flush_sales, 1, 1 );
			add_action( 'woocommerce_before_delete_order', $flush_sales, 1, 1 );
			add_action( 'added_post_meta', [ '\StockSyncWithGoogleSheetForWooCommerce\Product', 'flush_marketplace_sales_on_meta' ], 10, 3 );
			add_action( 'updated_post_meta', [ '\StockSyncWithGoogleSheetForWooCommerce\Product', 'flush_marketplace_sales_on_meta' ], 10, 3 );
		}


		/**
		 * Delete the sheet row for a given product ID.
		 *
		 * @param array $args Must contain 'product_id'.
		 */
		public function delete_sheet_row_for_product( $args ) {
			$product_id = isset( $args['product_id'] ) ? intval( $args['product_id'] ) : 0;
			if ( ! $product_id ) {
				return;
			}
			if ( ! class_exists( '\StockSyncWithGoogleSheetForWooCommerce\Product' ) ) {
				return;
			}

			$product_obj = new \StockSyncWithGoogleSheetForWooCommerce\Product();
			$product_obj->batch_update_delete_and_append( $product_id );
		}

		/**
		 * Initialize vendor cron setup for the current logged-in user.
		 */
		public function ssgsw_initial_setup_vendor_cron() {
			$user = wp_get_current_user();
			// Jodi kono user login na thake, tahole skip koro
			if ( 0 === $user->ID ) {
				 return;
			}

			$init_done = get_user_meta( $user->ID, 'ssgsw_vendor_init_done', true );
			if ( ! $init_done ) {
				$vendor_request = '';
				if ( in_array( 'administrator', (array) $user->roles ) ) {
					$vendor_request = '';
				} else {
					if ( in_array( 'seller', (array) $user->roles ) ) {
						$vendor_request = true;
					} else if ( in_array( 'wcfm_vendor', (array) $user->roles ) ) {
						$vendor_request = true;
					}
				}
				do_action('ssgsw_schedule_formula_mode', $vendor_request, $user->ID);
				update_user_meta( $user->ID, 'ssgsw_vendor_init_done', true );
			}
		}

		/**
		 * Handle order refund and schedule a sheet sales update.
		 *
		 * @param int $refund_id Refund ID.
		 * @param int $order_id  Order ID.
		 */
		public function woocommerce_new_order_refund( $refund_id, $order_id ) {

			// 1. Order Object Fetching
			$order = wc_get_order( $order_id );

			if ( ! $order ) {
				return;
			}
			if ( ! $this->app->is_plugin_ready_setup() ) {
				return;
			}
			$items = $order->get_items();
			$product_ids = array();

			foreach ( $items as $item_id => $item ) {
				$product_id = $item->get_product_id();

				if ( $item->get_variation_id() ) {
					$product_ids[] = $item->get_variation_id();
				}
				$product_ids[] = $product_id;
			}

			// Duplicate product IDs remove
			$product_ids = array_unique( array_filter( $product_ids ) );

			if ( empty( $product_ids ) ) {
				return;
			}

			// 3. Scheduling the Event
			$args = [
				[
					'order_id'    => $order_id,
					'product_ids' => $product_ids,
					'status'      => 'wc-refund',
				],
			];

			// Clear and Schedule
			wp_clear_scheduled_hook( 'ssgsw_sales_update', $args );
			wp_schedule_single_event( time() + 5, 'ssgsw_sales_update', $args );
		}

		/**
		 * Schedule a sheet sales update after a successful order (thank you page).
		 *
		 * @param int $order_id Order ID.
		 */
		public function woocommerce_order_thankyou_handler( $order_id ) {
			$order = wc_get_order( $order_id );
			if ( ! $order ) {
				return;
			}

			// Collect product IDs
			$product_ids = [];
			foreach ( $order->get_items() as $item_id => $item ) {
				$product_id = $item->get_product_id();
				if ( $product_id ) {
					$product_ids[] = $product_id;
				}
			}

			// Order status
			$status = $order->get_status();

			// Prepare cron arguments
			$args = [
				'order_id'    => $order_id,
				'product_ids' => $product_ids,
				'status'      => $status,
			];

			// Clear previous cron and schedule new
			wp_clear_scheduled_hook( 'ssgsw_sales_update', [ $args ] );
			wp_schedule_single_event( time() + 5, 'ssgsw_sales_update', [ $args ] );
		}

		/**
		 * Sync product data to Google Sheet on sales update event.
		 *
		 * @param array $args Contains 'product_ids' array.
		 */
		public function ssgsw_sales_to_sheet( $args ) {
			$product_ids = isset($args['product_ids']) ? $args['product_ids'] : [];
			if ( is_array($product_ids) && ! empty($product_ids) ) {
				foreach ( $product_ids as $product_id ) {
					$cleaned_product_id = absint( $product_id );
					if ( $cleaned_product_id > 0 ) {
						$author_id = get_post_field( 'post_author', $product_id );
						$vendor_request = sssgsw_is_any_marketplace_vendor( $author_id );
						if ( ! $vendor_request ) {
							$enable_checker = ssgsw_sync_validation_mode('woocommerce-to-sheets');
							if ( $enable_checker ) {
								ssgsw_sales_update_post_request($cleaned_product_id, $author_id, $vendor_request, true);
							}
						} else {
							ssgsw_sales_update_post_request($cleaned_product_id, $author_id, $vendor_request, true);
						}
					}
				}
			}
		}

		/**
		 * Sync vendor product update to Google Sheet.
		 *
		 * @param array $args Contains 'product_id', 'token_id', 'vendor_request', 'function_id'.
		 */
		public function ssgsw_vendor_product_update_to_sheet( $args ) {
			$product_id = isset($args['product_id']) ? $args['product_id'] : 0;
			$function_id = isset($args['function_id']) ? $args['function_id'] : false;

			if ( $product_id ) {
				$author_id = isset($args['token_id']) ? $args['token_id'] : 0;
				$vendor_request = isset($args['vendor_request']) ? $args['vendor_request'] : 0;
				ssgsw_sales_update_post_request($product_id, $author_id, $vendor_request, $function_id);
			}
		}


		/**
		 * Retry a row update that was skipped because the sheet could not be read.
		 *
		 * Queued by Product::schedule_row_update_retry(). The settings may have changed since
		 * then, so the same checks as a live product save run again before anything is written.
		 *
		 * @param array $args Contains 'product_id', 'token_id', 'vendor_request', 'function_id'.
		 */
		public function retry_row_update( $args ) {
			$product_id = isset( $args['product_id'] ) ? absint( $args['product_id'] ) : 0;
			if ( ! $product_id || ! $this->app->is_plugin_ready_setup() ) {
				return;
			}
			if ( function_exists( 'ssgsw_sheet_import_running' ) && ssgsw_sheet_import_running() ) {
				return;
			}
			$vendor_request = ! empty( $args['vendor_request'] );
			// Store-side updates follow the live-sync setting, as in cron_event_set().
			if ( ! $vendor_request && ! ssgsw_sync_validation_mode( 'woocommerce-to-sheets' ) ) {
				return;
			}
			$token_id = isset( $args['token_id'] ) ? absint( $args['token_id'] ) : 0;
			ssgsw_sales_update_post_request( $product_id, $token_id, $vendor_request, ! empty( $args['function_id'] ) );
		}

		/**
		 * Check if the ultimate version plugin file exists.
		 *
		 * @return bool
		 */
		public function is_plugin_installed_ult() {
			if ( file_exists( WP_PLUGIN_DIR . '/' . $this->ult_version ) ) {
				return true;
			}
			return false;
		}

		/**
		 * Check if the ultimate version plugin is active.
		 *
		 * @return bool
		 */
		public function is_plugin_activated_ult() {
			if ( is_plugin_active( $this->ult_version ) ) {
				return true;
			}

			return false;
		}


		/**
		 * Check if the ultimate plugin version falls within the 2.0.2–2.0.5 range.
		 *
		 * @return bool
		 */
		public function get_ult_version() {
			$plugin_data = get_plugin_data( WP_PLUGIN_DIR . '/' . $this->ult_version );
			if ( $plugin_data ) {
				 $plugin_version = $plugin_data['Version'];
				if ( $plugin_version > '2.0.2' && $plugin_version < '2.0.5' ) {
					return true;
				} else {
					return false;
				}
			}
			return true;
		}

		/**
		 * AJAX handler: mark AppScript setup as complete (step 4).
		 */
		public function sssgw_appscript_improved() {
			if ( isset( $_POST ) ) {
				$security = isset($_POST['nonce']) ? sanitize_text_field( wp_unslash($_POST['nonce']) ) : '';
				if ( ! isset( $security ) || ! wp_verify_nonce( $security, 'ssgsw_nonce2' ) ) {
					wp_die( -1, 403 );
				}
				if ( ! current_user_can( 'manage_options' ) ) {
					return false;
				}
				if ( ! is_user_logged_in() ) {
					return false;
				}
				update_option('ssgsw_setup_step', 4 );
				wp_send_json([
					'url' => admin_url('admin.php?page=ssgsw-admin'),
				]);
			}
			die();
		}

		/**
		 * AJAX handler: mark the plugin key as already updated.
		 */
		public function ssgsw_already_updated_keyd() {
			if ( isset( $_POST ) ) {
				$security = isset($_POST['nonce']) ? sanitize_text_field( wp_unslash($_POST['nonce']) ) : '';
				if ( ! isset( $security ) || ! wp_verify_nonce( $security, 'ssgsw_nonce2' ) ) {
					wp_die( -1, 403 );
				}
				if ( ! current_user_can( 'manage_options' ) ) {
					return false;
				}
				if ( ! is_user_logged_in() ) {
					return false;
				}
				update_option('ssgsw_new_user_activated_key15', '1' );
				update_option('ssgsw_already_updated_key14', '1' );
				wp_send_json([
					'success' => true,
				]);
			}

			die();
		}

		/**
		 * Check if the current request originated from a known product importer.
		 *
		 * @return bool
		 */
		public function is_importing_check() {
			if ( ! empty( $_SERVER['HTTP_REFERER'] ) ) {
				$query = wp_parse_url( sanitize_url( wp_unslash( $_SERVER['HTTP_REFERER'] ) ), PHP_URL_QUERY );
				parse_str( $query, $params );
				if ( isset( $params['page'] ) ) {
					if ( 'product_importer' === $params['page'] ) {
						return true;
					}
					if ( 'pmxi-admin-import' === $params['page'] ) {
						return true;
					}
					if ( 'wt_import_export_for_woo_basic_import' === $params['page'] ) {
						return true;
					}
				}
			}

			return apply_filters( 'ssgsw_is_importing', false );
		}

		/**
		 * Capture old SKU before WC saves a new one.
		 *
		 * @param \WC_Product $product WooCommerce product object.
		 */
		public function capture_old_sku_before_save( $product ) {
			$product_id = $product->get_id();
			if ( ! $product_id ) {
				return;
			}

			// Only capture if SKU is actually changing
			$current_sku_in_db = get_post_meta( $product_id, '_sku', true );
			$new_sku = $product->get_sku( 'edit' );

			if ( $new_sku && $new_sku !== $current_sku_in_db ) {
				update_post_meta( $product_id, '_ssgsw_old_sku_temp', $current_sku_in_db );
			}
		}

		/**
		 * Sync product to sheet after WooCommerce product save.
		 *
		 * @param \WC_Product $products    Saved product object.
		 * @param object      $data_store  Data store instance.
		 */
		public function after_save_product( $products, $data_store ) {

			if ( $this->is_importing_check() ) {
				if ( ! get_option( 'ssgsw_license_sync', false ) ) {
					update_option( 'ssgsw_license_sync', true );
				}
				if ( ! get_option( 'ssgsw_ultimate_license_active', false ) ) {
					update_option( 'ssgsw_ultimate_license_active', true );
				}
				return;
			}

			$product_id = $products->get_id();

			// Detect SKU changes before any early returns to ensure token configurations are updated globally
			$old_sku = get_post_meta( $product_id, '_ssgsw_old_sku_temp', true );
			$new_sku = $products->get_sku();
			if ( $old_sku && $old_sku !== $new_sku ) {
				do_action( 'ssgsw_product_sku_changed', $product_id, $old_sku, $new_sku );
			}

			// A Sheet -> WooCommerce chunk is being applied in this request. It writes these
			// rows back to the sheet itself (one batch call) and notifies connected stores once,
			// so don't echo each saved product back to the sheet here (that was 2 full-sheet
			// reads + 1 write per product: Google quota exceeded, requests running for minutes).
			if ( function_exists( 'ssgsw_sheet_import_running' ) && ssgsw_sheet_import_running() ) {
				return;
			}

			$get_body = ssgsw_multistore_get_body_data();

			if ( isset( $get_body->refarance_shop ) && $get_body->refarance_shop ) {
				// We still need to clean up temp meta even when returning early for remote requests
				$enable_cron_sync = wp_validate_boolean( ssgsw_get_option( 'enable_cron_sync', false ) );
				if ( ! $enable_cron_sync ) {
					delete_post_meta( $product_id, '_ssgsw_old_sku_temp' );
				}

				// Allow sheet row deletion for trashed products
				if ( 'trash' === $products->get_status() ) {
					// triggers sheet row deletion
					$this->cron_event_set( $product_id, false );
				} else {
					// Even though we prevent webhook propagation (to avoid infinite loops with the remote site),
					// we MUST still update our own local Main Sheet to reflect the incoming remote changes.
					if ( $this->app->is_plugin_ready_setup() ) {
						if ( 'product' === get_post_type( $product_id ) || 'product_variation' === get_post_type( $product_id ) ) {
							$this->cron_event_set( $product_id, true );
						}
					}
				}
				// still skip normal sync propagation for all other cases
				return false;
			}

			do_action('ssgsw_collection_of_update_ids', [ $product_id ], false, '');

			// Clean up temp meta if cron sync is disabled
			$enable_cron_sync = wp_validate_boolean( ssgsw_get_option( 'enable_cron_sync', false ) );

			if ( ! $enable_cron_sync ) {
				delete_post_meta( $product_id, '_ssgsw_old_sku_temp' );
			}

			if ( ! $this->app->is_plugin_ready_setup() ) {
				return __('Plugin is not ready to use.', 'stock-sync-with-google-sheet-for-woocommerce');
			}

			if ( 'product' === get_post_type($product_id) || 'product_variation' === get_post_type($product_id) ) {
				$this->cron_event_set($product_id, true);
			}
		}

		/**
		 * Schedule or immediately run a sheet sync for the given product.
		 *
		 * @param int  $product_id  Product ID.
		 * @param bool $function_id Sync function identifier.
		 */
		public function cron_event_set( $product_id, $function_id = false ) {
			// Single funnel for the per-product WooCommerce -> Sheet sync. Never run it while
			// a Sheet -> WooCommerce chunk is being applied in this request (the chunk does
			// its own write-back); this covers any hook that reaches here during the import.
			if ( function_exists( 'ssgsw_sheet_import_running' ) && ssgsw_sheet_import_running() ) {
				return;
			}

			$current_user_id = get_current_user_id();
			$check_exit = sssgsw_is_any_marketplace_vendor($current_user_id);
			$enable_live = ssgsw_sync_validation_mode('woocommerce-to-sheets');
			if ( $enable_live ) {
				ssgsw_sales_update_post_request($product_id, $current_user_id, $check_exit, $function_id);
			}
			// sent live-sync data to sheet
			$check_multi_vendor_active = get_option('ssgsw_multi_vendor_active', false);

			if ( $check_multi_vendor_active && ssgsw_platinum_activated() ) {
				$author_id = get_post_field( 'post_author', $product_id );
				$product_vendor_check = true;
				$vendor_setup_exits = ssgsw_vendor_setup_exits($author_id);
				if ( ( $current_user_id === $author_id ) && $vendor_setup_exits ) {
					$author_id = 1;
					$options_values = get_option(SSGSW_PREFIX . 'spreadsheet_url');
					if ( ! $options_values ) {
						return false;
					}
					$product_vendor_check = false;
				} else {
					if ( $current_user_id === $author_id ) {
						return false;
					} else {
						if ( ! $vendor_setup_exits ) {
							return false;
						}
					}
				}

				$args =
					[
						[
							'product_id'      => $product_id,
							'token_id'        => $author_id,
							'vendor_request'  => $product_vendor_check,
							'function_id'     => $function_id,
						],
					];
				wp_clear_scheduled_hook( 'ssgsw_vendor_product_update', $args );
				wp_schedule_single_event( time() + 5, 'ssgsw_vendor_product_update', $args);
			}
		}

		/**
		 * Schedule a sheet sales update when a WooCommerce order status changes.
		 *
		 * @param int    $order_id   Order ID.
		 * @param string $old_status Previous order status.
		 * @param string $new_status New order status.
		 * @param object $order      WC_Order object.
		 */
		public function woocommerce_order_status_changed( $order_id, $old_status, $new_status, $order ) {

			$items = $order->get_items();
			$product_ids = array();
			foreach ( $items as $item_id => $item ) {
				$product_id = $item->get_product_id();
				$product_ids[] = $product_id;
			}
			$args =
			[
				[
					'order_id'   => $order_id,
					'product_ids' => $product_ids,
					'status'     => $new_status,
				],
			];
			do_action('ssgsw_sale_update_hook', $args);
			if ( is_array($product_ids) && ! empty($product_ids) ) {
				do_action('ssgsw_collection_of_update_ids', $product_ids, false, '');
			}
			if ( ! $this->app->is_plugin_ready_setup() ) {
				return __('Plugin is not ready to use.', 'stock-sync-with-google-sheet-for-woocommerce');
			}
			wp_clear_scheduled_hook( 'ssgsw_sales_update', $args );
			wp_schedule_single_event( time() + 5, 'ssgsw_sales_update', $args );
		}

		/**
		 * Sync product to sheet after bulk or quick edit save.
		 *
		 * @param \WC_Product $products Saved product object.
		 */
		public function after_product_quick_edit( $products ) {

			if ( $this->is_importing_check() ) {
				if ( ! get_option( 'ssgsw_license_sync', false ) ) {
					update_option( 'ssgsw_license_sync', true );
				}
				if ( ! get_option( 'ssgsw_ultimate_license_active', false ) ) {
					update_option( 'ssgsw_ultimate_license_active', true );
				}
				return;
			}

			$product_id = $products->get_id();
			$get_body = ssgsw_multistore_get_body_data();
			if ( isset($get_body->refarance_shop) && $get_body->refarance_shop ) {
				return false;
			}
			do_action('ssgsw_collection_of_update_ids', [ $product_id ], false, '');
			if ( ! $this->app->is_plugin_ready_setup() ) {
				return __('Plugin is not ready to use.', 'stock-sync-with-google-sheet-for-woocommerce');
			}

			$this->cron_event_set($product_id, false);
		}

		/**
		 * Sync product variation to sheet after variation save.
		 *
		 * @param int    $product_id Product/variation ID.
		 * @param object $products   WooCommerce product object.
		 */
		public function after_update_product_variation( $product_id, $products ) {

			if ( $this->is_importing_check() ) {
				if ( ! get_option( 'ssgsw_license_sync', false ) ) {
					update_option( 'ssgsw_license_sync', true );
				}
				if ( ! get_option( 'ssgsw_ultimate_license_active', false ) ) {
					update_option( 'ssgsw_ultimate_license_active', true );
				}
				return;
			}

			$get_body = ssgsw_multistore_get_body_data();
			if ( isset($get_body->refarance_shop) && $get_body->refarance_shop ) {
				return false;
			}
			do_action('ssgsw_collection_of_update_ids', [ $product_id ], false, '');
			if ( ! $this->app->is_plugin_ready_setup() ) {
				return __('Plugin is not ready to use.', 'stock-sync-with-google-sheet-for-woocommerce');
			}
			$this->cron_event_set( $product_id, false);
		}

		/**
		 * Output admin footer CSS and JS for menu styling and settings URL handling.
		 */
		public function add_some_css() {
			$settings_url = admin_url('/admin.php?page=ssgsw-admin#settings');
			?>
				<style>

					<?php
					$start_date = strtotime( '2025-11-17' );
					$end_date   = strtotime( '2025-12-04' );
					$current_time = current_time( 'timestamp' );
					if ( $current_time >= $start_date && $current_time <= $end_date ) {
						?>
						._wppool-popup-button {
							padding: 10px 30px !important;
							height: 51px !important;
						}
						<?php
					} else {
						?>
						._wppool-popup-button {
							padding: 0px 40px !important;
							height: 51px !important;
						}
						<?php
					}
					?>
					#adminmenu .wp-submenu li a[href*="ssgsw-add-ons"] {
						border-top: 0.5px solid #5a5f67 !important;
						padding-top: 9px !important; 
					}
			
					#adminmenu .wp-submenu li a[href*="ssgsw-admin-log"] {
						border-top: 0.5px solid #5a5f67 !important; 
						padding-top: 5px !important; 
					}
				
					#adminmenu .wp-submenu li a[href*="ssgsw-multivendor"] {
						border-top: none !important;
					}

					#adminmenu .wp-submenu li:has(a[href*="ssgsw-add-ons"]) > .wp-submenu li.wp-submenu-head {
						display: none;
					}

					
					span.flex_new_icons_nav {
						background: #D1FAE5;
						padding: 0px 6px 2px 6px;
						border-radius: 10px;
						color: #065f46;
						font-weight: 600;
						font-size:12px;
					}
					.ssgsw_appscript_notice3 {
						padding: 1px;
						background: #f6dade;
						text-align: center;
						border-radius: 1px;
						font-size: 14px !important;
						margin: none !important;
						position: relative;
						margin-top:5px;
						margin-bottom: 5px;
					};
					.ssgsw_remove_text_dec{
						text-decoration: none !important;
						font-size: 14px;
					}
					.ssgsw_appscript_notice3 a{
						text-decoration: none !important;
						font-size: 14px;
					};
					.ssgsw_appscript_notice3 p {
						font-size:14px !important;
					};
					.ssgsw_extra_strong {
						font-weight: 700 !important;
					}
					.ssgsw-wrapper .ssgs-check .check2:checked{
						background: #FC4486;
						border: none !important;
					}
					.ssgsw-wrapper .ssgs-check .check2{
						background: #E74F6A;
						border: none !important;
					}
					.ssgsw_list_option {
						position: absolute;
						right: 35px;
						top: 20px;
						z-index: 99;
						background-color: #f0f0f1;
						text-align: left !important;
						padding-left: 14px;
						padding-right: 20px;
					}
					.ssgsw_skip_next_time {
						font-weight: 600;
					}
					span.ssgsw_dismiss_notice {
						opacity: 0.7;
					}
					@media screen and (max-width: 782px) {
						.ssgsw_notice_dismiss {
							padding: 13px;
						}
					}
					.ssgsw_notice_dismiss {
						position: absolute;
						top: 0;
						right: 1px;
						border: none;
						margin: 0;
						padding: 9px;
						background: 0 0;
						color: #787c82;
						cursor: pointer;
					}
					.ssgsw_appscript_notice3 .notice-dismiss {
						display: none;
					}
					.ssgsw_remove_text_dec{
						color:#005ae0;
						cursor:pointer;
					}
					.ssgss_imporved_tooltip {
						cursor: pointer;
						position: relative;
						background: #e4e6eb;
						color: gray;
						display: flex;
						align-items: center;
						justify-content: center;
						width: 30px;
						height: 30px;
						box-sizing: border-box;
						border-radius: 42px;
						cursor: pointer;
						transition: all 0.2s ease;
					}
					.ssgss_imporved_tooltip:hover {
						background:#0C5F9A;
						color:#fff !important;
					}
					.ssgsw_appscript_notice {
						position: absolute;
						top: -14px;
						right: -10px;
						z-index: 9999;
						padding: 17px;
						color: #767676;
						opacity: 0.8;
					}
					.ssgsw_bulet_point_option {
						width: 10px;
						background-color: #ffba00;
						z-index: 9999;
						height: 10px;
						top: 20px;
						left: 38px;
						border-radius: 50%;
						position: absolute;
					}
					.ssgsw_dismiss_common {
						cursor: pointer;
					}
					.ssgsw_tooltip .ssgsw_tooltiptext {
						visibility: hidden;
						width: 220px;
						color: #fff;
						background: #141b38;
						text-align: center;
						border-radius: 6px;
						padding: 5px 0;
						position: absolute;
						z-index: 1;
						right: 40px;
						top: 20px;
					}
					.ssgsw_tooltip:hover .ssgsw_tooltiptext {
						visibility: visible;
					}
				</style>
				<?php
				$safe_settings_url = esc_url( $settings_url );
				?>
				<script>
					jQuery(document).ready(function($) {
						const settingsUrl = <?php echo wp_json_encode( $safe_settings_url ); ?>;

						// Attach a click event listener to the "Settings" link
						$('#toplevel_page_ssgsw-admin ul li a').on('click', function(event) {
							if (this.href.includes('admin.php?page=ssgsw-admin#settings')) {
								event.preventDefault();
								window.location.replace(this.href); // Navigate to the new URL
								location.reload();
							}
						});

						// Check the current URL and update classes
						if (window.location.href === settingsUrl) {
							const dashboardLink = $('#toplevel_page_ssgsw-admin .wp-first-item.current');
							const settingsLink = $('a[href="admin.php?page=ssgsw-admin#settings"]');

							if (dashboardLink.length) {
								dashboardLink.removeClass('current'); // Remove "current" class from Dashboard link
							}

							if (settingsLink.length) {
								settingsLink.closest('li').addClass('current'); // Add "current" class to Settings parent <li>
							}
						}
					});
				</script>
			<?php
		}

		/**
		 * Register all filter hooks.
		 */
		public function add_filters() {
			// Add promotional link to plugin action links.
			add_filter('plugin_action_links_' . plugin_basename(SSGSW_FILE), [ $this, 'add_plugin_action_links' ]);

			// Add promotional link to plugin meta links.
			add_filter('plugin_row_meta', [ $this, 'add_plugin_meta_links' ], 10, 2);

			add_filter('ssgsw_get_credentials', [ $this, 'ssgsw_get_credentials_callback' ]);

			add_filter('ssgs_get_column', [ $this, 'ssgsw_get_column_callback' ], 10, 3);
		}

		/**
		 * Register plugin admin menu and submenus.
		 */
		public function add_admin_menu() {
			add_menu_page(
			__('FlexStock', 'stock-sync-with-google-sheet-for-woocommerce'),
			__('FlexStock', 'stock-sync-with-google-sheet-for-woocommerce'),
			'manage_options',
			'ssgsw-admin',
			[ $this, $this->app->is_setup_complete() ? 'render_admin_page' : 'render_setup_page' ],
			SSGSW_PUBLIC . 'images/logo.svg',
			56
			);

			if ( ! $this->app->is_setup_complete() || ! $this->app->is_woocommerce_activated() ) {
				add_submenu_page(
				'ssgsw-admin',
				__('FlexStock', 'stock-sync-with-google-sheet-for-woocommerce'),
				__('Setup', 'stock-sync-with-google-sheet-for-woocommerce'),
				'manage_options',
				'ssgsw-admin',
				[ $this, 'render_setup_page' ],
				0
				);
			} else {
				add_submenu_page(
				'ssgsw-admin',
				__('FlexStock', 'stock-sync-with-google-sheet-for-woocommerce'),
				__('Dashboard', 'stock-sync-with-google-sheet-for-woocommerce'),
				'manage_options',
				'ssgsw-admin',
				[ $this, 'render_admin_page' ],
				99
				);
				add_submenu_page(
					'ssgsw-admin',
					__('FlexStock', 'stock-sync-with-google-sheet-for-woocommerce'),
					__('Settings', 'stock-sync-with-google-sheet-for-woocommerce'),
					'manage_options',
					'ssgsw-admin&tab=settings',
					[ $this, 'render_admin_page' ],
					99
					);
				// Sales Analytics: its own page (tabs Settings | Analytics), not part of the FlexStock app header nav.
				add_submenu_page(
					'ssgsw-admin',
					__('Sales Analytics', 'stock-sync-with-google-sheet-for-woocommerce'),
					__('Sales Analytics', 'stock-sync-with-google-sheet-for-woocommerce'),
					'manage_options',
					'ssgsw-analytics',
					[ $this, 'render_analytics_page' ],
					99
					);
			}
			add_submenu_page(
				'ssgsw-admin',
				__('FlexStock', 'stock-sync-with-google-sheet-for-woocommerce'),
				__('Add-ons <span class="flex_new_icons_nav">New</span>', 'stock-sync-with-google-sheet-for-woocommerce'),
				'manage_options',
				'ssgsw-add-ons',
				[ $this, 'render_addons_page' ],
				99
				);
				do_action('ssgsw_before_log_menu');

				do_action('ssgsw_multistore_menu');
				add_submenu_page(
					'ssgsw-admin',
					__('FlexStock', 'stock-sync-with-google-sheet-for-woocommerce'),
					__('Log', 'stock-sync-with-google-sheet-for-woocommerce'),
					'manage_options',
					'ssgsw-admin-log',
					[ $this, 'render_log_page' ],
					99
				);
				do_action('ssgsw_end_of_menu');
		}

		/**
		 * Render the Sales Analytics admin page.
		 */
		public function render_analytics_page() {
			$this->render_react_root( 'analytics' );
		}

		/**
		 * Old Analytics links (FlexStock submenu, ?tab=analytics) move to the Sales Analytics page.
		 * The URL fragment (#/analytics/...) is kept by the browser across the redirect.
		 */
		public function redirect_legacy_analytics() {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only routing, no state change.
			$page = isset( $_GET['page'] ) ? sanitize_text_field( wp_unslash( $_GET['page'] ) ) : '';
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$tab = isset( $_GET['tab'] ) ? sanitize_text_field( wp_unslash( $_GET['tab'] ) ) : '';
			if ( 'ssgsw-admin' === $page && 'analytics' === $tab && ! headers_sent() && current_user_can( 'manage_options' ) ) {
				// Relative on purpose: keeps the host the admin is using (local dev sites often differ from home_url).
				wp_safe_redirect( 'admin.php?page=ssgsw-analytics' );
				exit;
			}
		}

		/**
		 * Render the main admin dashboard page.
		 */
		public function render_admin_page() {
			// React reads ?tab=settings itself, so no server redirect is needed.
			$this->render_react_root( 'dashboard' );
		}

		/**
		 * Render the Add-ons admin page.
		 */
		public function render_addons_page() {
			$this->render_react_root( 'addons' );
		}

		/**
		 * Render the Log admin page.
		 */
		public function render_log_page() {
			$this->render_react_root( 'logs' );
		}

		/**
		 * Render the setup wizard page.
		 */
		public function render_setup_page() {
			$this->app->reset_options(false);
			$this->render_react_root( 'setup' );
		}

		/**
		 * Print the React app mount node once per request.
		 *
		 * The top-level page and the "Setup" submenu share a page hook, so both callbacks
		 * can run on the same request.
		 *
		 * @param string $page Initial screen: 'dashboard', 'setup', 'addons', 'logs' or 'analytics'.
		 */
		private function render_react_root( $page ) {
			if ( self::$react_root_rendered ) {
				return;
			}
			self::$react_root_rendered = true;

			printf(
				'<div id="ssgsw_dashboard" class="ssgsw-react" data-page="%s" data-context="admin"></div>',
				esc_attr( $page )
			);
		}

		/**
		 * One-time upgrade step for the removal of the backend licence gates.
		 *
		 * Licence deactivation never reset the Pro options, the gates only hid them. Without the
		 * gates those options would switch their features on, so unlicensed sites get the free
		 * values once (react-conver.md §10.4). Runs on admin_init, after Ultimate's licence
		 * client has loaded on init.
		 */
		public function migrate_pro_options() {
			if ( get_option( 'ssgsw_pro_gates_migrated' ) ) {
				return;
			}

			global $ssgsw_license;
			// Ultimate is active but its licence client did not load: decide on a later request.
			if ( $this->app->is_ultimate_activated() && ! $ssgsw_license ) {
				return;
			}

			if ( ! $this->app->is_license_valid() ) {
				ssgsw_reset_pro_options();
			}
			update_option( 'ssgsw_pro_gates_migrated', SSGSW_VERSION );
		}

		/**
		 * Ultimate now provides the Pro columns, imports, dropdowns and filters through hooks
		 * (react-conver.md §23.6). An older Ultimate does not, so those features would stop
		 * without any error; tell the admin to update it.
		 */
		public function outdated_ultimate_notice() {
			if ( ! current_user_can( 'activate_plugins' ) || ! $this->app->is_ultimate_activated() || has_action( 'ssgsw_import_pro_fields' ) ) {
				return;
			}
			printf(
				'<div class="notice notice-warning"><p>%s</p></div>',
				esc_html__( 'FlexStock Ultimate needs an update to work with this version of FlexStock. Until it is updated, Ultimate features are turned off.', 'stock-sync-with-google-sheet-for-woocommerce' )
			);
		}

		/**
		 * Safety net scheduled by Ultimate when it is deactivated (FlexOrder's
		 * handle_pro_deactivated_cron): reset the Pro options unless Ultimate is back with a licence.
		 */
		public function handle_pro_deactivated() {
			global $ssgsw_license;

			if ( $this->app->is_ultimate_activated() && ( ! $ssgsw_license || $this->app->is_license_valid() ) ) {
				return;
			}
			ssgsw_reset_pro_options();
		}

		/**
		 * Redirect to settings page after version 3.12 upgrade if not already done.
		 *
		 * @param object $hook Current screen object.
		 */
		public function redirect_to_admin_pag_sync( $hook ) {
			if ( ! $this->app->is_plugin_ready_setup() ) {
				update_option('ssgsw_version_3_12_sync', true);
				return;
			}
			if ( headers_sent() ) {
				return;
			}
			$version = get_option('ssgsw_version_3_12_sync', false);
			if ( ! $version ) {
				update_option('ssgsw_license_sync', true);
				update_option('ssgsw_version_3_12_sync', true);
				wp_safe_redirect(admin_url('admin.php?page=ssgsw-admin#settings'));
				exit();
			}
		}

		/**
		 * Redirect to the admin page after plugin activation.
		 */
		public function redirect_to_admin_page() {

			$redirect_to_admin_page = get_option('ssgsw_redirect_to_admin_page', 0);
			if ( wp_validate_boolean( $redirect_to_admin_page ) ) {
				update_option('ssgsw_redirect_to_admin_page', 0);
				wp_safe_redirect( admin_url( 'admin.php?page=ssgsw-admin' ) );
				exit;
			}
		}

		/**
		 * Add Settings and Get Ultimate links to the plugin action links.
		 *
		 * @param array $links Existing action links.
		 * @return array
		 */
		public function add_plugin_action_links( $links ) {

			if ( $this->app->is_setup_complete() ) {
				$links[] = '<a href="' . admin_url('admin.php?page=ssgsw-admin') . '">' . __('Settings', 'stock-sync-with-google-sheet-for-woocommerce') . '</a>';
			} else {
				$links[] = '<a href="' . admin_url('admin.php?page=ssgsw-admin') . '">' . __('Setup', 'stock-sync-with-google-sheet-for-woocommerce') . '</a>';
			}

			if ( ! $this->app->is_license_valid() ) {
				$links[] = wp_sprintf( '<a class="ssgsw-promo ssgsw-ultimate-button small" href="javascript:;"> <span class="ssgsw-ultimate-button">%s</span></a>', __('Get Ultimate', 'stock-sync-with-google-sheet-for-woocommerce') );
			}

			return $links;
		}

		/**
		 * Add Docs and Support links to the plugin row meta.
		 *
		 * @param array  $links Existing meta links.
		 * @param string $file  Plugin basename.
		 * @return array
		 */
		public function add_plugin_meta_links( $links, $file ) { //phpcs:ignore
			if ( ! plugin_basename( SSGSW_FILE ) ) {
				$links[] = wp_sprintf('<a target="_blank" href="https://wppool.dev/docs-category/stock-sync-with-google-sheet-for-woocommerce/"> <span class="dashicons dashicons-media-document" aria-hidden="true" style="font-size:16px;line-height:1.2"></span>%s</a>', __('Docs', 'stock-sync-with-google-sheet-for-woocommerce'));
				$links[] = wp_sprintf('<a target="_blank" href="https://wppool.dev/contact/"> <span class="dashicons dashicons-editor-help" aria-hidden="true" style="font-size:16px;line-height:1.2"></span>%s</a>', __('Support', 'stock-sync-with-google-sheet-for-woocommerce'));
			}
			return $links;
		}

		/**
		 * Output admin menu icon CSS and add-ons flip animation styles.
		 */
		public function admin_menu_icon_css() {
			printf('<style>%s</style>', '#adminmenu .toplevel_page_ssgsw-admin div.wp-menu-image img { 
				width: 18px;
				height: 18px;
			};');
			?>
			<style>
		
			.addons-container {
				opacity: 0; /* Start invisible */
				transform: rotateY(-90deg); /* Start rotated */
				animation: flipIn 1s ease-out forwards; /* Apply animation */
				transform-origin: center center; /* Ensure it flips from its center */
			}

				@keyframes flipIn {
					0% {
						opacity: 0;
						transform: rotateY(-90deg) scale(0.8);
					}
					50% {
						opacity: 1;
						transform: rotateY(0deg) scale(1.05); /* Slight overshoot for bounce */
					}
					100% {
						opacity: 1;
						transform: rotateY(0deg) scale(1);
					}
				}
			</style>
			
			<?php
		}

		/**
		 * Enqueue admin scripts and styles for plugin pages.
		 *
		 * @param string $hook Current admin page hook.
		 */
		public function admin_enqueue_scripts( $hook ) {

			wp_enqueue_style('ssgsw-global-css', SSGSW_PUBLIC . 'css/global.css', [], SSGSW_VERSION);

			// The Log page has no notices or Headway widget, only the app bundle.
			if ( 'flexstock_page_ssgsw-admin-log' === $hook ) {
				if ( current_user_can( 'manage_options' ) ) {
					wp_enqueue_style('ssgsw-admin-css', SSGSW_PUBLIC . 'css/admin.min.css', [], SSGSW_VERSION);
					wp_enqueue_style('ssgsw-setup-wizard-css', SSGSW_PUBLIC . 'css/setup-wizard.css', [], SSGSW_VERSION);
					wp_enqueue_style('ssgsw-custom-css', SSGSW_PUBLIC . 'css/custom.css', [], SSGSW_VERSION);
					$this->enqueue_react_app();
				}
				return;
			}
			$pages = [ 'toplevel_page_ssgsw-admin', 'edit.php', 'plugins.php', 'index.php', 'flexstock_page_ssgsw-add-ons', 'flexstock_page_ssgsw-multivendor', 'flexstock_page_ssgsw-multistore', 'flexstock_page_ssgsw-analytics' ];
			$pages2 = [ 'toplevel_page_ssgsw-admin', 'flexstock_page_ssgsw-add-ons', 'flexstock_page_ssgsw-multivendor', 'flexstock_page_ssgsw-multistore', 'flexstock_page_ssgsw-analytics' ];

			if ( ! in_array($hook, $pages) ) {
				return;
			}

			wp_enqueue_script('ssgsw-notice-js', SSGSW_PUBLIC . 'js/notice.js', [ 'jquery', 'wp-i18n' ], SSGSW_VERSION, true);
			wp_set_script_translations( 'ssgsw-notice-js', 'stock-sync-with-google-sheet-for-woocommerce', SSGSW_PATH . 'languages' );
			wp_localize_script('ssgsw-notice-js', 'ssgsw_notice_data', [
				'ajax_url' => admin_url('admin-ajax.php'),
				'nonce'    => wp_create_nonce('ssgsw_nonce2'),
				'current_page' => $hook,
			]);

			// check if we are on product edit page.
			if ( 'edit.php' === $hook && 'product' !== get_current_screen()->post_type ) {
				return;
			}

			// Security fix: the admin app localizes ssgsw_script, which carries the
			// REST bearer token. Only load it for users who can manage the plugin
			// (the plugin's own admin pages already require manage_options), so the
			// token is never exposed to low-privilege users (e.g. subscribers who can
			// reach the Dashboard). The lightweight, token-free notice block above
			// still loads for everyone who reaches these screens.
			if ( ! current_user_can( 'manage_options' ) ) {
				return;
			}

			wp_enqueue_style('ssgsw-admin-css', SSGSW_PUBLIC . 'css/admin.min.css', [], SSGSW_VERSION);
			wp_enqueue_style('ssgsw-setup-wizard-css', SSGSW_PUBLIC . 'css/setup-wizard.css', [], SSGSW_VERSION);
			if ( in_array( $hook, $pages2 ) ) {
				wp_enqueue_style('ssgsw-custom-css', SSGSW_PUBLIC . 'css/custom.css', [], SSGSW_VERSION);
				// vendor-fix - load Headway via wp_enqueue_script instead of DOM injection
				wp_enqueue_script( 'ssgsw-headway', SSGSW_PUBLIC . 'js/widget.js', [], null, true );
			}

			if ( in_array( $hook, [ 'toplevel_page_ssgsw-admin', 'flexstock_page_ssgsw-add-ons', 'flexstock_page_ssgsw-analytics' ], true ) ) {
				$this->enqueue_react_app();
				return;
			}

			// Products list, plugins.php and the WP Dashboard only need the buttons, promo links
			// and the licence-change resync (react-conver.md §23.3).
			if ( in_array( $hook, [ 'edit.php', 'plugins.php', 'index.php' ], true ) ) {
				$this->enqueue_product_buttons( $this->app->localized_script() );
				return;
			}

			// The Multi-Store add-on depends on the ssgsw-admin-js handle and window.ssgsw_script,
			// not on Alpine, so a script-only stand-in keeps it working.
			if ( 'flexstock_page_ssgsw-multistore' === $hook ) {
				$this->enqueue_compat_handle();
				return;
			}

			if ( 'flexstock_page_ssgsw-multivendor' !== $hook ) {
				return;
			}

			// The multivendor add-on's own settings page (its templates/vendor-setting.php) still uses
			// FlexStock's prebuilt Alpine "dashboard" component and select2. Kept for that page only
			// until the add-on drops Alpine.
			wp_enqueue_style('ssgsw-select2-css', SSGSW_PUBLIC . 'css/select2.css', [], SSGSW_VERSION);
			wp_enqueue_script('ssgsw-select2-js', SSGSW_PUBLIC . 'js/select2.js', [ 'jquery' ], SSGSW_VERSION, true);
			wp_enqueue_script('ssgsw-admin-js', SSGSW_PUBLIC . 'js/admin.min.js', [ 'jquery', 'wp-i18n' ], SSGSW_VERSION, true);
			wp_set_script_translations( 'ssgsw-admin-js', 'stock-sync-with-google-sheet-for-woocommerce', SSGSW_PATH . 'languages' );
			wp_localize_script('ssgsw-admin-js', 'ssgsw_script', $this->app->localized_script());
		}

		/**
		 * Enqueue the React admin app built by webpack.react.config.js.
		 */
		private function enqueue_react_app( $data = null ) {
			$asset = include SSGSW_PATH . 'build/index.asset.php';

			wp_enqueue_script( 'ssgsw-react-app', SSGSW_URL . 'build/index.js', $asset['dependencies'], $asset['version'], true );
			wp_set_script_translations( 'ssgsw-react-app', 'stock-sync-with-google-sheet-for-woocommerce', SSGSW_PATH . 'languages' );
			if ( null === $data ) {
				$data           = $this->app->localized_script();
				$data['addons'] = $this->app->get_addons_data();
			}
			$data['settings_ui'] = $this->app->get_settings_ui_data();
			wp_localize_script( 'ssgsw-react-app', 'ssgsw_script', $data );

			// Loaded after the legacy stylesheets so the scoped .ssgsw-react layer can refine them.
			// index.asset.php only hashes the JS, so version the CSS by its own contents.
			$css_file = SSGSW_PATH . 'build/index.css';
			if ( file_exists( $css_file ) ) {
				wp_enqueue_style( 'ssgsw-react-app', SSGSW_URL . 'build/index.css', [ 'ssgsw-admin-css', 'ssgsw-setup-wizard-css', 'ssgsw-custom-css' ], substr( md5_file( $css_file ), 0, 20 ) );
			}
		}

		/**
		 * Register ssgsw-admin-js as a script-only handle carrying ssgsw_script, without Alpine.
		 */
		private function enqueue_compat_handle() {
			$asset_file = SSGSW_PATH . 'build/compat.asset.php';
			$asset      = file_exists( $asset_file ) ? include $asset_file : [ 'version' => SSGSW_VERSION ];

			wp_enqueue_script( 'ssgsw-admin-js', SSGSW_URL . 'build/compat.js', [], $asset['version'], true );
			wp_localize_script( 'ssgsw-admin-js', 'ssgsw_script', $this->app->localized_script() );
		}

		/**
		 * Plain-JS "Sync on Google Sheet" / "Get Ultimate" buttons (build/product-buttons.js).
		 *
		 * @param array $data ssgsw_script data (admin or vendor).
		 */
		private function enqueue_product_buttons( $data ) {
			$asset = include SSGSW_PATH . 'build/product-buttons.asset.php';

			wp_enqueue_script( 'ssgsw-product-buttons', SSGSW_URL . 'build/product-buttons.js', $asset['dependencies'], $asset['version'], true );
			wp_set_script_translations( 'ssgsw-product-buttons', 'stock-sync-with-google-sheet-for-woocommerce', SSGSW_PATH . 'languages' );
			// The React app localizes the same object on vendor pages; print it once.
			if ( ! wp_script_is( 'ssgsw-react-app', 'enqueued' ) ) {
				wp_localize_script( 'ssgsw-product-buttons', 'ssgsw_script', $data );
			}
			wp_enqueue_style( 'ssgsw-product-buttons', SSGSW_URL . 'build/product-buttons.css', [], $asset['version'] );
		}

		/**
		 * Enqueue frontend scripts for vendor dashboard pages.
		 *
		 * @param string $hook Current page hook.
		 */
		public function wp_enqueue_scripts( $hook ) {

			$page_id = get_queried_object_id();

			if ( ssgsw_has_wcfm_shortcode($page_id) || ssgws_dokan_saller_page() ) {
				// Security fix: the vendor dashboard script localizes the frontend
				// nonce (and plugin options). Only emit it for users who actually hold
				// a vendor-level role, so a plain customer/subscriber browsing a vendor
				// URL cannot harvest the nonce used by the vendor AJAX branch.
				if ( ! function_exists('flexstock_can_vendor') || ! flexstock_can_vendor() ) {
					return;
				}
				wp_enqueue_style('ssgsw-global-css', SSGSW_PUBLIC . 'css/global.css', [], SSGSW_VERSION);
				wp_enqueue_style('ssgsw-admin-css', SSGSW_PUBLIC . 'css/admin.min.css', [], SSGSW_VERSION);
				wp_enqueue_style('ssgsw-custom-css', SSGSW_PUBLIC . 'css/custom.css', [], SSGSW_VERSION);
				wp_enqueue_style('ssgsw-setup-wizard-css', SSGSW_PUBLIC . 'css/setup-wizard.css', [], SSGSW_VERSION);

				// React vendor screens, plain-JS product buttons and the add-on notice compat script
				// (react-conver.md §23.3).
				$data = $this->app->localized_script_vendor();
				$this->enqueue_react_app( $data );
				$this->enqueue_product_buttons( $data );
				$compat = include SSGSW_PATH . 'build/vendor-compat.asset.php';
				wp_enqueue_script( 'ssgsw-vendor-compat', SSGSW_URL . 'build/vendor-compat.js', $compat['dependencies'], $compat['version'], true );
			}
		}

		/**
		 * Extract and save the spreadsheet ID from the updated spreadsheet URL.
		 *
		 * @param string $spreadsheet_url Full Google Sheets URL.
		 */
		public function updated_spreadsheet_url_callback( $spreadsheet_url ) {

			$sheet_id = preg_replace('/^.*\/d\/(.*)\/.*$/', '$1', $spreadsheet_url);
			if ( empty($sheet_id) ) {
				$sheet_id = preg_replace('/^.*\/d\/(.*)$/', '$1', $spreadsheet_url);

				if ( empty($sheet_id) ) {
					$sheet_id = preg_replace('/^.*\/(.*)$/', '$1', $spreadsheet_url);
				}
			}

			// error_log('Spreadsheet ID: ' . $sheet_id);
			ssgsw_update_option('spreadsheet_id', $sheet_id);
		}

		/**
		 * Decode and unslash Google API credentials from a JSON string.
		 *
		 * @param string $credentials JSON-encoded credentials.
		 * @return array
		 */
		public function ssgsw_get_credentials_callback( $credentials ) {
			$credentials = json_decode($credentials, true);

			return array_map('wp_unslash', $credentials);
		}

		/**
		 * Transform raw column values for Google Sheet output (stock, price, type, attributes, etc.).
		 *
		 * @param mixed  $value Column value.
		 * @param string $key   Column key.
		 * @param object $row   Full product row data.
		 * @return mixed
		 */
		public function ssgsw_get_column_callback( $value, $key, $row ) {

			$column = new Column();

			if ( '_stock' === $key ) {
				// First check: Is stock tracking enabled?
				// _manage_stock = 'yes' means stock quantity tracking is ON
				// _manage_stock = 'no' or not set means stock tracking is OFF
				$stock_tracking_enabled = isset($row->_manage_stock) && 'yes' === $row->_manage_stock;

				// Priority 1: If stock_status is set - use it first
				// This handles the case when "Track stock quantity" is unchecked in WooCommerce
				// WooCommerce defaults to "instock" status even without stock tracking
				if ( isset($row->_stock_status) && ! empty($row->_stock_status) ) {
					$status_display = $column->get_stock_status($row->_stock_status);

					// Only show stock number if:
					// 1. Stock tracking is enabled (_manage_stock = 'yes')
					// AND
					// 2. _stock has valid positive value
					// If stock tracking is OFF, ignore _stock value entirely - it may be stale
					$has_valid_stock = $stock_tracking_enabled
						&& isset($row->_stock) && $row->_stock !== '' && $row->_stock !== null
						&& is_numeric($row->_stock) && $row->_stock > 0;

					if ( $has_valid_stock ) {
						return absint($row->_stock); // Show number
					}
					return $status_display; // Show status only when stock tracking is off or stock is empty
				}

				// Priority 2: If stock tracking is enabled AND quantity exists and > 0, show number
				if ( $stock_tracking_enabled
					&& isset($row->_stock) && $row->_stock !== '' && $row->_stock !== null
					&& is_numeric($row->_stock) && $row->_stock > 0 ) {
					return absint($row->_stock);
				}

				// Priority 3: If stock tracking enabled AND quantity is 0 - ALWAYS show "Out of Stock"
				if ( $stock_tracking_enabled
					&& isset($row->_stock) && is_numeric($row->_stock) && $row->_stock === 0 ) {
					return 'Out of Stock';
				}

				// Default fallback - no stock tracking enabled, default to "In Stock"
				return 'In Stock';
			}

			// ID.
			if ( 'ID' === $key || 'total_sales' === $key ) {

				if ( 'total_sales' === $key && $row->product_type === '' ) {
					return $this->get_variation_sales_count($row->ID);
				}
				return absint( $value );
			}

			// Price.
			if ( in_array( $key, [ '_sale_price', '_regular_price', '_price' ] ) ) {
				if ( is_scalar($value) && is_numeric($value) && $value > 0 ) {
					return "'" . $value;
				}
				return $value;
			}

			if ( 'post_status' === $key ) {
				$status_to_check = $value;
				$product_type = $column->get_product_type($row->product_type);

				if ( isset($product_type) && 'Variation' === $product_type ) {
					$parent_id = ssgsw_get_parent_id_by_child($row->ID);

					$parent_status = ssgsw_check_post_status($parent_id);

					if ( $parent_status ) {
						$status_to_check = $parent_status;
					}
				}
				if ( $status_to_check === 'publish' ) {
					return 'Published';
				} elseif ( $status_to_check === 'pending' ) {
					return 'Pending Review';
				}
				return ucfirst($status_to_check);
			}
			// Product Category.
			if ( 'product_cat' === $key ) {
				if ( ! $row->product_type ) {

					$cat_info = ssgsw_get_product_categories($row->ID);
					if ( $cat_info ) {
						return $column->get_items_by_comma($cat_info);
					}
					return $column->get_items_by_comma($value);
				} else {
					return $column->get_items_by_comma($value);
				}
			}
			if ( in_array( $key, [ 'product_tag', 'product_brand' ], true ) ) {
				return $column->get_items_by_comma( $value );
			}

			// Product type.
			if ( 'product_type' === $key ) {
				return $column->get_product_type($value);
			}

			if ( 'post_excerpt' === $key ) {
				return $row->_variation_description ?? $value;
			}

			if ( '_product_attributes' === $key ) {
				if ( $value ) {
					$value = maybe_unserialize($value);

					$attributes = [];

					foreach ( $value as $attribute ) {

						if ( $attribute['is_taxonomy'] ) {
							$taxonomy_values = wp_get_post_terms( $row->ID, $attribute['name'], [ 'fields' => 'slugs' ] );

							if ( is_array($taxonomy_values) && ! empty($taxonomy_values ) ) {
								$url = [];
								foreach ( $taxonomy_values as $key => $urls ) {
									$url[ $key ] = urldecode($urls);
								}
								$attributes[]    = $attribute['name'] . ': ' . implode(' | ', $url);
							} else {
								$attributes[]    = $attribute['name'] . ': ' . '';
							}
						} elseif ( ! empty($attribute['value']) ) {
							$attributes[] = $attribute['name'] . ': ' . $attribute['value'];
						}
					}

					$attributes = array_filter($attributes);

					return implode(', ', $attributes);
				}
				$attributes = array_filter( (array) $row, function ( $key ) {
					return strpos($key, 'attribute_') !== false;
				}, ARRAY_FILTER_USE_KEY);
				$attributes = array_map(function ( $key, $value ) {
					if ( $value ) {
						return str_replace('attribute_', '', $key) . ': ' . $value;
					} else {
						return '';
					}
				}, array_keys($attributes), $attributes);

				$attributes = array_filter($attributes);

				return implode(', ', $attributes);
			}
			if ( $key === '_sku' ) {
				return $value;
			}

			if ( 'product_image' === $key ) {
				$thumbnail_id = get_post_thumbnail_id( $row->ID );
				// Read the thumbnail attachment ID directly so we always return the full public URL
				if ( $thumbnail_id ) {
					$image_url = ssgsw_get_attachment_image_url( $thumbnail_id );
					if ( $image_url ) {
						$formula = ssgsw_format_sheet_image_formula( $image_url );
						return $formula;
					}
				}
				return '';
			}

			if ( 'product_image_alt' === $key ) {
				if ( isset( $row->product_image_alt ) ) {
					return $row->product_image_alt;
				}
				$thumbnail_id = get_post_thumbnail_id( $row->ID );
				if ( $thumbnail_id ) {
					return get_post_meta( $thumbnail_id, '_wp_attachment_image_alt', true );
				}
				return '';
			}

			if ( preg_match( '/^product_gallery_(\d+)$/', $key, $gallery_matches ) ) {
				$gallery_index = (int) $gallery_matches[1] - 1;
				$gallery_meta  = get_post_meta( $row->ID, '_product_image_gallery', true );
				if ( empty( $gallery_meta ) ) {
					return '';
				}
				$gallery_ids = array_values( array_filter( array_map( 'absint', explode( ',', $gallery_meta ) ) ) );
				if ( ! isset( $gallery_ids[ $gallery_index ] ) ) {
					return '';
				}
				$image_url = ssgsw_get_attachment_image_url( $gallery_ids[ $gallery_index ] );
				return $image_url ? ssgsw_format_sheet_image_formula( $image_url ) : '';
			}

			if ( 'Upsell_IDS' === $key ) {
				$ids = get_post_meta( $row->ID, '_upsell_ids', true );
				return is_array( $ids ) ? implode( ', ', $ids ) : '';
			}

			if ( 'Crosssell_IDS' === $key ) {
				$ids = get_post_meta( $row->ID, '_crosssell_ids', true );
				return is_array( $ids ) ? implode( ', ', $ids ) : '';
			}

			if ( 'CustomBadge' === $key ) {
				$badge_ids = get_post_meta( $row->ID, '_yith_wcbm_badge_ids', true );

				// Fetch the first ID from the array or the single ID
				$badge_id = is_array( $badge_ids ) ? reset( $badge_ids ) : $badge_ids;
				$badge_id = absint( $badge_id );

				if ( $badge_id > 0 ) {
					// Fetch the title of the badge directly from the database for performance
					global $wpdb;
					$badge_title = $wpdb->get_var( $wpdb->prepare( "SELECT post_title FROM {$wpdb->posts} WHERE ID = %d", $badge_id ) );
					return $badge_title ? $badge_title : '';
				}
				return '';
			}

			if ( strpos( $key, 'attribute_' ) === 0 ) {

				$values = get_post_meta( $row->ID, '_product_attributes', true );

				$taxonomy_key = str_replace( 'attribute_', '', $key );

				if ( is_array( $values ) && isset( $values[ $taxonomy_key ] ) ) {
					$attribute = $values[ $taxonomy_key ];

					if ( isset( $attribute['is_taxonomy'] ) && $attribute['is_taxonomy'] ) {
						// It's a taxonomy: Fetch terms
						$taxonomy_values = wp_get_post_terms( $row->ID, $attribute['name'], [ 'fields' => 'slugs' ] );

						if ( is_array( $taxonomy_values ) && ! empty( $taxonomy_values ) ) {
							$url = [];
							foreach ( $taxonomy_values as $t_val ) {
								$url[] = urldecode( $t_val );
							}

							return implode( ' | ', $url );
						} else {
							// Found in meta but no terms assigned: return empty
							return '';
						}
					} elseif ( ! empty( $attribute['value'] ) ) {
						// It's a local attribute: Return value directly
						return $attribute['value'];
					}
				}

				// Fallback: Return original value if key not found in meta
				return $value;
			}

			// Risk-free check: Only convert if key suggests it is a date AND value is in valid timestamp range (1990-2050)
			$key_lower = strtolower( $key );

			// Define default keywords that likely indicate a date field
			$date_keywords = [ 'date', 'time', '_at', 'start', 'end', 'dob', 'expiry', 'expires' ];

			// Allow expanding this list via filter for other custom fields
			$date_keywords = apply_filters( 'ssgsw_date_detection_keywords', $date_keywords );

			$is_date_field = false;
			foreach ( $date_keywords as $keyword ) {
				if ( strpos( $key_lower, $keyword ) !== false ) {
					$is_date_field = true;
					break;
				}
			}

			if ( $is_date_field && ! empty( $value ) && is_numeric( $value ) ) {
				if ( strval( $value ) !== strval( intval( $value ) ) ) {
					return $value;
				}

				$timestamp = intval( $value );
				// Range check: > 1990-01-01 and < 2050-01-01 (approx)
				if ( $timestamp > 631147200 && $timestamp < 2524608000 ) {
					$date = gmdate( 'Y-m-d', $timestamp );
					if ( $date && $date !== '1970-01-01' ) {
						return $date;
					}
				}
			}
			if ( is_scalar($value) && is_numeric($value) && $value > 0 ) {
				return "'" . $value;
			}
			return (string) $value;
		}


		/**
		 * Get total sales count for a product variation from order data.
		 *
		 * @param int $variation_id Variation ID.
		 * @return int
		 */
		public function get_variation_sales_count( $variation_id ) {
			global $wpdb;

			$variation_id = absint( $variation_id );

			if ( ! $variation_id ) {
				return 0;
			}

			$hpos_is_enabled = get_option( 'woocommerce_custom_orders_table_enabled' );
			$sales_count = 0;

			$order_statuses_to_count = apply_filters( 'woocommerce_variation_sales_count_order_statuses', array( 'completed', 'processing' ) );

			$placeholders = implode( ', ', array_fill( 0, count( $order_statuses_to_count ), '%s' ) );
			$statuses_for_query = array_map( function ( $status ) {
				return 'wc-' . $status;
			}, $order_statuses_to_count );
			// Dokan: a parent order and its sub-orders hold the same lines, count each sale once (empty string elsewhere).
			$skip_parents_hpos  = function_exists( 'ssgsw_marketplace_parent_orders_sql' ) ? ssgsw_marketplace_parent_orders_sql( 'wc_orders.id' ) : '';
			$skip_parents_posts = function_exists( 'ssgsw_marketplace_parent_orders_sql' ) ? ssgsw_marketplace_parent_orders_sql( 'posts.ID' ) : '';
			if ( 'yes' === $hpos_is_enabled ) {
				$sales_count = $wpdb->get_var($wpdb->prepare( "
					SELECT SUM(lookup.product_qty)
					FROM {$wpdb->prefix}wc_order_product_lookup AS lookup
					JOIN {$wpdb->prefix}wc_orders AS wc_orders ON lookup.order_id = wc_orders.id
					WHERE lookup.variation_id = %d
					AND wc_orders.status IN ({$placeholders}){$skip_parents_hpos}
				", array_merge( array( $variation_id ), $statuses_for_query ) ));
			} else {
				$sales_count = $wpdb->get_var($wpdb->prepare( "
					SELECT SUM(order_item_meta.meta_value)
					FROM {$wpdb->prefix}woocommerce_order_items AS order_items
					LEFT JOIN {$wpdb->prefix}woocommerce_order_itemmeta AS order_item_meta ON order_items.order_item_id = order_item_meta.order_item_id
					LEFT JOIN {$wpdb->posts} AS posts ON order_items.order_id = posts.ID
					WHERE posts.post_type = 'shop_order'
					AND posts.post_status IN ({$placeholders}){$skip_parents_posts}
					AND order_items.order_item_type = 'line_item'
					AND order_item_meta.meta_key = '_qty'
					AND order_items.order_item_id IN (
						SELECT order_item_id
						FROM {$wpdb->prefix}woocommerce_order_itemmeta
						WHERE meta_key = '_variation_id'
						AND meta_value = %d
					)
				", array_merge( $statuses_for_query, array( $variation_id ) ) ));
			}

			return absint( $sales_count );
		}


		/**
		 * Freeze sheet headers after option save if plugin is ready.
		 *
		 * @param mixed $value Option value.
		 */
		public function ssgsw_save_option_freeze_headers_callback( $value ) {
			if ( ! $this->app->is_plugin_ready_setup() ) {
				return __('Plugin is not ready to use.', 'stock-sync-with-google-sheet-for-woocommerce');
			}
			$sheet   = new Sheet();
			$updated = $sheet->freeze_headers( true === wp_validate_boolean( $value ) );
			$this->send_json($updated);
		}

		/**
		 * Trigger a full product sync to Google Sheet (runs once per request).
		 */
		public function ssgsw_sync_sheet_callback() {

			if ( isset( $GLOBALS['ssgs_sync_all_products'] ) && true === $GLOBALS['ssgs_sync_all_products'] ) {
				return;
			}
			$product = new Product();
			$product->sync_all();
		}

		/**
		 * Initialize Appsero analytics client and WPPOOL plugin campaign.
		 */
		public function init_appsero_client() {

			if ( ! class_exists( '\StockSyncWithGoogleSheetForWooCommerce\Appsero\Client' ) ) {
				require_once SSGSW_INCLUDES . '/appsero/src/Client.php';
			}

			$client = new \StockSyncWithGoogleSheetForWooCommerce\Appsero\Client( '2153b02c-08d6-45e0-8295-6afc39509fe5', 'FlexStock', SSGSW_FILE );
			// Active insights.
			$client->insights()->init();

			// Init WPPOOL Plugin.
			if ( function_exists( 'wppool_plugin_init' ) ) {
				$default_image = SSGSW_URL . '/includes/wppool/background-image.png';
				$ssgs_plugin   = wppool_plugin_init( 'stock_sync_with_google_sheet_for_woocommerce', $default_image );

				if ( $ssgs_plugin && is_object( $ssgs_plugin ) && method_exists( $ssgs_plugin, 'set_campaign' ) ) {

					/*
					* Special campaign, June to July 2026 (kept for reference, not active).
					*
					* $image             = SSGSW_URL . '/includes/wppool/special.png';
					* $to                = '2026-07-14 17:00:00';
					* $from              = '2026-06-24 17:00:00';
					* $cta_text          = esc_html__( 'Save Now💰', 'stock-sync-with-google-sheet-for-woocommerce' );
					* $black_friday_link = 'https://lnk.wppool.dev/BhW8hpO';
					* $ssgs_plugin->set_campaign( $image, $to, $from, $cta_text, $black_friday_link );
					*/

					// BFCM 2026: 9 Nov 5 PM to 5 Dec 5 PM, Bangladesh Standard Time (UTC+6).
					$campaign_image = SSGSW_URL . '/includes/wppool/FlexStock.jpg';
					$from           = '2026-11-09T17:00:00+06:00';
					$to             = '2026-12-05T17:00:00+06:00';
					$cta_text       = esc_html__( 'Claim The Deal →', 'stock-sync-with-google-sheet-for-woocommerce' );
					$button_link    = 'https://lnk.wppool.dev/7lF7BU5';
					$repeat         = 3 * DAY_IN_SECONDS; // Timer shows 3 days and restarts every 3 days until $to.

					$ssgs_plugin->set_campaign( $campaign_image, $to, $from, $cta_text, $button_link, $repeat );

					$now = time();

					if ( $now >= strtotime( $from ) && $now <= strtotime( $to ) ) {
						// CTA button background (#FFD23F). The SDK also uses this color for the close icon.
						add_filter(
							'wppool_plugins',
							function ( $plugins ) {
								if ( isset( $plugins['stock_sync_with_google_sheet_for_woocommerce'] ) ) {
									$plugins['stock_sync_with_google_sheet_for_woocommerce']['color'] = '#FFD23F';
								}
								return $plugins;
							},
							20
						);

						// CTA text color (#111111); the SDK hardcodes white.
						add_action(
							'admin_enqueue_scripts',
							function () {
								if ( ! wp_script_is( 'wppool-plugins', 'enqueued' ) ) {
									return;
								}

								$selector = '._wppool-popup[data-plugin="stock_sync_with_google_sheet_for_woocommerce"] ._wppool-popup-button';
								wp_add_inline_style( 'wppool-plugins', $selector . ', ' . $selector . ':hover { color: #111111; }' );
							},
							20
						);
					}
				}
			}
		}

		/**
		 * Sync product to sheet when WooCommerce updates its stock level.
		 *
		 * @param \WC_Product $product Product object.
		 */
		public function ssgs_woocommerce_product_set_stock( $product ) {
			if ( $this->is_importing_check() ) {
				if ( ! get_option( 'ssgsw_license_sync', false ) ) {
					update_option( 'ssgsw_license_sync', true );
				}
				if ( ! get_option( 'ssgsw_ultimate_license_active', false ) ) {
					update_option( 'ssgsw_ultimate_license_active', true );
				}
				return;
			}
			// Stock was changed by a Sheet -> WooCommerce chunk in this request: the chunk
			// writes the row back and notifies connected stores itself, so skip the
			// per-product echo (it re-read the whole sheet for every stock change).
			if ( function_exists( 'ssgsw_sheet_import_running' ) && ssgsw_sheet_import_running() ) {
				return;
			}
			$product_id = $product->get_id();
			$get_body = ssgsw_multistore_get_body_data();
			if ( isset($get_body->refarance_shop) && $get_body->refarance_shop ) {
				return false;
			}
			do_action('ssgsw_collection_of_update_ids', [ $product_id ], false, '');
			if ( ! $this->app->is_plugin_ready_setup() ) {
				return __('Plugin is not ready to use.', 'stock-sync-with-google-sheet-for-woocommerce');
			}
			$this->cron_event_set( $product_id, false);
		}

		/**
		 * Delete the sheet row when a product or variation is trashed.
		 *
		 * @param int $post_id Trashed post ID.
		 */
		public function trashed_post_callback( $post_id ) {
			if ( 'product' === get_post_type($post_id) || 'product_variation' === get_post_type($post_id) ) {
				if ( ! $this->app->is_plugin_ready_setup() ) {
					return __('Plugin is not ready to use.', 'stock-sync-with-google-sheet-for-woocommerce');
				}

				// Always delete the row from the LOCAL sheet, regardless of where trash originated.
				global $ssgsw_request_params;

				// Read all values we need from WP options (source site's own config).
				// Use get_option() directly to bypass ssgsw_get_body() contamination.
				$local_spreadsheet_id = get_option( SSGSW_PREFIX . 'spreadsheet_id', '' );
				$local_sheet_tab      = get_option( SSGSW_PREFIX . 'sheet_tab', 'Sheet1' );
				$local_sheet_id       = get_option( SSGSW_PREFIX . 'sheet_id', 0 );

				// Build a clean request params context so every Sheet method call below
				// reads from the correct source-site spreadsheet, not from the incoming body.
				$saved_request_params  = $ssgsw_request_params;
				$ssgsw_request_params  = [
					'spreadsheet_id' => $local_spreadsheet_id,
					'sheet_tab'      => $local_sheet_tab,
					'sheet_id'       => $local_sheet_id,
					// No access_token here — Sheet::get_token() will generate it from
					// the stored credentials, which is always correct for the local site.
				];

				$sheet  = new Sheet();

				// Also pass $local_sheet_tab explicitly as 3rd param so get_formula_value()
				// explicit-param priority (added in the child-duplicate fix) is also applied.
				$sheets = $sheet->get_formula_value( false, false, $local_sheet_tab );
				if ( ! empty( $sheets ) ) {
					$sheets_index = ssgsw_format_index_number( $sheets );
					$index_number = ssgsw_get_index_number_option( $post_id, $sheets_index );
					if ( $index_number ) {
						// Pass $local_sheet_id explicitly so the priority-1 branch in
						// delete_single_row() uses the correct GID.
						$sheet->delete_single_row( $index_number, $local_sheet_id );
					} else {
						// Index lookup missed — fall back to SKU scan on live sheet data.
						$sku = get_post_meta( $post_id, '_sku', true );
						if ( $sku ) {
							$index_number = ssgsw_get_index_number_by_sku( $sku, $sheets );
							if ( $index_number ) {
								$sheet->delete_single_row( $index_number, $local_sheet_id );
							}
						}
					}
				}

				// Restore the original request params so downstream hooks are unaffected.
				$ssgsw_request_params = $saved_request_params;

				// only notify connected sites when trash originated HERE
				$propagation_source = get_post_meta( $post_id, '_ssgsw_trash_propagation_source', true );
				if ( empty( $propagation_source ) ) {
					if ( function_exists( 'multissaf_notify_connected_sites_trash' ) ) {
						multissaf_notify_connected_sites_trash( $post_id );
					}
					// Only fire cross-site collection when WE initiated the trash.
					do_action( 'ssgsw_collection_of_update_ids', [ $post_id ], true, '' );
				}
			}
		}


		/**
		 * Re-append product to sheet when a trashed product is restored.
		 *
		 * @param int $post_id Restored post ID.
		 */
		public function untashed_post_callback( $post_id ) {
			if ( $this->is_importing_check() ) {
				if ( ! get_option( 'ssgsw_license_sync', false ) ) {
					update_option( 'ssgsw_license_sync', true );
				}
				if ( ! get_option( 'ssgsw_ultimate_license_active', false ) ) {
					update_option( 'ssgsw_ultimate_license_active', true );
				}
				return;
			}
			$get_body = ssgsw_multistore_get_body_data();
			if ( isset($get_body->refarance_shop) && $get_body->refarance_shop ) {
				return false;
			}
			// Do NOT call cron_event_set here — restore sets product to draft, not published.
			if ( 'product' === get_post_type($post_id) ) {
				if ( ! $this->app->is_plugin_ready_setup() ) {
					return __('Plugin is not ready to use.', 'stock-sync-with-google-sheet-for-woocommerce');
				}

				// Transient lock prevents double-append within the same
				$lock_key = 'ssgsw_untrash_lock_' . $post_id;
				if ( get_transient( $lock_key ) ) {
					return;
				}
				set_transient( $lock_key, true, 30 );

				// WordPress restores to the previous status stored in
				$previous_status = get_post_meta( $post_id, '_wp_trash_meta_status', true );
				if ( empty( $previous_status ) || 'draft' === $previous_status ) {
					$restore_as_publish = apply_filters( 'ssgsw_untrash_restore_to_publish', true, $post_id );
					if ( $restore_as_publish ) {
						// Temporarily remove our own hook to avoid recursion.
						remove_action( 'woocommerce_after_product_object_save', [ $this, 'after_save_product' ], 10 );
						wp_update_post( [
							'ID'          => $post_id,
							'post_status' => 'publish',
						] );
						add_action( 'woocommerce_after_product_object_save', [ $this, 'after_save_product' ], 10, 2 );
					}
				}

				do_action('ssgsw_collection_of_update_ids', [ $post_id ], true, '');
			}
		}

		/**
		 * Run a full product sync on first load after plugin activation.
		 */
		public function check_ssgsw_synced() {
			$ssgsw_synced = wp_validate_boolean( get_option('ssgsw_synced') );

			if ( $ssgsw_synced ) {
				return;
			}
			update_option('ssgsw_synced', true);
			$product = new Product();
			$product->sync_all();
		}

		/**
		 * Invalidate cached sheet data when a product is updated or stock changes.
		 *
		 * @param int|\WC_Product $product Product ID or object.
		 */
		public function invalidate_sheet_cache_on_product_update( $product ) {
			// Get product ID
			$product_id = is_numeric( $product ) ? $product : ( is_object( $product ) ? $product->get_id() : 0 );
			if ( ! $product_id ) {
				return;
			}

			// Invalidate main sheet cache
			$spreadsheet_id = ssgsw_get_option( 'spreadsheet_id' );
			$sheet_tab       = ssgsw_get_option( 'sheet_tab' );
			if ( $spreadsheet_id && $sheet_tab ) {
				$main_cache_key = 'ssgsw_sheets_info_' . md5( $spreadsheet_id . '_' . $sheet_tab );
				delete_transient( $main_cache_key );
			}

			// Invalidate child tab caches if multi-store is active
			$sites = get_option( 'ssgsw_multi_store_list', [] );
			if ( is_array( $sites ) ) {
				foreach ( $sites as $site ) {
					if ( isset( $site['spreadsheet_id'], $site['tab_name'] ) ) {
						$child_cache_key = 'multissaf_sheets_info_' . md5( $site['spreadsheet_id'] . '_' . $site['tab_name'] );
						delete_transient( $child_cache_key );
					}
				}
			}
		}
	}

	Hooks::init();
}
