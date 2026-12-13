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

if ( ! class_exists('\StockSyncWithGoogleSheetForWooCommerce\CRON') ) {

	class CRON extends Base {
		public static $instance = null;

		public static function init() {
			if ( ! self::$instance ) {
				self::$instance = new self();
			}
			self::$instance->add_actions();
		}

		public function add_actions() {
			add_filter( 'cron_schedules', [ $this, 'ssgsw_add_custom_cron_schedules' ] );
			add_action('ssgsw_schedule_mode', [ $this, 'set_cron' ]);
			add_action('ssgsw_schedule_sync_mode', [ $this, 'check_sync_directions' ]);
			add_action('ssgsw_process_data_chunk', [ $this, 'ssgsw_process_data_chunk' ], 10, 1);
			add_action('ssgsw_process_data_chunk_formula', [ $this, 'ssgsw_process_data_chunk' ], 10, 1);
			add_action('ssgsw_wc_to_sheet_sync_batch', [ $this, 'ssgsw_process_product_batch' ], 10, 1);
			add_action('ssgsw_schedule_sync_formula', [ $this, 'ssgsw_schedule_formula_sync' ], 10, 1);
		}

		public function ssgsw_schedule_formula_sync( $args ) {
			$is_vendor = isset($args['is_vendor']) ? $args['is_vendor'] : false;
			$token_id = isset($args['token_id']) ? $args['token_id'] : false;

			// An event scheduled while the option was on can outlive it (e.g. after a licence reset).
			if ( ! $is_vendor && ! wp_validate_boolean( get_option( SSGSW_PREFIX . 'formula_active', false ) ) ) {
				wp_clear_scheduled_hook( 'ssgsw_schedule_sync_formula', [ $args ] );
				return;
			}
			ssgsw_formula_sync_request( $token_id, $is_vendor);
		}

		public function ssgsw_execute_formula_mode( $is_vendor, $token_id ) {
			// Clears any previously scheduled cron events for this hook.
			$args = [
				'is_vendor' => $is_vendor,
				'token_id'  => $token_id,
			];
			wp_clear_scheduled_hook( 'ssgsw_schedule_sync_formula', [ $args ] );

			// Option-driven (react-conver.md §11 #17). The default must be false: ssgsw_get_option()
			// returns the default for a saved false, so a true default ran the cron with the option off.
			$enabled = wp_validate_boolean( ssgsw_get_option( 'formula_active', false ) );
			if ( ! $is_vendor ) {
				$sync_mode = ssgsw_get_option( 'selected_sync_mode', 'live-sync' );
				if ( $sync_mode === 'perodic-sync' ) {
					return;
				}
				if ( $sync_mode === 'live-sync' ) {
					$sync_direction = ssgsw_get_option('live_sync_direction', 'bidirectional');
					if ( $sync_direction === 'woocommerce-to-sheets' ) {
						return;
					}
				}
			}
			// If Live Sync is enabled, no periodic sync is needed, so we return.
			if ( ! $enabled ) {
				return;
			}

			// Get the chosen periodic sync recurrence from the options.
			$cron_sync_recurrence = ssgsw_get_option( 'cron_formula_perdic_sync', '10' );
			$perdic_sync_day = ssgsw_get_option( 'perdic_formula_sync_day', 'sunday' );

			// Maps the option value to the corresponding cron schedule name.
			switch ( $cron_sync_recurrence ) {
				case '10':
					$cron_schedule_name = 'every_10_minutes';
					break;
				case '30':
					$cron_schedule_name = 'every_30_minutes';
					break;
				case 'hourly':
					$cron_schedule_name = 'hourly';
					break;
				case 'daily':
					$cron_schedule_name = 'daily';
					break;
				case 'weekly':
					$cron_schedule_name = 'weekly';
					break;
				case 'monthly':
					$cron_schedule_name = 'monthly';
					break;
				default:
					// Fallback to daily if an invalid recurrence is found.
					$cron_schedule_name = 'daily';
					break;
			}

			// Determine the start timestamp for the event.
			if ( in_array( $cron_sync_recurrence, array( '10', '30', 'hourly' ) ) ) {
				$timestamp = time();
			} else {
				// For daily, weekly, or monthly, we use a specific time (e.g., 4 AM).
				$sync_time_hour = intval( ssgsw_get_option( 'perdic_formula_sync_time', 4 ) );

				$timestamp = $this->next_sync_timestamp( $sync_time_hour, 0, $cron_sync_recurrence, $perdic_sync_day );
			}

			$scheduling_args = [ $args ];

			// Check if the event is already scheduled using the hook name AND the exact arguments
			if ( ! wp_next_scheduled( 'ssgsw_schedule_sync_formula', $scheduling_args ) ) {
				wp_schedule_event( $timestamp, $cron_schedule_name, 'ssgsw_schedule_sync_formula', $scheduling_args );
			}
		}

		public function check_sync_directions() {
			$sync_directions = ssgsw_get_option( 'peroidic_sync_direction', 'woocommerce-to-sheets' );
			if ( 'woocommerce-to-sheets' === $sync_directions ) {
				$this->ssgsw_process_product_batch([]);
			} else {
				$this->sync_sheet_to_wordpress();

			}
		}

		public function ssgsw_process_product_batch( $offset_info = [] ) {
			$product = new Product();
			$totalItems = isset($offset_info['totalItems']) ? $offset_info['totalItems'] : ssgsw_count_all_product();
			$offset = isset($offset_info['offset']) ? $offset_info['offset'] : 0;
			$index_number = isset($offset_info['index_number']) ? $offset_info['index_number'] : 1;
			$batch_size = isset($offset_info['batch_size']) ? $offset_info['batch_size'] : 1000;
			$errorCount = isset($offset_info['errorCount']) ? $offset_info['errorCount'] : 0;
			$temp_offset = 0;
			while ( $offset < $totalItems ) {
				$update = $product->sync_batch_all($offset, $batch_size, $index_number);
				if ( is_array($update) && $update['success'] ) {
					$index_number += $update['count'];
					$offset += $batch_size;
					$temp_offset += $batch_size;
				} else {
					$errorCount++;
					if ( $errorCount > 3 ) {
						$offset += $batch_size;
						$temp_offset += $batch_size;
					}
				}

				if ( $offset < $totalItems && $temp_offset > 3999 ) {

					wp_schedule_single_event(time() + 5, 'ssgsw_wc_to_sheet_sync_batch', [
						[
							'totalItems' => $totalItems,
							'offset'     => $offset,
							'index_number' => $index_number,
							'batch_size'   => $batch_size,
							'errorCount'   => $errorCount,
						],
					] );
					return;
				}
			}
		}

		public function ssgsw_process_data_chunk( $args ) {
			if ( empty($args) ) {
				return;
			}

			$products = [];

			if ( isset($args['transient_key']) ) {
				$products = get_transient($args['transient_key']);
				// Delete transient if retrieval was successful to keep DB clean
				if ( $products !== false ) {
					delete_transient($args['transient_key']);
				}
			} elseif ( isset($args['products']) ) {
				$products = $args['products'];
			}

			if ( empty($products) ) {
				return;
			}
			// error_log(print_r($products, true));

			$product = new Product();

			// Suppress the per-product WooCommerce -> Sheet echo while this chunk is applied,
			// exactly as the REST chunk path does (see ssgsw_sheet_import_running()). Without
			// it every product saved here -- including by Ultimate's ssgsw_import_pro_fields
			// handler -- fired after_save_product, costing 2 full-sheet reads + 1 row write per
			// product. On the scheduled Sheets -> WooCommerce sync that burst runs straight into
			// Google's 60-reads-per-minute limit, and the reads it rate-limits are then skipped.
			ssgsw_sheet_import_running( true );
			try {
				$product->cron_product_update($products);
			} finally {
				ssgsw_sheet_import_running( false );
			}
		}

		public function sync_sheet_to_wordpress() {
			$new_sheet = new Sheet();
			$image_formulas = $new_sheet->get_formula_value();
			if ( empty($image_formulas) ) {
				$image_formulas = $new_sheet->get_formula_value();
			}

			$unformatted_values = $new_sheet->get_sheet_values();
			if ( empty($unformatted_values) ) {
				$unformatted_values = $new_sheet->get_sheet_values();
			}

			$image_names = ssgsw_get_image_formula_sheet_headers();
			$keys = [];
			if ( isset($image_formulas[0]) ) {
				$keys = array_shift($unformatted_values);
				$key2 = array_shift($image_formulas);
			}
			if ( empty($keys) ) {
				return false;
			}
			if ( is_array($unformatted_values) && empty($unformatted_values) ) {
				return false;
			}
			if ( is_array($image_formulas) && empty($image_formulas) ) {
				return false;
			}
			// Use array_map() to iterate over both arrays at the same time.
			$master_data = array_map(function ( $unformatted_row, $image_row ) use ( $keys, $image_names ) {
				// Loop through each image column index found.
				$formatted_row = [];
				foreach ( $keys as $new_key => $value ) {
					$key = ssgsw_format_sheet_key_function($value);
					if ( in_array($value, $image_names) ) {
						$formula_cell = isset($image_row[ $new_key ]) ? $image_row[ $new_key ] : '';
						$value_cell   = isset($unformatted_row[ $new_key ]) ? $unformatted_row[ $new_key ] : '';
						$formatted_row[ $key ] = ssgsw_parse_sheet_image_cell( $formula_cell, $value_cell );
					} else {
						$formatted_row[ $key ] = isset($unformatted_row[ $new_key ]) ? $unformatted_row[ $new_key ] : '';
					}
				}
				return $formatted_row;
			}, $unformatted_values, $image_formulas);
			if ( ! is_array($master_data) ) {
				return false;
			}
			if ( empty($master_data) ) {
				return false;
			}
			$chunk_size = 2500;
			$total_data_count = count($master_data);
			// print_r($total_data_count);
			$total_chunks = ceil($total_data_count / $chunk_size);
			$delay_time = 5;
			$base_time = time();
			for ( $i = 0; $i < $total_chunks; $i++ ) {
				 $chunk = array_slice($master_data, $i * $chunk_size, $chunk_size);

				 // Store chunk in transient to avoid hitting cron argument size limits
				 $transient_key = 'ssgsw_chunk_sync_' . $base_time . '_' . $i . '_' . uniqid();
				 set_transient($transient_key, $chunk, HOUR_IN_SECONDS);

				 wp_schedule_single_event(
					$base_time + $delay_time,
					'ssgsw_process_data_chunk',
					[
						[
							'transient_key' => $transient_key,
						],
					]
				);
				$delay_time += 15;
			}
		}

		public function ssgsw_add_custom_cron_schedules( $schedules ) {

			// Adds an 'every_10_minutes' schedule.
			$schedules['every_10_minutes'] = array(
				'interval' => 10 * MINUTE_IN_SECONDS,
				'display'  => __( 'Every 10 Minutes', 'stock-sync-with-google-sheet-for-woocommerce' ),
			);

			// Adds an 'every_30_minutes' schedule.
			$schedules['every_30_minutes'] = array(
				'interval' => 30 * MINUTE_IN_SECONDS,
				'display'  => __( 'Every 30 Minutes', 'stock-sync-with-google-sheet-for-woocommerce' ),
			);

			// Adds a 'monthly' schedule (if not already defined).
			$schedules['monthly'] = array(
				'interval' => MONTH_IN_SECONDS,
				'display'  => __( 'Once Monthly', 'stock-sync-with-google-sheet-for-woocommerce' ),
			);

			return $schedules;
		}

		public function set_cron() {
			// Clears any previously scheduled cron events for this hook.
			wp_clear_scheduled_hook( 'ssgsw_schedule_sync_mode' );

			// Get the selected sync mode from the options.
			$enabled = ssgsw_get_option( 'selected_sync_mode', 'live-sync' );
			$sync_directions = ssgsw_get_option( 'peroidic_sync_direction', 'woocommerce-to-sheets' );

			// If Live Sync is enabled, no periodic sync is needed, so we return.
			if ( 'live-sync' === $enabled ) {
				return;
			}
			// Get the chosen periodic sync recurrence from the options.
			$cron_sync_recurrence = ssgsw_get_option( 'cron_perdic_sync', '10' );
			$perdic_sync_day = ssgsw_get_option( 'perdic_sync_day', 'sunday' );

			// Maps the option value to the corresponding cron schedule name.
			switch ( $cron_sync_recurrence ) {
				case '10':
					$cron_schedule_name = 'every_10_minutes';
					break;
				case '30':
					$cron_schedule_name = 'every_30_minutes';
					break;
				case 'hourly':
					$cron_schedule_name = 'hourly';
					break;
				case 'daily':
					$cron_schedule_name = 'daily';
					break;
				case 'weekly':
					$cron_schedule_name = 'weekly';
					break;
				case 'monthly':
					$cron_schedule_name = 'monthly';
					break;
				default:
					// Fallback to daily if an invalid recurrence is found.
					$cron_schedule_name = 'daily';
					break;
			}

			// Determine the start timestamp for the event.
			if ( in_array( $cron_sync_recurrence, array( '10', '30', 'hourly' ) ) ) {
				$timestamp = time();
			} else {
				// For daily, weekly, or monthly, we use a specific time (e.g., 4 AM).
				$sync_time_hour = intval( ssgsw_get_option( 'perdic_sync_time', 4 ) );
				$timestamp = $this->next_sync_timestamp( $sync_time_hour, 0, $cron_sync_recurrence, $perdic_sync_day );
			}

			// Schedule the recurring event.
			if ( ! wp_next_scheduled( 'ssgsw_schedule_sync_mode' ) ) {
				wp_schedule_event( $timestamp, $cron_schedule_name, 'ssgsw_schedule_sync_mode' );
			}
		}

		public function next_sync_timestamp( $hour = 15, $minute = 0, $recurrence_type = 'daily', $sync_day = 'sunday' ) {
			$now_utc = time(); // Get current UTC timestamp.

			// If the recurrence is a numeric value, handle it separately.
			if ( is_numeric($recurrence_type) ) {
				return $now_utc;
			}

			// Base timestamp for today at the specified hour and minute (UTC).
			$target_today_timestamp = mktime(
				$hour,
				$minute,
				0,
				gmdate('n', $now_utc),
				gmdate('j', $now_utc),
				gmdate('Y', $now_utc)
			);

			$next_timestamp = $target_today_timestamp;

			switch ( $recurrence_type ) {
				case 'hourly':
					// If the target time for the current hour has passed, schedule for the next hour.
					if ( $next_timestamp <= $now_utc ) {
						$next_timestamp = strtotime('+1 hour', $target_today_timestamp);
					}
					break;
				case 'daily':
					// If the target time for today has passed, schedule for tomorrow.
					if ( $next_timestamp <= $now_utc ) {
						$next_timestamp = strtotime('+1 day', $target_today_timestamp);
					}
					break;
				case 'weekly':
					// If the target time for the current day of the week has passed, schedule for next week.
						$target_day_timestamp = strtotime("$sync_day $hour:$minute:00", $now_utc);
						// If the target time for the current week has already passed, schedule for next week.
					if ( $target_day_timestamp <= $now_utc ) {
						$next_timestamp = strtotime('+1 week', $target_day_timestamp);
					} else {
						$next_timestamp = $target_day_timestamp;
					}
					break;
				case 'monthly':
					// For monthly, we schedule for the 1st of the month at the specified time.
					$target_monthly_timestamp = mktime(
						$hour,
						$minute,
						0,
						gmdate('n', $now_utc), // Current month
						1, // Always the 1st of the month
						gmdate('Y', $now_utc)
					);

					if ( $target_monthly_timestamp <= $now_utc ) {
						$next_timestamp = strtotime('+1 month', $target_monthly_timestamp);
					} else {
						$next_timestamp = $target_monthly_timestamp;
					}
					break;
				default:
					// Fallback for any unknown recurrence type, effectively daily.
					if ( $next_timestamp <= $now_utc ) {
						$next_timestamp = strtotime('+1 day', $target_today_timestamp);
					}
					break;
			}
			return $next_timestamp;
		}
	}

	CRON::init();
}
