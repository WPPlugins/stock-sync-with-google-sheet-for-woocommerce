<?php
/**
 * Handles API requests for Stock Sync With Google Sheet For WooCommerce.
 *
 * @package StockSyncWithGoogleSheetForWooCommerce
 * @since 1.0.0
 */

// Namespace.
namespace StockSyncWithGoogleSheetForWooCommerce;

use Error;

// Exit if accessed directly.
defined('ABSPATH') || exit;

if ( ! class_exists('\StockSyncWithGoogleSheetForWooCommerce\API') ) {

	/**
	 * Handles API requests for Stock Sync With Google Sheet For WooCommerce.
	 *
	 * @package StockSyncWithGoogleSheetForWooCommerce
	 * @since 1.0.0
	 */
	class API extends Base {

		public static $instance = null;

		public static function init() {
			if ( ! self::$instance ) {
				self::$instance = new self();
			}

			self::$instance->register_routes();
		}


		public function register_routes() {
			add_action('rest_api_init', [ $this, 'add_api_routes' ]);
		}

		public function add_api_routes() {

			$routes = [
				'action' => [
					'methods'             => [ 'GET', 'POST', 'OPTIONS' ],
					'callback'            => [ $this, 'action_api_callback' ],
					'permission_callback' => [ $this, 'permission_callback' ],
				],

				'update' => [
					'methods'             => [ 'GET', 'POST', 'OPTIONS' ],
					'callback'            => [ $this, 'update_api_callback' ],
					'permission_callback' => [ $this, 'permission_callback' ],
				],
				'sale_update' => [
					'methods'             => [ 'GET', 'POST', 'OPTIONS' ],
					'callback'            => [ $this, 'sale_update_api_callback' ],
					'permission_callback' => [ $this, 'permission_callback' ],
				],
				'trash_product' => [
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => [ $this, 'trash_product_callback' ],
					'permission_callback' => [ $this, 'permission_callback' ],
				],
				'column_positions' => [
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => [ $this, 'update_column_positions_callback' ],
					'permission_callback' => [ $this, 'permission_callback' ],
				],
			];

			// Lets add-ons (Ultimate: Sales Analytics) register routes that share this token authentication.
				$routes = apply_filters( 'ssgsw_rest_routes', $routes, $this );

			foreach ( $routes as $route => $args ) {
				register_rest_route('ssgsw/v1', $route, $args);

			}
		}

		public function permission_callback( $request = null ) {
			// Always allow OPTIONS requests for CORS preflight
			if ( $request && $request->get_method() === 'OPTIONS' ) {
				return true;
			}

			$is_debug = defined('SSGSW_DEBUG') && SSGSW_DEBUG;

			// Check for debug mode and extract vendor directly from body if provided
			if ( $is_debug && $request && function_exists( 'ssgsw_set_authenticated_vendor_id' ) ) {
				$params       = $request->get_params();
				$req_vendor   = isset( $params['vendor_request'] ) ? $params['vendor_request'] : '';
				$req_token_id = isset( $params['token_id'] ) ? absint( $params['token_id'] ) : 0;
				if ( $req_vendor && $req_token_id ) {
					ssgsw_set_authenticated_vendor_id( $req_token_id );
				}
			}

			$bearer2 = isset($_SERVER['HTTP_AUTHORIZATION']) ? sanitize_text_field( wp_unslash($_SERVER['HTTP_AUTHORIZATION'] ) ) : '';
			$bearer3 = isset($_SERVER['HTTP_SSGSWKEY']) ? sanitize_text_field( wp_unslash($_SERVER['HTTP_SSGSWKEY'] ) ) : '';

			// Use whichever header is present — SSGSWKEY takes priority, fallback to Authorization
			$bearer = ! empty( $bearer3 ) ? $bearer3 : $bearer2;

			if ( empty($bearer) ) {
				return $is_debug;
			}

			$bearer      = str_replace('Bearer ', '', $bearer);
			$saved_token = get_option('ssgsw_token');

			if ( empty($saved_token) ) {
				return $is_debug;
			}

			// Per-vendor token auth (check before global token)
			if ( function_exists( 'ssgsw_get_user_id_by_vendor_token' ) ) {
				$vendor_user_id = ssgsw_get_user_id_by_vendor_token( $bearer );
				if ( $vendor_user_id ) {
					ssgsw_set_authenticated_vendor_id( $vendor_user_id );
					return true;
				}
			}

			// Fallback: bearer matches the token generated for the token_id in the body.
			if ( $request && function_exists( 'ssgsw_get_vendor_token' ) ) {
				$params       = $request->get_params();
				$req_vendor   = isset( $params['vendor_request'] ) ? $params['vendor_request'] : '';
				$req_token_id = isset( $params['token_id'] ) ? absint( $params['token_id'] ) : 0;
				if ( $req_vendor && $req_token_id ) {
					$expected_token = ssgsw_get_vendor_token( $req_token_id );
					if ( ! empty( $expected_token ) && $bearer === $expected_token ) {
						ssgsw_set_authenticated_vendor_id( $req_token_id );
						return true;
					}
				}
			}

			// Global site token path.
			if ( $bearer === $saved_token ) {
				// Transition / migration case: vendor whose AppsScript was set up before
				if ( $request && function_exists( 'ssgsw_get_vendor_token' ) ) {
					$params       = $request->get_params();
					$req_vendor   = isset( $params['vendor_request'] ) ? $params['vendor_request'] : '';
					$req_token_id = isset( $params['token_id'] ) ? absint( $params['token_id'] ) : 0;
					if ( $req_vendor && $req_token_id ) {
						$user = get_userdata( $req_token_id );
						if ( $user && $user->exists() ) {
							// Ensure they have a per-vendor token for next time.
							ssgsw_get_vendor_token( $req_token_id );
							ssgsw_set_authenticated_vendor_id( $req_token_id );
						}
					}
				}
				return true;
			}

			// Also accept any valid child token so that source (child) sites can call endpoints like trash_product on the destination
			$child_tokens = get_option( 'ssgsw_child_tokens', [] );
			if ( is_array( $child_tokens ) ) {
				foreach ( $child_tokens as $child ) {
					$token_value = isset( $child['token'] ) ? $child['token'] : '';
					if ( ! empty( $token_value ) && $bearer === $token_value ) {
						return true;
					}
				}
			}
			return $is_debug;
		}

		public function response( $success = true, $data = null, array $extra = [] ) {
			$response = array_merge( [
				'success' => $success,
			], $extra );

			if ( $data ) {
				if ( is_object($success) || is_array($success) ) {
					$response['data'] = $data;
				} else {
					$response['message'] = $data;
				}
			}

			$rest_response = new \WP_REST_Response($response);

			// CORS headers are present for multi-store requests.
			$origin = isset($_SERVER['HTTP_ORIGIN']) ? sanitize_text_field(wp_unslash($_SERVER['HTTP_ORIGIN'])) : '*';
			$rest_response->header('Access-Control-Allow-Origin', $origin);
			$rest_response->header('Access-Control-Allow-Methods', 'GET, POST, OPTIONS');
			$rest_response->header('Access-Control-Allow-Credentials', 'true');
			$rest_response->header('Access-Control-Allow-Headers', 'Content-Type, Authorization, SSGSWKEY, Origin');

			return $rest_response;
		}

		public function action_api_callback( $request ) {
			// Handle OPTIONS preflight requests for CORS
			if ( $request->get_method() === 'OPTIONS' ) {
				return $this->response(true, 'OK');
			}

			// Room above a low host default for large fetch batches, but bounded.
			if ( function_exists( 'set_time_limit' ) ) {
				@set_time_limit( 300 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			}

			$params = $request->get_params();
			$action = $params['action'] ?? null;

			if ( ! $action ) {
				return $this->response( false, __('No action specified', 'stock-sync-with-google-sheet-for-woocommerce') );
			}

			$action = strtolower($action);

			if ( ! method_exists($this, 'action_' . $action) ) {
				return $this->response(
					false,
					__('Action not found', 'stock-sync-with-google-sheet-for-woocommerce')
				);
			}

			try {
				return $this->{'action_' . $action}($request);
			} catch ( \Exception $e ) {
				return $this->response(false, $e->getMessage());
			}
		}

		public function action_sync( $request ) {
			ssgsw_start_sync();
			$params  = $request->get_params();

			// CLEAR ALL CACHES before Fetch from WooCommerce to ensure fresh data
			$this->clear_all_sync_caches( isset($params['sheet_name']) ? $params['sheet_name'] : '' );
			$message = $params['message'] ?? __('Products synced successfully', 'stock-sync-with-google-sheet-for-woocommerce');
			$ssgsw_items = isset( $params['ssgsw_items'] ) ? $params['ssgsw_items'] : false;
			$ssgsw_offset = isset( $params['ssgsw_offset'] ) ? $params['ssgsw_offset'] : 0;
			$ssgsw_batch_size = isset( $params['ssgsw_batch_size'] ) ? $params['ssgsw_batch_size'] : 0;
			$ssgsw_index = isset( $params['ssgsw_index'] ) ? $params['ssgsw_index'] : 1;
			$token_id = isset( $params['token_id'] ) ? $params['token_id'] : 0;
			$vendor_request = isset( $params['vendor_request'] ) ? $params['vendor_request'] : 0;
			$multi_store = isset( $params['multi_store'] ) ? $params['multi_store'] : false;

			// Resolve vendor identity from bearer token
			if ( function_exists( 'ssgsw_get_authenticated_vendor_id' ) ) {
				$authenticated_vendor_id = ssgsw_get_authenticated_vendor_id();
				if ( $authenticated_vendor_id ) {
					$token_id       = $authenticated_vendor_id;
					$vendor_request = 1;
				}
			}
			// Issue 1b guard: reject any request that claims to be a vendor call but was not authenticated
			if ( $vendor_request && ! $multi_store && ! ssgsw_get_authenticated_vendor_id() ) {
				ssgsw_end_sync();
				return $this->response(
					false,
					__( '🔒 Unauthorized: vendor requests must use a per-vendor token.', 'stock-sync-with-google-sheet-for-woocommerce' )
				);
			}

			$siteUrl = isset( $params['siteUrl'] ) ? $params['siteUrl'] : false;
			$siteToken = isset( $params['siteToken'] ) ? $params['siteToken'] : false;
			// Extract and store column positions if provided
			$column_positions = isset( $params['column_positions'] ) ? $params['column_positions'] : [];
			$sheet_name = isset( $params['sheet_name'] ) ? sanitize_text_field( $params['sheet_name'] ) : '';

			if ( ! empty( $column_positions ) && ! empty( $sheet_name ) ) {
				// Store column positions for this sync
				update_option( 'ssgsw_column_positions_' . $sheet_name, $column_positions );
				set_transient(
					'ssgsw_column_positions_' . md5( $sheet_name ),
					$column_positions,
					HOUR_IN_SECONDS
				);
			}

			try {
				if ( $multi_store ) {
					if ( $ssgsw_items ) {
						update_option('ssgsw_license_sync', false);
						$get_all_site = ssgsw_get_all_site_count_product($vendor_request);

						if ( $get_all_site ) {
							return $this->response( true, $get_all_site);
						} else {
							return $this->response(
								false,
								__('Something went wrong', 'stock-sync-with-google-sheet-for-woocommerce')
							);
						}
					} else {

						$product = new Product();
						$home_url = home_url();
						if ( $home_url === $siteUrl ) {
							$update = $product->sync_batch_all($ssgsw_offset, $ssgsw_batch_size, $ssgsw_index);
						} else {

							if ( function_exists('ssgsw_batch_api_request') ) {
								$sheets_info = ssgsw_get_sheet_data_from_transient();

								$columns = new Column();
								$columns_info = $columns->get_columns_no_edit_remove();
								$sheet_header = isset($sheets_info[0]) ? $sheets_info[0] : [];
								$key_with_headers = ssgsw_format_headers_with_sheet_header($sheet_header, $columns_info);
								$keys = isset($key_with_headers[0]) ? $key_with_headers[0] : [];

								$domain_url = apply_filters('ssgsw_domain_url', false);

								$get_batch = ssgsw_batch_api_request(
									$ssgsw_offset,
									$ssgsw_batch_size,
									$ssgsw_index,
									$siteUrl,
									$siteToken,
									$keys,
									$domain_url,
									[],
									$sheets_info
								);

								$update = $product->sync_batch_all_api($ssgsw_offset, $ssgsw_batch_size, $ssgsw_index, $get_batch);
							}
						}

						if ( is_array($update) && $update['success'] ) {
							ssgsw_end_sync();
							$vendor_product_sync = ssgsw_get_product_sync_user_id($token_id);
							if ( $vendor_product_sync && $vendor_request ) {
								ssgsw_update_product_sync_user_id();
							}

							// Run duplicate detection and cleanup after sync
							if ( ssgsw_is_feature_enabled( 'enable_duplicate_detection' ) ) {
								$sheet = new Sheet();
								$sheets_data = $sheet->get_formula_value();
								if ( ! empty( $sheets_data ) ) {
									$duplicates = ssgsw_detect_duplicates( $sheets_data, $column_positions );
									if ( ! empty( $duplicates ) ) {
										ssgsw_merge_duplicates( $sheet, $duplicates );
									}
								}
							}

							return $this->response(true, $update['count'] );
						} else {
							ssgsw_end_sync();
							return $this->response(false, __('Something went wrong', 'stock-sync-with-google-sheet-for-woocommerce'));
						}
					}
				}
				if ( isset($params['ssgsw_items']) ) {

					if ( $ssgsw_items ) {
						update_option('ssgsw_license_sync', false);

						$response = ssgsw_count_all_product();
						if ( function_exists('multissaf_get_filtered_count_by_request_token') ) {
							$filtered = multissaf_get_filtered_count_by_request_token();
							if ( $filtered !== false ) {
								$response = $filtered;
							}
						}

						if ( $response ) {
							ssgsw_end_sync();
							return $this->response(
								true,
								$response
							);
						} else {
							ssgsw_end_sync();
							return $this->response(
								false,
								__('Something went wrong', 'stock-sync-with-google-sheet-for-woocommerce')
							);
						}
					} else {
						$product = new Product();
						$home_url = home_url();
						$is_remote_child_fetch = $siteUrl && ( trailingslashit( $home_url ) !== trailingslashit( $siteUrl ) ) && $siteToken && function_exists('ssgsw_batch_api_request');
						if ( $is_remote_child_fetch ) {
							$sheets_info  = ssgsw_get_sheet_data_from_transient();
							$columns      = new Column();
							$columns_info = $columns->get_columns_no_edit_remove();
							$sheet_header = isset( $sheets_info[0] ) ? $sheets_info[0] : [];
							$key_with_headers = ssgsw_format_headers_with_sheet_header( $sheet_header, $columns_info );
							$keys         = isset( $key_with_headers[0] ) ? $key_with_headers[0] : [];
							$domain_url   = apply_filters( 'ssgsw_domain_url', false );
							$get_batch    = ssgsw_batch_api_request(
								$ssgsw_offset, $ssgsw_batch_size, $ssgsw_index,
								$siteUrl, $siteToken, $keys, $domain_url, [], $sheets_info
							);
							$update = $product->sync_batch_all_api( $ssgsw_offset, $ssgsw_batch_size, $ssgsw_index, $get_batch );
						} else {
							// Allow multistore addon to override with token-filtered batch data when this request arrives directly at the child site.
							$token_filtered_batch = apply_filters( 'ssgsw_multistore_token_filtered_batch', false, $ssgsw_offset, $ssgsw_batch_size, $ssgsw_index );
							if ( $token_filtered_batch !== false ) {
								$update = $product->sync_batch_all_api( $ssgsw_offset, $ssgsw_batch_size, $ssgsw_index, $token_filtered_batch );
							} else {
								$update = $product->sync_batch_all( $ssgsw_offset, $ssgsw_batch_size, $ssgsw_index );
							}
						}

						if ( is_array($update) && $update['success'] ) {
							ssgsw_end_sync();
							$vendor_product_sync = ssgsw_get_product_sync_user_id($token_id);
							if ( $vendor_product_sync && $vendor_request ) {
								ssgsw_update_product_sync_user_id();
							}

							// Run duplicate detection and cleanup after sync
							if ( ssgsw_is_feature_enabled( 'enable_duplicate_detection' ) ) {
								$sheet = new Sheet();
								$sheets_data = $sheet->get_formula_value();
								if ( ! empty( $sheets_data ) ) {
									$duplicates = ssgsw_detect_duplicates( $sheets_data, $column_positions );
									if ( ! empty( $duplicates ) ) {
										ssgsw_merge_duplicates( $sheet, $duplicates );
									}
								}
							}

							return $this->response(true, $update['count'] );
						} else {
							ssgsw_end_sync();
							return $this->response(false, __('Something went wrong', 'stock-sync-with-google-sheet-for-woocommerce'));
						}
					}
				} else {
					$product = new Product();
					$response = $product->sync_all();
					if ( $response ) {
						ssgsw_end_sync();
						return $this->response(
							true,
							$message
						);
					} else {
						ssgsw_end_sync();
						return $this->response(
							false,
							__('Something went wrong', 'stock-sync-with-google-sheet-for-woocommerce')
						);
					}
				}
			} catch ( \Exception $e ) {
				ssgsw_end_sync();
				return $this->response(false, $e->getMessage());
			}
		}

		public function sale_update_api_callback( $request ) {
			// Handle OPTIONS preflight requests for CORS
			if ( $request->get_method() === 'OPTIONS' ) {
				return $this->response(true, 'OK');
			}
			global $ssgsw_request_params;
			$body     = $request->get_params();
			$ssgsw_request_params = $body;
			$product = new Product();
			$product_id = $body['product_id'] ?? null;
			$function_id = $body['function_id'] ?? false;
			$sync_formula = $body['sync_formula'] ?? false;

			try {
				if ( $sync_formula ) {
					$this->formating_formula_event();
					return $this->response( true, 'update successfully!' );
				} else {
					if ( $product_id ) {
						if ( $function_id ) {
							$product->batch_update_delete_and_append2($product_id);
						} else {
							$product->batch_update_delete_and_append($product_id);
						}
						return $this->response( true, 'update successfully!' );
					}
				}

				return $this->response( false, 'update failed!' );

			} catch ( \Exception $e ) {
				return $this->response(false, $e->getMessage());
			}
		}

		public function formating_formula_event() {
			$new_sheet = new Sheet();
			$formulas = $new_sheet->get_formula_value();
			if ( empty($formulas) ) {
				$formulas = $new_sheet->get_formula_value();
			}

			$unformatted_values = $new_sheet->get_sheet_values();
			if ( empty($unformatted_values) ) {
				$unformatted_values = $new_sheet->get_sheet_values();
			}

			$image_names = ssgsw_get_image_formula_sheet_headers();
			$keys = [];
			if ( isset($formulas[0]) ) {
				$keys = array_shift($unformatted_values);
				$key2 = array_shift($formulas);
			}
			if ( empty($keys) ) {
				return false;
			}
			if ( is_array($unformatted_values) && empty($unformatted_values) ) {
				return false;
			}
			if ( is_array($formulas) && empty($formulas) ) {
				return false;
			}

			// Identify columns that contain at least one formula across the entire sheet.
			$formula_column_indices = [];
			if ( is_array($formulas) ) {
				foreach ( $formulas as $row ) {
					if ( is_array($row) ) {
						foreach ( $row as $index => $cell ) {
							if ( is_string($cell) && strpos($cell, '=') === 0 ) {
								$formula_column_indices[ $index ] = true;
							}
						}
					}
				}
			}

			// Use array_map() to iterate over both arrays at the same time.
			$master_data = array_map(function ( $unformatted_row, $formula_row ) use ( $keys, $image_names, $formula_column_indices ) {
				$formatted_row = [];
				foreach ( $keys as $new_key => $value ) {
					$key = ssgsw_format_sheet_key_function($value);

					if ( in_array($value, $image_names) ) {
						$formula_cell = isset($formula_row[ $new_key ]) ? $formula_row[ $new_key ] : '';
						$value_cell   = isset($unformatted_row[ $new_key ]) ? $unformatted_row[ $new_key ] : '';
						$formatted_row[ $key ] = ssgsw_parse_sheet_image_cell( $formula_cell, $value_cell );
					} else {
						// Include data if the column is 'ID' or if it contains a formula somewhere in the sheet.
						if ( $key === 'ID' || isset($formula_column_indices[ $new_key ]) ) {
							$formatted_row[ $key ] = isset($unformatted_row[ $new_key ]) ? $unformatted_row[ $new_key ] : '';
						}
					}
				}
				return $formatted_row;
			}, $unformatted_values, $formulas);

			if ( ! is_array($master_data) ) {
				return false;
			}
			if ( empty($master_data) ) {
				return false;
			}
			$chunk_size = 2500;
			// error_log(print_r($master_data, true));
			$total_data_count = count($master_data);
			// print_r($total_data_count);
			$total_chunks = ceil($total_data_count / $chunk_size);
			$delay_time = 5;
			$base_time = time();
			for ( $i = 0; $i < $total_chunks; $i++ ) {
				 $chunk = array_slice($master_data, $i * $chunk_size, $chunk_size);

				 // Store chunk in transient to avoid hitting cron argument size limits
				 $transient_key = 'ssgsw_chunk_' . $base_time . '_' . $i . '_' . uniqid();
				 set_transient($transient_key, $chunk, HOUR_IN_SECONDS);

				 wp_schedule_single_event(
					$base_time + $delay_time,
					'ssgsw_process_data_chunk_formula',
					[
						[
							'transient_key' => $transient_key,
						],
					]
				);
				$delay_time += 15;
			}
		}

		public function update_api_callback( $request ) {
			// Handle OPTIONS preflight requests for CORS
			if ( $request->get_method() === 'OPTIONS' ) {
				return $this->response(true, 'OK');
			}

			// Give a sheet->WooCommerce chunk room above a low host default, but keep it
			// bounded so a request can never run away. (The Apps Script sizes chunks to
			// take ~20s.)
			if ( function_exists( 'set_time_limit' ) ) {
				@set_time_limit( 300 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			}

			ssgsw_start_sync();

			$body     = $request->get_params();
			$products = $body['products'] ?? null;
			$message = $body['message'] ?? __('Product Create successfully', 'stock-sync-with-google-sheet-for-woocommerce');
			$sync_all_active = isset( $body['sync_all'] ) && 'sync_all' === $body['sync_all'] ? true : false;
			$product_length = isset( $body['arrayLength'] ) ? $body['arrayLength'] : 1;
			$formula = isset( $body['formula'] ) ? $body['formula'] : false;
			$first_index = isset( $body['firstIndex'] ) ? $body['firstIndex'] : 0;
			$last_index = isset( $body['lastIndex'] ) ? $body['lastIndex'] : 0;
			$token_id = isset( $body['token_id'] ) ? $body['token_id'] : 0;
			$vendor_request = isset( $body['vendor_request'] ) ? $body['vendor_request'] : 0;
			$user_token = get_user_by( 'id', $token_id );

			// resolve vendor identity from bearer token
			if ( function_exists( 'ssgsw_get_authenticated_vendor_id' ) ) {
				$authenticated_vendor_id = ssgsw_get_authenticated_vendor_id();
				if ( $authenticated_vendor_id ) {
					$token_id       = $authenticated_vendor_id;
					$vendor_request = 1;
					$user_token     = get_user_by( 'id', $token_id );
				}
			}

			// same multi_store exception as action_sync.
			if ( $vendor_request && ! ( isset( $body['multi_store'] ) && $body['multi_store'] ) && ! ssgsw_get_authenticated_vendor_id() ) {
				ssgsw_end_sync();
				return $this->response(
					false,
					__( '🔒 Unauthorized: vendor requests must use a per-vendor token.', 'stock-sync-with-google-sheet-for-woocommerce' )
				);
			}

			// Accept and store feature flags from connected sites
			if ( isset( $body['feature_flags'] ) && is_array( $body['feature_flags'] ) ) {
				$received_flags = $body['feature_flags'];
				$current_flags = ssgsw_get_feature_flags();

				// Merge received flags with current flags (received flags take precedence)
				$merged_flags = array_merge( $current_flags, $received_flags );
				update_option( 'ssgsw_feature_flags', $merged_flags );
			}

			// Accept and store column positions from connected sites
			if ( isset( $body['column_positions'] ) && isset( $body['sheet_name'] ) ) {
				$column_positions = $body['column_positions'];
				$sheet_name = sanitize_text_field( $body['sheet_name'] );

				if ( ! empty( $column_positions ) && ! empty( $sheet_name ) ) {
					// Store in options (permanent)
					update_option( 'ssgsw_column_positions_' . $sheet_name, $column_positions );

					// Store in transient for quick access (1 hour TTL)
					set_transient(
						'ssgsw_column_positions_' . md5( $sheet_name ),
						$column_positions,
						HOUR_IN_SECONDS
					);
				}
			}

			if ( $user_token ) {
				$vendor_product_sync = ssgsw_get_product_sync_user_id($token_id);
				if ( $vendor_product_sync && $vendor_request ) {
					return $this->response( false, "New Update: Product data needs refreshing. Use 'Sync on Google Sheet' in settings, or 'Fetch from WooCommerce' from your sheet menu." );
				}
			}

			if ( ! $vendor_request ) {
				$sync_mode = ssgsw_sync_validation_mode( 'sheets-to-woocommerce' );
				if ( ! $sync_mode ) {
					$current_mode = ssgsw_get_option( 'selected_sync_mode', 'live-sync' );
					if ( 'live-sync' === $current_mode ) {
						return $this->response(
							false,
							'Sync is set to Real-Time (WooCommerce → Sheets ). Change it anytime from Settings > Sync Settings'
						);
					} else {
						$sync_direction = ssgsw_get_option('peroidic_sync_direction', 'woocommerce-to-sheets');
						if ( 'woocommerce-to-sheets' === $sync_direction ) {
							return $this->response(
								false,
								'Sync is set to Scheduled (WooCommerce → Sheets ). Change it anytime from Settings > Sync Settings.',
							);
						} else {
							return $this->response(
								false,
								'Sync is set to Scheduled (Sheets → WooCommerce ). Change it anytime from Settings > Sync Settings.',
							);
						}
					}
				}
			}

			if ( $products && ( is_array($products) || is_object($products) ) && ! empty($products) ) {
				$request_started = microtime( true );
				ssgsw_sync_log( 'chunk_received', [
					'first' => $first_index,
					'last' => $last_index,
					'rows' => is_array( $products ) ? count( $products ) : 0,
				] );
				try {
					$product  = new Product();

					// Suppress the per-product WooCommerce -> Sheet echo while this chunk is
					// applied (see ssgsw_sheet_import_running()); always switched back off.
					ssgsw_sheet_import_running( true );
					try {
						if ( isset($body['newapp']) ) {
							$response = $product->chunk_product_update($products, $first_index, $last_index);
						} else {
							$response = $product->bulk_update($products, $sync_all_active, $product_length);
						}
					} finally {
						ssgsw_sheet_import_running( false );
					}
					ssgsw_end_sync();
					ssgsw_sync_log( 'chunk_ok', [
						'first' => $first_index,
						'last' => $last_index,
						'ms' => round( ( microtime( true ) - $request_started ) * 1000 ),
					] );
					if ( is_array($response) && ! empty($response) ) {
						$total_processed = count($products);
						$error_messages = [];
						$sale_error = isset($response['sale_error']) ? (int) $response['sale_error'] : 0;
						$status_error = isset($response['status_error']) ? (int) $response['status_error'] : 0;
						$attribute_error = isset($response['attribute_error']) ? (int) $response['attribute_error'] : 0;
						// vendor-fix -surface ownership rejections in response
						$ownership_error = isset($response['ownership_error']) ? (int) $response['ownership_error'] : 0;
						$total_errors = $sale_error + $status_error + $attribute_error;
						$successful_count = max(0, $total_processed - $total_errors);

						// Success Count
						if ( $successful_count > 0 ) {
							$error_messages[] = sprintf(
								/* translators: %s: number of products */
								__('✅ Updated: %s', 'stock-sync-with-google-sheet-for-woocommerce'),
								number_format_i18n($successful_count)
							);
						}

						// Sale Price Error Count (Updated to be more specific)
						if ( $sale_error > 0 ) {
							$error_messages[] = sprintf(
								/* translators: %s: number of products */
								__('🛑 Invalid Sale Price: %s', 'stock-sync-with-google-sheet-for-woocommerce'),
								number_format_i18n($sale_error)
							);
						}

						// Status Error Count (Updated to be more specific)
						if ( $status_error > 0 ) {
							$error_messages[] = sprintf(
								/* translators: %s: number of products */
								__('⚠️ Variation Status Locked: %s', 'stock-sync-with-google-sheet-for-woocommerce'),
								number_format_i18n($status_error)
							);
						}

						// Attribute Error Count
						if ( $attribute_error > 0 ) {
							$error_messages[] = sprintf(
								/* translators: %s: number of products */
								__('⚠️ Attribute Error: %s', 'stock-sync-with-google-sheet-for-woocommerce'),
								number_format_i18n($attribute_error)
							);
						}

						// vendor-fix - ownership denial message
						if ( $ownership_error > 0 ) {
							$error_messages[] = sprintf(
								/* translators: %s: number of products */
								__('🔒 Permission Denied: %s', 'stock-sync-with-google-sheet-for-woocommerce'),
								number_format_i18n($ownership_error)
							);
						}

						// Total Count
						$error_messages[] = sprintf(
							/* translators: %s: number of products */
							__('📊 Total: %s', 'stock-sync-with-google-sheet-for-woocommerce'),
							number_format_i18n($total_processed)
						);

						// Use pipe (' | ') to add all.
						$final_message = implode( ' | ', $error_messages );

						return $this->response( true, $final_message );
					} else {
						if ( $response ) {
							return $this->response( true, $message );
						} else {
							$new_message = __("You couldn't create a new product because the Add new products from Google Sheet feature is not enabled in your settings",'stock-sync-with-google-sheet-for-woocommerce');//phpcs:ignore
							return $this->response( true, $new_message );
						}
					}
				} catch ( \Throwable $e ) {
					ssgsw_end_sync();
					ssgsw_sync_log( 'chunk_error', [
						'first'   => $first_index,
						'last'    => $last_index,
						'message' => $e->getMessage(),
						'where'   => basename( $e->getFile() ) . ':' . $e->getLine(),
						'ms'      => round( ( microtime( true ) - $request_started ) * 1000 ),
					] );
					return $this->response( false, $e->getMessage(), [ 'retry' => true ] );
				}
			}
			ssgsw_end_sync();
			return $this->response( false, __('No products specified', 'stock-sync-with-google-sheet-for-woocommerce') );
		}

		public function trash_product_callback( $request ) {

			$params = $request->get_json_params();
			if ( empty( $params ) ) {
				$params = $request->get_body_params();
			}

			$sku        = isset( $params['sku'] ) ? sanitize_text_field( $params['sku'] ) : '';
			$source_url = isset( $params['source_url'] ) ? esc_url_raw( $params['source_url'] ) : '';

			if ( empty( $sku ) ) {
				return $this->response( false, 'SKU is required' );
			}

			$product_id = wc_get_product_id_by_sku( $sku );
			if ( ! $product_id ) {
				return $this->response( true, 'Product not found locally' );
			}

			// Security: a per-vendor token must only trash that vendor's OWN products.
			// ssgsw_get_authenticated_vendor_id() is set only for per-vendor tokens, so
			// the admin's global token and child-site tokens (used for multistore trash
			// propagation) are unaffected and keep working.
			if ( function_exists( 'ssgsw_get_authenticated_vendor_id' ) ) {
				$trash_vendor_id = ssgsw_get_authenticated_vendor_id();
				if ( $trash_vendor_id && function_exists( 'ssgsw_vendor_can_edit_product' )
					&& ! ssgsw_vendor_can_edit_product( $product_id, $trash_vendor_id ) ) {
					return $this->response( false, 'You do not have permission to trash this product.' );
				}
			}

			if ( 'trash' === get_post_status( $product_id ) ) {
				return $this->response( true, 'Already trashed' );
			}

			// Set propagation source so trashed_post_callback skips notifying back.
			update_post_meta( $product_id, '_ssgsw_trash_propagation_source', $source_url );
			wp_trash_post( $product_id );
			// Schedule meta cleanup instead of deleting immediately.
			delete_post_meta( $product_id, '_ssgsw_trash_propagation_source' );

			return $this->response( true, 'Product trashed successfully' );
		}

		public function update_column_positions_callback( $request ) {
			$params = $request->get_json_params();
			if ( empty( $params ) ) {
				$params = $request->get_body_params();
			}

			$column_positions = isset( $params['column_positions'] ) ? $params['column_positions'] : [];
			$sheet_name = isset( $params['sheet_name'] ) ? sanitize_text_field( $params['sheet_name'] ) : '';

			if ( empty( $column_positions ) || empty( $sheet_name ) ) {
				return $this->response( false, 'Missing column_positions or sheet_name' );
			}

			// Store options (permanent)
			update_option( 'ssgsw_column_positions_' . $sheet_name, $column_positions );

			// Store transient for quick access (1 hour TTL)
			set_transient(
				'ssgsw_column_positions_' . md5( $sheet_name ),
				$column_positions,
				HOUR_IN_SECONDS
			);

			// Clear related caches
			delete_transient( 'ssgsw_sheets_info_cache' );
			delete_transient( 'ssgsw_sheets_info_' . md5( $sheet_name ) );

			return $this->response( true, 'Column positions updated' );
		}

		/**
		 * Clear all sync-related caches to ensure fresh data on Fetch from WooCommerce.
		 * This prevents stale data issues where old stock values are returned instead of live data.
		 */
		private function clear_all_sync_caches( $sheet_name = '' ) {
			// Clear main sheet data cache
			delete_transient( 'ssgsw_sheets_info_cache' );
			if ( ! empty( $sheet_name ) ) {
				delete_transient( 'ssgsw_sheets_info_' . md5( $sheet_name ) );
			}

			// Clear child tab caches (multi-store)
			$sites = get_option( 'ssgsw_multi_store_list', [] );
			if ( is_array( $sites ) ) {
				foreach ( $sites as $site ) {
					if ( isset( $site['tab_name'] ) && ! empty( $site['tab_name'] ) ) {
						$child_cache_key = 'multissaf_sheets_info_' . md5( $site['tab_name'] );
						delete_transient( $child_cache_key );
					}
				}
			}

			// Clear row index caches
			if ( ! empty( $sheet_name ) ) {
				delete_transient( 'ssgsw_row_index_' . md5( $sheet_name ) );
				delete_transient( 'ssgsw_column_positions_' . md5( $sheet_name ) );
			}
		}
	}

	API::init();
}
