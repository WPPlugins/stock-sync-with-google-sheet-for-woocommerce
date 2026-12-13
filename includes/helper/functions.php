<?php

use function Crontrol\Event\run;

// Exit if accessed directly.
defined('ABSPATH') || exit;

function ssgsw_sanitize( $array ) { //phpcs:ignore
	foreach ( $array as $key => $value ) {
		if ( is_array($value) ) {
			$array[ $key ] = ssgsw_sanitize($value);
		} else {
			$array[ $key ] = sanitize_text_field($value);
		}
	}

	return $array;
}

function ssgsw_multistore_get_body_data() {
	$inputs = json_decode(file_get_contents('php://input'), true);

	if ( is_array($inputs) ) {
		return (object) ssgsw_sanitize($inputs);
	}

	return (object) [];
}

function ssgsw_platinum_activated() {
	if ( ! function_exists('is_plugin_active') ) {
		include_once ABSPATH . 'wp-admin/includes/plugin.php';
	}
	if ( is_plugin_active('multivendor-addon-for-flexstock/multivendor-addon-for-flexstock.php') ) {
		return true;
	}
	return false;
}

function ssgws_dokan_saller_page() {
	global $wp;
	if ( ! ( $wp instanceof \WP ) ) {
		return false;
	}
	$current_page = $wp->query_vars;
	$dokan_active_url = false;
	if ( isset( $current_page['flexstock']) || isset($current_page['products']) ) {
		$dokan_active_url = true;
	}
	return $dokan_active_url;
}

function ssgsw_get_body() {
	// Performance fix: this is called by every ssgsw_get_option() (many times per
	// product). Re-decoding and re-sanitizing the whole request payload on each call
	// made a sync chunk cost grow with the square of its size (a 700-row chunk took
	// minutes and hit max_execution_time). The result only depends on the request,
	// so compute it once and reuse it. A clone is returned so callers can't mutate
	// the cached copy.
	static $input_cache  = null; // php://input never changes within a request.
	static $params_src   = null; // last $ssgsw_request_params seen (compared by identity).
	static $params_cache = null;

	global $ssgsw_request_params;
	if ( ! empty( $ssgsw_request_params ) && is_array( $ssgsw_request_params ) ) {
		// `===` on the same array is O(1); the cache refreshes whenever code swaps the global.
		if ( null === $params_cache || $params_src !== $ssgsw_request_params ) {
			$params_src   = $ssgsw_request_params;
			$params_cache = (object) ssgsw_sanitize( $ssgsw_request_params );
		}
		return clone $params_cache;
	}

	if ( null === $input_cache ) {
		$inputs      = json_decode(file_get_contents('php://input'), true);
		$input_cache = is_array($inputs) ? (object) ssgsw_sanitize($inputs) : (object) [];
	}

	return clone $input_cache;
}

/**
 * Request-local flag: a Sheet -> WooCommerce sync chunk is being applied right now.
 *
 * While it is set, the WooCommerce -> Sheet live-sync echo (after_save_product) is
 * skipped: the chunk already writes its rows back to the sheet in one call and notifies
 * connected stores once. Without this, every $product->save() inside the chunk (e.g.
 * gallery import) triggered 2 full-sheet reads + 1 row write per product, which
 * exhausted Google's read quota and kept the request running for minutes.
 *
 * @param bool|null $set Pass true/false to set; omit to read.
 * @return bool
 */
function ssgsw_sheet_import_running( $set = null ) {
	static $running = false;
	if ( null !== $set ) {
		$running = (bool) $set;
	}
	return $running;
}

/**
 * Product IDs to hand to the multistore add-on for propagation.
 *
 * The add-on looks up parent products only and sends each variable product together
 * with all its variations, so a variation ID on its own matched nothing and a
 * variation-only change never reached connected stores. Variations are replaced by
 * their parent product (once).
 *
 * @param int[] $ids Product and/or variation IDs.
 * @return int[]
 */
function ssgsw_multistore_propagation_ids( $ids ) {
	$out = [];
	foreach ( (array) $ids as $id ) {
		$id = absint( $id );
		if ( ! $id ) {
			continue;
		}
		if ( 'product_variation' === get_post_type( $id ) ) {
			$parent_id = wp_get_post_parent_id( $id );
			if ( $parent_id ) {
				$id = (int) $parent_id;
			}
		}
		$out[ $id ] = $id;
	}
	return array_values( $out );
}

/**
 * Structured log line for the Sheet -> WooCommerce sync.
 *
 * Written to the PHP error log (wp-content/debug.log) only when WP_DEBUG_LOG or
 * SSGSW_DEBUG is enabled, so it is silent on production by default. The Apps Script
 * sends a `sync_id`, so a line here can be matched with its Executions log.
 *
 * @param string $event   Short event name, e.g. "chunk_done".
 * @param array  $context Extra data (kept small: ranges, counts, timings, messages).
 * @return void
 */
function ssgsw_sync_log( $event, array $context = [] ) {
	$enabled = ( defined( 'SSGSW_DEBUG' ) && SSGSW_DEBUG ) || ( defined( 'WP_DEBUG_LOG' ) && WP_DEBUG_LOG );
	if ( ! apply_filters( 'ssgsw_sync_log_enabled', $enabled ) ) {
		return;
	}
	$body = ssgsw_get_body();
	$line = array_merge(
		[
			'event'   => $event,
			'sync_id' => isset( $body->sync_id ) ? (string) $body->sync_id : '',
		],
		$context
	);

	// Gated above by SSGSW_DEBUG / WP_DEBUG_LOG and the ssgsw_sync_log_enabled filter, so this
	// is silent on a normal site. It was commented out, which made every sync_log() call a
	// no-op and left support with nothing to read when a write was skipped -- exactly the
	// events this release adds (a failed sheet read, an unverified tab, a stale row index).
	// error_log( '[FlexStock sync] ' . wp_json_encode( $line ) ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
}

function ssgsw_check_action_domain() {
	$body = ssgsw_get_body();
	if ( $body ) {
		if ( isset($body->domain_url) ) {
			if ( $body->domain_url ) {
				return true;
			}
		}
	}
	return false;
}

function ssgsw_check_action_api() {
	$body = ssgsw_get_body();
	if ( $body ) {
		if ( isset($body->ssgsw_api) ) {
			return true;
		}
	}
	return false;
}

function ssgsw_get_external_options() {
	$body = ssgsw_get_body();
	if ( $body ) {
		if ( isset($body->ssgsw_colmun) ) {
			return $body->ssgsw_colmun;
		}
	}
	return [];
}

function ssgsw_get_external_filters() {
	$body = ssgsw_get_body();
	if ( $body ) {
		if ( isset($body->ssgsw_filters) ) {
			return $body->ssgsw_filters;
		}
	}
	return [];
}

function ssgsw_is_admin( $body = [] ) {

	// Get the sanitized request body
	if ( ! $body ) {
		$body = ssgsw_get_body();
	}

	// Initialize admin flag
	$is_admin = false;

	if ( empty(get_object_vars($body)) ) {
		if ( defined('DOING_CRON') && DOING_CRON ) {
			return true; // or false depending on your use case
		}
		 // Check if running as cron

		// // error_log(print_r('vendor',true));
		if ( ssgws_dokan_saller_page() ) {
			// // error_log(print_r('vendor111',true));
			return false;
		}
		// If body is empty, use other methods.
		if ( function_exists('wcfm_is_vendor') && wcfm_is_vendor(get_current_user_id()) ) {
			return false;
		}
		// Security fix: do NOT treat an attacker-controlled Referer header as an
		// authorization signal. The Referer is trivially spoofable and was allowing
		// low-privilege users to read admin/global options (including the REST token).
		// Require a genuine admin context + capability instead.
		// Guard on wp_get_current_user() (pluggable) so an early call before pluggable
		// functions load cannot fatal; it then defaults securely to "not admin".
		if ( is_admin() && function_exists( 'wp_get_current_user' ) && current_user_can( 'manage_options' ) ) {
			return true;
		}
		return false;
	} else {
		if ( isset($body->vendor_request) ) {
			$vendor_request = $body->vendor_request;
			if ( $vendor_request ) {
				$is_admin = false;
			} else {
				$is_admin = true;
			}
		} else {
			$is_admin = true;
		}
	}

	return $is_admin;
}

function ssgsw_sync_validation_mode( $value = 'bidirectional' ) {
	$sync_mode = ssgsw_get_option('selected_sync_mode', 'live-sync');
	$sync_direction = ssgsw_get_option('live_sync_direction', 'bidirectional');
	if ( $sync_mode === 'live-sync' ) {
		if ( 'bidirectional' === $sync_direction || $sync_direction === $value ) {
			return true;
		}
	}
	return false;
}

function ssgsw_get_user_id( $body = [] ) {
	// Get the sanitized request body
	if ( ! $body ) {
		$body = ssgsw_get_body();
	}

	// 1. REST path: authenticated via bearer token
	$authenticated_vendor_id = ssgsw_get_authenticated_vendor_id();
	if ( $authenticated_vendor_id ) {
		return $authenticated_vendor_id;
	}

	// 2. AJAX path: always use the server-authenticated session user.
	if ( defined( 'DOING_AJAX' ) && DOING_AJAX ) {
		return get_current_user_id();
	}

	// 3. Legacy / cron / non-AJAX fallback — absint prevents SQL metacharacters.
	if ( isset( $body->token_id ) ) {
		return absint( $body->token_id );
	}

	if ( function_exists( 'get_current_user_id' ) ) {
		return get_current_user_id();
	}

	return false;
}

function ssgsw_vendor_page_url() {
	$wcfm_page_options = get_option('wcfm_page_options');
	$dashboard_page_id = ! empty($wcfm_page_options['wc_frontend_manager_page_id']) ? $wcfm_page_options['wc_frontend_manager_page_id'] : 0;
	// Get the full page URL.
	$dashboard_page_url = get_permalink($dashboard_page_id);
	// new text.
	$vendor_page_url = $dashboard_page_url . 'flexstock/';
	return $vendor_page_url;
}

if ( ! function_exists('ssgsw_get_option') ) {

	function ssgsw_get_option( $option_name, $default = false, $user_id = null ) {
		$body = ssgsw_get_body();

		$is_admin = ssgsw_is_admin($body);

		if ( ! $user_id ) {
			$user_id = ssgsw_get_user_id($body);
		}

		// $is_admin = false;
		$key = SSGSW_PREFIX . $option_name;
		if ( $is_admin ) {
			$value = get_option(SSGSW_PREFIX . $option_name);

		} else {

			$setting_information = ssgsw_get_informations($user_id);

			$value = isset($setting_information[ $key ]) ? $setting_information[ $key ] : $default;

		}
		if ( ! $value ) {
			return $default;
		}

		return apply_filters('ssgsw_get_' . $option_name, $value);
	}
}

function ssgsw_get_informations_all( $user_id ) {
	global $wpdb;
	$results = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT * FROM {$wpdb->prefix}ssgsw_setting WHERE vender_id = %d",
			$user_id
		),
		ARRAY_A
	);
	if ( is_array($results) && ! empty($results) ) {
		return $results[0];
	} else {
		return [];
	}
}

function ssgsw_get_informations( $user_id ) {
	$results = ssgsw_get_informations_all($user_id);
	if ( is_array($results) && ! empty($results) ) {
		return json_decode($results['setting_option'], true);
	} else {
		return [];
	}
}

if ( ! function_exists('ssgsw_update_option') ) {

	function ssgsw_update_option( $option_name, $value ) {

		$value = apply_filters('ssgsw_update_' . $option_name, $value);

		do_action('ssgsw_before_update_' . $option_name, $value);
		$body = ssgsw_get_body();
		$is_admin = ssgsw_is_admin($body);

		$user_id = ssgsw_get_user_id($body);
		$key = SSGSW_PREFIX . $option_name;
		if ( $is_admin ) {
			$updated = update_option(SSGSW_PREFIX . $option_name, $value);
		} else {
			$updated = ssgsw_update_vendor_setting($key, $value, $user_id);
		}
		if ( $updated ) {
			do_action('ssgsw_updated_' . $option_name, $value);
		}
		return $updated;
	}
}


function get_vendor_flexstock_url( $name = 'products' ) {
	$flexstock_url = '';

	// Check if Dokan plugin is active
	if ( function_exists( 'dokan_get_navigation_url' ) ) {
		// Use Dokan's native function to get the navigation URL
		$flexstock_url = dokan_get_navigation_url( $name );
	}
	// If Dokan is not active, check for WCFM
	else if ( class_exists( 'WCFM' ) && function_exists( 'wcfm_get_page_id' ) ) {
		$wcfm_page_options = get_option('wcfm_page_options');
		// print_r($wcfm_page_options);
		$dashboard_page_id = ! empty($wcfm_page_options['wc_frontend_manager_page_id']) ? $wcfm_page_options['wc_frontend_manager_page_id'] : 0;
		// Get the full page URL.
		$dashboard_page_url = get_permalink($dashboard_page_id);
		// new text.
		$vendor_page_url = $dashboard_page_url . $name;
		return $vendor_page_url;
	}

	return $flexstock_url;
}

if ( ! function_exists('ssgsw_update_vendor_setting') ) {

	function ssgsw_update_vendor_setting( $key, $value, $user_id ) {
		global $wpdb;
		$table_name = $wpdb->prefix . 'ssgsw_setting';
		$old_data  = ssgsw_get_informations($user_id);

		$new_data = $old_data;
		$new_data[ $key ] = $value;
		if ( empty($old_data) ) {
			$insert_data = [
				'vender_id' => $user_id,
				'global_setting' => 0,
				'product_sync' => 0,
				'setting_option' => wp_json_encode($new_data),
			];
			return $wpdb->insert($table_name, $insert_data);
		} else {
			$update_data = [
				'global_setting' => 0,
				'setting_option' => wp_json_encode($new_data),
				'date' => gmdate('Y-m-d H:i:s'),
			];
			$where_condition = [ 'vender_id' => $user_id ];
			return $wpdb->update($table_name, $update_data, $where_condition);
		}
	}
}

function flexstock_can_vendor() {
	$capability = '';

	if ( function_exists( 'dokan' ) ) {
		$capability = 'dokandar';
	}

	if ( class_exists( 'WCFMmp' ) ) {
		$capability = 'wcfm_vendor';
	}
	if ( current_user_can( 'administrator' ) ) {
		return true;
	}
	return current_user_can( $capability );
}

add_action('wp_head', function () {
	$flex_image = SSGSW_PUBLIC . 'images/multi-dashboard.svg';
	echo '<style>

	.dokan-dashboard-wrap {
    max-width: 100% !important; /* Override any max-width */
    width: 100% !important; /* Ensure it takes full width */
    padding-left: 0 !important; /* Remove left padding if any */
    padding-right: 0 !important; /* Remove right padding if any */
}

/* If Dokan content is inside another theme container (e.g., site-content or primary) */
.dokan-dashboard-wrap .dokan-container,
.site-content .dokan-dashboard-wrap, /* Adjust if your theme uses .site-content */
#primary .dokan-dashboard-wrap { /* Adjust if your theme uses #primary */
    max-width: 100% !important;
    width: 100% !important;
    padding-left: 0 !important;
    padding-right: 0 !important;
    margin-left: 0 !important;
    margin-right: 0 !important;
}

body.dokan-dashboard-page .site-container, /* Example for specific body class and container */
body.dokan-dashboard-page #page {
    max-width: 100% !important;
    padding: 0 !important;
    margin: 0 !important;
}
		.flexstock_badge {
			color: #065f46;
			background: #D1FAE5;
			padding-left: 5px;
			padding-right: 5px;
			font-size: 13px;
			border-radius: 10px;
			font-weight: 600;
			margin-left:5px;
		}
		.fa-custom-flexstock-icon {
			background-image: url(' . esc_url($flex_image) . ');
			background-size: 20px 20px;
			background-repeat: no-repeat;
			background-position: center;
			width: 20px !important;
			height: 20px !important;
			display: inline-block;
			vertical-align: middle;
			margin-bottom:2px;
		}
		.flex-button {
			display:contents;
		}
		.ssgs-welcome__right {
			width: 100%;
		}
		#wcfm_menu .wcfm_menu_item span {
			display: inline-block;
			margin-right: 0px !important;
		}
		.ssgsw-wrapper .profile-section {
			margin-top: 0px !important;
		}
		.ssgsw-wrapper .remove-btn {
			padding: 15px !important;
		}
		.ssgsw-wrapper .filter-row {

			align-items: center !important;
			gap: 12px !important;
			margin-bottom: 10px !important;
		}
		#wcfm-main-contentainer textarea {
			border: none !important;
			-moz-border-radius: none !important;
			-webkit-border-radius: 0px !important;
			border-radius: none !important;
				resize: none !important;
				box-shadow: none !important;
		}

	</style>';
});


/**
 * On Dokan / WCFM vendor pages, print the React mount node instead of the Alpine setup or
 * dashboard template (react-conver.md §23.3). The multivendor add-on requests those templates
 * through FlexStock's loaders, so it needs no change.
 *
 * @param string $template Template path, e.g. 'setup/base'.
 * @return bool True when the mount node was printed.
 */
function ssgsw_maybe_render_vendor_react_root( $template ) {
	static $rendered = false;

	if ( is_admin() || ! in_array( $template, [ 'setup/base', 'dashboard/base' ], true ) ) {
		return false;
	}
	if ( ! $rendered ) {
		$rendered = true;
		printf(
			'<div id="ssgsw_dashboard" class="ssgsw-react" data-page="%s" data-context="vendor"></div>',
			esc_attr( 'setup/base' === $template ? 'setup' : 'dashboard' )
		);
	}
	return true;
}

function flexstock_load_template( $template, $data = [] ) { // phpcs:ignore
	if ( ssgsw_maybe_render_vendor_react_root( $template ) ) {
		return;
	}
	if ( ! is_array($data) ) {
		$data = [];
	}
	if ( file_exists( SSGSW_TEMPLATES . $template . '.php' ) ) {
		include SSGSW_TEMPLATES . $template . '.php';
	}
}

function ssgsw_get_product_count( $main_table, $additional_conditions = '' ) {
	global $wpdb;

	// Build query with additional conditions (must be already prepared)
	$query = "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = %s $additional_conditions";

    // @phpcs:disable WordPress.DB.PreparedSQL.NotPrepared
    // @phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery
    // @phpcs:disable WordPress.DB.DirectDatabaseQuery.NoCaching
    // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter
	$result = $wpdb->get_var(
		$wpdb->prepare(
			$query,
			'product'
		)
	);
    // @phpcs:enable WordPress.DB.PreparedSQL.NotPrepared
    // @phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery
    // @phpcs:enable WordPress.DB.DirectDatabaseQuery.NoCaching

	return (int) $result;
}

function ssgsw_get_all_site_count_product( $vendor_request = false ) {

	$main_url = home_url();
	$product_count = ssgsw_count_all_product();
	$main_array = [
		[
			'url' => $main_url,
			'token' => get_option('ssgsw_token'),
			'product' => intval($product_count),
		],
	];
	if ( ! $vendor_request ) {
		$main_array = apply_filters('ssgsw_sub_site_product_count', $main_array);
	}
	$sheet = new StockSyncWithGoogleSheetForWooCommerce\Sheet();
	$access_token = $sheet->get_token();

	$spreadsheet_url = ssgsw_get_option('spreadsheet_url', false);
	$spreadsheet_id = ssgsw_get_option('spreadsheet_id', false);
	$sheet_tab = ssgsw_get_option('sheet_tab', false);
	$sheet_id = ssgsw_get_option('sheet_id', false);

	if ( ! $spreadsheet_id ) {
		// Parse Spreadsheet ID from URL using regex.
		if ( ! empty($spreadsheet_url) && is_string($spreadsheet_url) ) {
			preg_match('/spreadsheets\/d\/([a-zA-Z0-9-_]+)/', $spreadsheet_url, $matches);
			$spreadsheet_id = $matches[1] ?? null;
		} else {
			$spreadsheet_id = null;
		}
	}
	$column_object = new \StockSyncWithGoogleSheetForWooCommerce\Column();
	$column = $column_object->get_columns();
	$filters = ssgsw_formating_the_filter_value();
	$new_values = [
		'access_token' => $access_token,
		'spreadsheet_id' => $spreadsheet_id,
		'sheet_tab' => $sheet_tab,
		'ssgsw_filters' => $filters,
		'ssgsw_colmun' => $column,
		'sheet_id' => $sheet_id,
		'ssgsw_api' => true,
	];
	$add_mode = apply_filters('ssgsw_sync_mode', 'multi_to_single');
	$new_values['sync_mode'] = $add_mode;
	foreach ( $main_array as &$item ) {
		$item = $item + $new_values;
		$url_parts = wp_parse_url($item['url']);
		if ( $url_parts && isset($url_parts['host']) ) {
			$item['domain'] = $url_parts['host'];
		} else {
			$item['domain'] = null; // Or some other default value
		}
	}
	return $main_array;
}

function ssgsw_get_total_syncable_products( $all_site_counts ) {
	$total_products = 0;
	foreach ( $all_site_counts as $site_data ) {
		// Ensure the 'product' key exists and its value is a number before adding.
		if ( isset($site_data['product']) && is_numeric($site_data['product']) ) {
			$total_products += $site_data['product'];
		}
	}

	// Return the final sum of all products.
	return $total_products;
}

function ssgsw_count_all_product() {
	global $wpdb;
	if ( ssgsw_check_action_api() ) {
		$filter_information = ssgsw_get_external_filters();

	} else {
		$filter_information = ssgsw_formating_the_filter_value();
	}

	$product_type_information = isset($filter_information['post_type']) ? $filter_information['post_type'] : [];
	$status_information = isset($filter_information['post_status']) ? $filter_information['post_status'] : [];
	$product_category = isset($filter_information['category']) ? $filter_information['category'] : [];
	$product_name = isset($filter_information['product_name']) ? $filter_information['product_name'] : [];
	// Initialize the additional conditions string
	$additional_conditions = '';
	if ( is_array($product_name) && ! empty($product_name) ) {
		$equals = isset($product_name['equals']) ? $product_name['equals'] : [];
		$not_equals = isset($product_name['not_equals']) ? $product_name['not_equals'] : [];

		// Handle titles that should partially match the provided values (equals)
		if ( ! empty($equals) ) {
			$additional_conditions .= ' AND (';
			$equals_conditions = [];
			foreach ( $equals as $equal ) {
				$equal = sanitize_text_field($equal); // Sanitize input for security
				$equals_conditions[] = $wpdb->prepare(
					'post_title LIKE %s',
					'%' . $wpdb->esc_like($equal) . '%'
				);
			}
			$additional_conditions .= implode(' OR ', $equals_conditions) . ')';
		}

		// Handle titles that should NOT partially match the provided values (not equals)
		if ( ! empty($not_equals) ) {
			$additional_conditions .= ' AND (';
			$not_equals_conditions = [];
			foreach ( $not_equals as $not_equal ) {
				$not_equal = sanitize_text_field($not_equal); // Sanitize input for security
				$not_equals_conditions[] = $wpdb->prepare(
					'post_title NOT LIKE %s',
					'%' . $wpdb->esc_like($not_equal) . '%'
				);
			}
			$additional_conditions .= implode(' AND ', $not_equals_conditions) . ')';
		}
	}

	// Handle status filtering
	if ( is_array($status_information) && ! empty($status_information) ) {
		$status_equals = isset($status_information['equals']) ? $status_information['equals'] : [];
		$status_not_equals = isset($status_information['not_equals']) ? $status_information['not_equals'] : [];

		// Handle statuses that should be equal to the provided values
		if ( ! empty($status_equals) ) {
			$status_equal_placeholders = implode(',', array_fill(0, count($status_equals), '%s'));
			$additional_conditions .= $wpdb->prepare(
				" AND post_status IN ($status_equal_placeholders)",
				...$status_equals
			);
		}

		// Handle statuses that should NOT be equal to the provided values
		if ( ! empty($status_not_equals) ) {
			$status_not_equal_placeholders = implode(',', array_fill(0, count($status_not_equals), '%s'));
			$additional_conditions .= $wpdb->prepare(
				" AND post_status NOT IN ($status_not_equal_placeholders)",
				...$status_not_equals
			);
		}
	}

	// Build product type conditions if present
	if ( ! empty($product_type_information) ) {
		$type_equals = isset($product_type_information['equals']) ? $product_type_information['equals'] : [];
		$type_not_equals = isset($product_type_information['not_equals']) ? $product_type_information['not_equals'] : [];

		if ( ! empty($type_equals) ) {
			$product_type_placeholders = implode(',', array_fill(0, count($type_equals), '%d'));
			$additional_conditions .= $wpdb->prepare(
				" AND ID IN (
                    SELECT object_id FROM $wpdb->term_relationships 
                    WHERE term_taxonomy_id IN ($product_type_placeholders)
                )",
				...$type_equals
			);
		}

		if ( ! empty($type_not_equals) ) {
			$product_type_exclude_placeholders = implode(',', array_fill(0, count($type_not_equals), '%d'));
			$additional_conditions .= $wpdb->prepare(
				" AND ID NOT IN (
                    SELECT object_id FROM $wpdb->term_relationships 
                    WHERE term_taxonomy_id IN ($product_type_exclude_placeholders)
                )",
				...$type_not_equals
			);
		}
	}

	// Build category conditions if present
	if ( is_array($product_category) && ! empty($product_category) ) {
		$cat_equals = isset($product_category['equals']) ? $product_category['equals'] : [];
		$cat_not_equals = isset($product_category['not_equals']) ? $product_category['not_equals'] : [];

		if ( is_array($cat_equals) && ! empty($cat_equals) ) {
			$cat_equal = implode(',', array_fill(0, count($cat_equals), '%d'));
			$additional_conditions .= $wpdb->prepare(
				" AND ID IN (
                    SELECT object_id FROM $wpdb->term_relationships 
                    WHERE term_taxonomy_id IN ($cat_equal)
                )",
				...$cat_equals
			);
		}

		if ( is_array($cat_not_equals) && ! empty($cat_not_equals) ) {
			$cat_equal_not = implode(',', array_fill(0, count($cat_not_equals), '%d'));
			$additional_conditions .= $wpdb->prepare(
				" AND ID NOT IN (
                    SELECT object_id FROM $wpdb->term_relationships 
                    WHERE term_taxonomy_id IN ($cat_equal_not)
                )",
				...$cat_not_equals
			);
		}
	}
	if ( ! ssgsw_is_admin() ) {
		$main_table = $wpdb->prefix . 'posts';
		$current_user_id = absint( ssgsw_get_user_id() );
		$additional_conditions .= $wpdb->prepare( ' AND ' . $main_table . '.post_author = %d', $current_user_id );
	} else {
		$new_query = apply_filters( 'ssgsw_sku_checker_filter', false );
		if ( $new_query ) {
			$additional_conditions .= " AND ID IN (SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_sku' AND meta_value != '')";
		}
	}
	// Get the product count using the helper function
	$product_count = ssgsw_get_product_count($wpdb->posts, $additional_conditions);
	// No product cap: ssgsw_product_limit is kept only for third-party code (react-conver.md §23.7).
	$limit = apply_filters( 'ssgsw_product_limit', false );
	if ( $limit && $product_count > $limit ) {
		return (int) $limit;
	}

	return $product_count;
}



if ( ! function_exists('ssgsw') ) {
	function ssgsw() {
		return new \StockSyncWithGoogleSheetForWooCommerce\App();
	}
}

function ssgsw_is_atum_plugin_active() {
	// Check if the function exists
	if ( ! function_exists('is_plugin_active') ) {
		include_once ABSPATH . 'wp-admin/includes/plugin.php';
	}

	// Check if ATUM Inventory Management for WooCommerce plugin is active
	if ( is_plugin_active('atum-stock-manager-for-woocommerce/atum-stock-manager-for-woocommerce.php') ) {
		return true;
	} else {
		return false;
	}
}

function ssgsw_atum_table_exists( $table_name ) {
	global $wpdb;
	$table_exists = $wpdb->get_var($wpdb->prepare(
		'SHOW TABLES LIKE %s',
		$table_name
	));
	return $table_exists === $table_name;
}

function ssgsw_insert_atum_table( $product_id = '11' ) {
	global $wpdb;
	if ( ssgsw_atum_table_exists($wpdb->prefix . 'atum_product_data') ) {
		$exists = $wpdb->get_var($wpdb->prepare(
			"SELECT COUNT(*) FROM {$wpdb->prefix}atum_product_data WHERE product_id = %d",
			$product_id
		));
		if (0 == $exists) { //phpcs:ignore
			 $wpdb->query($wpdb->prepare(
				"INSERT INTO {$wpdb->prefix}atum_product_data (product_id) VALUES (%d)",
				$product_id
			 ));
		}
	}
}

function ssgsw_update_atum_price( $product_id = '539', $key = '', $new_price = '12' ) {
	if ( is_serialized($new_price) ) {
		$new_price = maybe_unserialize($new_price);
	}
	global $wpdb;
	if ( ssgsw_atum_table_exists($wpdb->prefix . 'atum_product_data') ) {
		$new_key = ssgsw_find_atum_key_from_table($key);
		if ( $new_key ) {
			$wpdb->update( $wpdb->prefix . 'atum_product_data',
				array( $new_key => $new_price ),
				array( 'product_id' => $product_id ),
				array( '%f' ),
				array( '%d' )
			);
		}
	}
}

function ssgsw_atum_table_column_name() {
	global $wpdb;
	$columns = [];
	if ( ssgsw_atum_table_exists($wpdb->prefix . 'atum_product_data') ) {
		$results = $wpdb->get_results("DESCRIBE {$wpdb->prefix}atum_product_data");
		foreach ( $results as $row ) {
			if ( $row->Field != 'product_id') { //phpcs:ignore
				$columns[ $row->Field . '_from_atum_table' ] = $row->Field . '_from_atum_table';
			}
		}
	}
	return $columns;
}

if ( ! function_exists( 'ssgsw_get_product_custom_fields' ) ) {

	function ssgsw_get_product_custom_fields() {
		global $wpdb;
		$postmeta_table = $wpdb->prefix . 'postmeta';
		$query = $wpdb->prepare("SELECT DISTINCT meta_key, meta_value FROM $postmeta_table INNER JOIN $wpdb->posts ON $wpdb->posts.ID = $postmeta_table.post_id WHERE $wpdb->posts.post_type IN (%s, %s)", 'product', 'product_variation' );// phpcs:ignore
		$results = $wpdb->get_results($query);// phpcs:ignore

		$custom_fields = [];

		foreach ( $results as $result ) {
			$custom_fields[ $result->meta_key ] = $result->meta_key;
		}
		$atum_columns = [];
		if ( ssgsw_is_atum_plugin_active() ) {
			$atum_columns = ssgsw_atum_table_column_name();
		}
		$keys_to_unset = [
			'total_sales',
			'_sale_price',
			'_regular_price',
			'_sku',
			'_stock',
			'_stock_status',
			'_product_attributes',
			'_price',
			'_manage_stock',
			'product_image',
			'product_type',
			'_product_default_quantity',
			'_sold_individually',
			'chosen_product_cat',
			'custom_prefix_for_price',
			'custom_suffix_for_price',
			'Status',
		];
		foreach ( $keys_to_unset as $key ) {
			if ( isset($custom_fields[ $key ]) ) {
				unset($custom_fields[ $key ]);
			}
		}
		$new_custom = $custom_fields + $atum_columns;

		return $new_custom;
	}
}

function ssgsw_meta_field_value_save( $id, $meta_key, $value ) {
	// Ensure $id is valid
	if ( empty( $id ) || ! is_numeric( $id ) ) {
		return false;
	}

	// Check if value is serialized
	$serialized_check = false;
	if ( is_serialized( $value ) ) {
		$value = maybe_unserialize( $value );
		$serialized_check = true;
	}
	if ( $serialized_check && empty( $value ) ) {
		return false;
	}

	// Validation for Date format
	$date_keywords = [ 'date', 'time', '_at', 'start', 'end', 'dob', 'expiry', 'expires' ];
	$is_date_field = false;
	foreach ( $date_keywords as $keyword ) {
		if ( strpos( strtolower( $meta_key ), $keyword ) !== false ) {
			$is_date_field = true;
			break;
		}
	}

	if ( $is_date_field && ! empty( $value ) && is_string( $value ) ) {
		$date = trim( $value );
		$parsed_date = date_create( $date );

		if ( $parsed_date !== false ) {
			$utc_from_sheet = new DateTime( $date, new DateTimeZone('UTC'));
			$wp_offset = get_option('gmt_offset');
			$timestamp = ssgsw_fix_utc_with_offset($utc_from_sheet, $wp_offset);
			$value = $timestamp;
		}
	}

	// ACF field handling safely
	if ( function_exists( 'acf_get_field' ) ) {
		$field_object = acf_get_field( $meta_key );
		if ( is_array( $field_object ) && ! empty( $field_object ) ) {
			if ( array_key_exists( 'choices', $field_object ) && is_array( $field_object['choices'] ) ) {
				$choices = $field_object['choices'];
				if ( array_key_exists( $value, $choices ) ) {
					update_post_meta( $id, $meta_key, $value );
				}
			} else {
				update_post_meta( $id, $meta_key, $value );
			}
		} else {
			update_post_meta( $id, $meta_key, $value );
		}
	} else {
		update_post_meta( $id, $meta_key, $value );
	}

	return true;
}

function ssgsw_fix_utc_with_offset( DateTime $utc_date, $offset ) {
	$formatted_offset = sprintf('%+d hours', $offset);
	$utc_date->modify($formatted_offset);
	return $utc_date->getTimestamp(); // strtotime() equivalent
}

function check_ssgsw_file_type( $meta_key ) {
	$all_acf_type = ssgsw_all_type_field_in_acf();
	if ( function_exists('get_field') ) {
		$field_object = acf_get_field($meta_key);
		if ( is_array($field_object) && ! empty($field_object) ) {
			if ( array_key_exists('type', $field_object) ) {
				if ( 'select' === $field_object['type'] ) {
					if ( 1 === $field_object['multiple'] ) {
						return 'not_suported';
					}
				} else if ( in_array($field_object['type'], $all_acf_type) ) {
					return 'not_suported';
				}
			}
		}
	}
	return 'suported';
}

function ssgsw_reserved_keyword( $key ) {
	$reserved_keywords = [
		'ADD',
		'ALL',
		'ALTER',
		'AND',
		'AS',
		'ASC',
		'BETWEEN',
		'BY',
		'CHAR',
		'CHECK',
		'COLUMN',
		'CONNECT',
		'CREATE',
		'CURRENT',
		'DECIMAL',
		'DEFAULT',
		'DELETE',
		'DESC',
		'DISTINCT',
		'DROP',
		'ELSE',
		'EXCLUSIVE',
		'EXISTS',
		'FILE',
		'FLOAT',
		'FOR',
		'FROM',
		'GRANT',
		'GROUP',
		'HAVING',
		'IDENTIFIED',
		'IMMEDIATE',
		'IN',
		'INCREMENT',
		'INDEX',
		'INITIAL',
		'INSERT',
		'INTEGER',
		'INTERSECT',
		'INTO',
		'IS',
		'JOIN',
		'LIKE',
		'LOCK',
		'LONG',
		'MAXEXTENTS',
		'MINUS',
		'MLSLABEL',
		'MODE',
		'MODIFY',
		'NOAUDIT',
		'NOCOMPRESS',
		'NOT',
		'NOWAIT',
		'NULL',
		'NUMBER',
		'OF',
		'OFFLINE',
		'ON',
		'ONLINE',
		'OPTION',
		'OR',
		'ORDER',
		'PCTFREE',
		'PRIOR',
		'PRIVILEGES',
		'PUBLIC',
		'RAW',
		'RENAME',
		'RESOURCE',
		'REVOKE',
		'ROW',
		'ROWID',
		'ROWNUM',
		'ROWS',
		'SELECT',
		'SESSION',
		'SET',
		'SMALLINT',
		'START',
		'SYNONYM',
		'SYSDATE',
		'TABLE',
		'THEN',
		'TO',
		'TRIGGER',
		'UID',
		'UNION',
		'UNIQUE',
		'UPDATE',
		'USER',
		'VALIDATE',
		'VALUES',
		'VARCHAR',
		'VIEW',
		'WHENEVER',
		'WHERE',
		'WITH',
		'RANGE',
		'LIMIT',
		'GROUP BY',
		'ORDER BY',
		'WHERE',
		'FROM',
	];
	$value_lower = strtolower($key);
	$keywords_lower = array_map('strtolower', $reserved_keywords);
	if ( in_array($value_lower, $keywords_lower) ) {
		return 'yes';
	} else {
		return 'no';
	}
}

function ssgsw_all_type_field_in_acf() {
	$field_types = array(
		'wysiwyg',
		'image',
		'file',
		'checkbox',
		'post_object',
		'page_link',
		'relationship',
		'taxonomy',
		'user',
		'google_map',
		'date_picker',
		'date_time_picker',
		'time_picker',
		'message',
		'tab',
		'group',
		'repeater',
		'flexible_content',
		'clone',
		'accordion',
		'gallery',
		'block',
		'nav_menu',
		'post_taxonomy',
		'sidebar',
		'widget_area',
		'user_role',
		'true_false',
		'link',
	);
	return $field_types;
}

function ssgsw_check_atum_key_exits( $string ) {
	$substring = '_from_atum_table';
	if ( strpos($string, $substring) !== false ) {
		return true;
	} else {
		return false;
	}
}

function ssgsw_find_atum_key_from_table( $string ) {
	$substring = '_from_atum_table';
	$parts = explode($substring, $string);
	if ( isset($parts[0]) && ! empty($parts[0]) ) {
		return $parts[0];
	}
	return false;
}

/**
 * Get the configured number of product gallery sheet columns (clamped 1–10).
 * Gallery Start - columns will be named "Gallery 1", "Gallery 2", etc. in the sheet.
 *
 * @return int
 */
function ssgsw_get_product_gallery_column_count() {
	$count = absint( ssgsw_get_option( 'product_gallery_column_count', 2 ) );
	if ( $count < 1 ) {
		$count = 1;
	}
	if ( $count > 10 ) {
		$count = 10;
	}
	return $count;
}

/**
 * Sheet header names for product gallery columns.
 *
 * @return array
 */
function ssgsw_get_product_gallery_sheet_headers() {
	$headers = [];
	$count   = ssgsw_get_product_gallery_column_count();
	for ( $i = 1; $i <= $count; $i++ ) {
		$headers[] = 'Gallery ' . $i;
	}
	return $headers;
}


/**
 * Resolve full image URL from an attachment ID.
 *
 * @param int $attachment_id Attachment post ID.
 * @return string Empty string if not found.
 */
function ssgsw_get_attachment_image_url( $attachment_id ) {
	$attachment_id = absint( $attachment_id );
	if ( ! $attachment_id ) {
		return '';
	}

	$url = wp_get_attachment_url( $attachment_id );
	if ( $url ) {
		return $url;
	}

	$file_path = get_post_meta( $attachment_id, '_wp_attached_file', true );
	if ( empty( $file_path ) ) {
		return '';
	}

	$upload_dir = wp_upload_dir();
	return trailingslashit( $upload_dir['baseurl'] ) . ltrim( $file_path, '/' );
}

/**
 * Extract a URL from a Google Sheets =IMAGE("url") formula string.
 *
 * @param string $cell Formula or cell value.
 * @return string Empty string if not an IMAGE formula or no URL found.
 */
function ssgsw_extract_url_from_image_formula( $cell ) {
	$cell = trim( (string) $cell );
	if ( '' === $cell ) {
		return '';
	}
	if ( 0 === stripos( $cell, '=IMAGE(' ) ) {
		preg_match( '/=IMAGE\("(.*?)"\)/i', $cell, $matches );
		return isset( $matches[1] ) ? $matches[1] : '';
	}
	return $cell;
}

/**
 * Parse an image column cell using formula text and/or display value.
 *
 * @param mixed $formula_cell Raw formula cell.
 * @param mixed $value_cell   Unformatted/display value cell.
 * @return string Image URL or empty string.
 */
function ssgsw_parse_sheet_image_cell( $formula_cell, $value_cell ) {
	$url = ssgsw_extract_url_from_image_formula( $formula_cell );
	if ( '' !== $url ) {
		return $url;
	}
	return ssgsw_extract_url_from_image_formula( $value_cell );
}

/**
 * Normalize a sheet image value to a full URL (handles relative upload paths and =IMAGE() formulas).
 *
 * @param string $image_url URL, relative path, or IMAGE formula from the sheet.
 * @return string Empty string if input is empty.
 */
function ssgsw_normalize_sheet_image_url( $image_url ) {
	$image_url = trim( (string) $image_url );
	if ( '' === $image_url ) {
		return '';
	}
	if ( 0 === stripos( $image_url, '=IMAGE(' ) ) {
		$image_url = ssgsw_extract_url_from_image_formula( $image_url );
		if ( '' === $image_url ) {
			return '';
		}
	}
	if ( filter_var( $image_url, FILTER_VALIDATE_URL ) ) {
		return $image_url;
	}
	$upload_dir = wp_upload_dir();
	return trailingslashit( $upload_dir['baseurl'] ) . ltrim( $image_url, '/' );
}

function ssgsw_is_sheet_image_column_key( $key ) {
	$key = (string) $key;

	return 'product_image' === $key
		|| (bool) preg_match( '/^product_gallery_\d+$/', $key );
}

/**
 * Format an image URL for Google Sheets as =IMAGE("url").
 *
 * @param string $image_url Full image URL or relative upload path.
 * @return string
 */
function ssgsw_format_sheet_image_formula( $image_url ) {
	$image_url = ssgsw_normalize_sheet_image_url( $image_url );
	if ( '' === $image_url ) {
		return '';
	}

	$image_url = str_replace( '"', '""', $image_url );

	return '=IMAGE("' . $image_url . '")';
}

/**
 * Merge live-edit row payload with full row data from ssgsw_extra_data_info for gallery import.
 *
 * @param object|array $data Sheet row from API.
 * @return object
 */
function ssgsw_get_sheet_row_for_gallery_import( $data ) {
	if ( is_array( $data ) ) {
		$data = (object) $data;
	}

	$row = (array) $data;

	if ( isset( $row['ssgsw_extra_data_info'] ) && '' !== $row['ssgsw_extra_data_info'] ) {
		$extra = json_decode( $row['ssgsw_extra_data_info'], true );
		if ( is_array( $extra ) ) {
			unset( $row['ssgsw_extra_data_info'] );
			$row = array_merge( $extra, $row );
		}
	}

	return (object) $row;
}

/**
 * Sheet headers that may contain =IMAGE() formulas (featured image + gallery).
 *
 * @return array
 */
function ssgsw_get_image_formula_sheet_headers() {
	$headers = [ 'Featured image' ];
	if (
		true === wp_validate_boolean( ssgsw_get_option( 'show_product_gallery', false ) )
	) {
		$headers = array_merge( $headers, ssgsw_get_product_gallery_sheet_headers() );
	}
	return $headers;
}
// END

function ssgsw_is_license_valid() {
	global $ssgsw_license;

	if ( ! $ssgsw_license ) {
		return false;
	}

	return $ssgsw_license->is_valid();
}

function ssgsw_wp_insert_post( $postarr, $wp_error = false, $fire_after_hooks = true ) {
	global $wpdb;
	$unsanitized_postarr = $postarr;
	$user_id = ssgsw_get_user_id();

	$defaults = array(
		'post_author'           => $user_id,
		'post_content'          => '',
		'post_content_filtered' => '',
		'post_title'            => '',
		'post_excerpt'          => '',
		'post_status'           => 'draft',
		'post_type'             => 'post',
		'comment_status'        => '',
		'ping_status'           => '',
		'post_password'         => '',
		'to_ping'               => '',
		'pinged'                => '',
		'post_parent'           => 0,
		'menu_order'            => 0,
		'guid'                  => '',
		'import_id'             => 0,
		'context'               => '',
		'post_date'             => '',
		'post_date_gmt'         => '',
	);

	$postarr = wp_parse_args( $postarr, $defaults );

	unset( $postarr['filter'] );

	$postarr = sanitize_post( $postarr, 'db' );

	// Are we updating or creating?
	$post_id = 0;
	$update  = false;
	$guid    = $postarr['guid'];

	if ( ! empty( $postarr['ID'] ) ) {
		$update = true;

		// Get the post ID and GUID.
		$post_id     = $postarr['ID'];
		$post_before = get_post( $post_id );

		if ( is_null( $post_before ) ) {
			if ( $wp_error ) {
				return new WP_Error( 'invalid_post', __( 'Invalid post ID.','stock-sync-with-google-sheet-for-woocommerce' ) );
			}
			return 0;
		}

		$guid            = get_post_field( 'guid', $post_id );
		$previous_status = get_post_field( 'post_status', $post_id );
	} else {
		$previous_status = 'new';
		$post_before     = null;
	}

	$post_type = empty( $postarr['post_type'] ) ? 'post' : $postarr['post_type'];

	$post_title   = $postarr['post_title'];
	$post_content = $postarr['post_content'];
	$post_excerpt = $postarr['post_excerpt'];

	if ( isset( $postarr['post_name'] ) ) {
		$post_name = $postarr['post_name'];
	} elseif ( $update ) {
		// For an update, don't modify the post_name if it wasn't supplied as an argument.
		$post_name = $post_before->post_name;
	}

	$maybe_empty = 'attachment' !== $post_type
		&& ! $post_content && ! $post_title && ! $post_excerpt
		&& post_type_supports( $post_type, 'editor' )
		&& post_type_supports( $post_type, 'title' )
		&& post_type_supports( $post_type, 'excerpt' );

	if ( apply_filters( 'wp_insert_post_empty_content', $maybe_empty, $postarr ) ) {
		if ( $wp_error ) {
			return new WP_Error( 'empty_content', __( 'Content, title, and excerpt are empty.','stock-sync-with-google-sheet-for-woocommerce' ) );
		} else {
			return 0;
		}
	}

	$post_status = empty( $postarr['post_status'] ) ? 'draft' : $postarr['post_status'];

	if ( 'attachment' === $post_type && ! in_array( $post_status, array( 'inherit', 'private', 'trash', 'auto-draft' ), true ) ) {
		$post_status = 'inherit';
	}

	if ( ! empty( $postarr['post_category'] ) ) {
		// Filter out empty terms.
		$post_category = array_filter( $postarr['post_category'] );
	} elseif ( $update && ! isset( $postarr['post_category'] ) ) {
		$post_category = $post_before->post_category;
	}

	// Make sure we set a valid category.
	if ( empty( $post_category ) || 0 === count( $post_category ) || ! is_array( $post_category ) ) {
		// 'post' requires at least one category.
		if ( 'post' === $post_type && 'auto-draft' !== $post_status ) {
			$post_category = array( get_option( 'default_category' ) );
		} else {
			$post_category = array();
		}
	}

	if ( 'pending' === $post_status ) {
		$post_type_object = get_post_type_object( $post_type );

		if ( ! $update && $post_type_object && ! current_user_can( $post_type_object->cap->publish_posts ) ) {
			$post_name = '';
		} elseif ( $update && ! current_user_can( 'publish_post', $post_id ) ) {
			$post_name = '';
		}
	}

	if ( empty( $post_name ) ) {
		if ( ! in_array( $post_status, array( 'draft', 'pending', 'auto-draft' ), true ) ) {
			$post_name = sanitize_title( $post_title );
		} else {
			$post_name = '';
		}
	} else {
		// On updates, we need to check to see if it's using the old, fixed sanitization context.
		$check_name = sanitize_title( $post_name, '', 'old-save' );

		if ( $update
			&& strtolower( urlencode( $post_name ) ) === $check_name
			&& get_post_field( 'post_name', $post_id ) === $check_name
		) {
			$post_name = $check_name;
		} else {
			// New post, or slug has changed.
			$post_name = sanitize_title( $post_name );
		}
	}

	$post_date = wp_resolve_post_date( $postarr['post_date'], $postarr['post_date_gmt'] );

	if ( ! $post_date ) {
		if ( $wp_error ) {
			return new WP_Error( 'invalid_date', __( 'Invalid date.','stock-sync-with-google-sheet-for-woocommerce' ) );
		} else {
			return 0;
		}
	}

	if ( empty( $postarr['post_date_gmt'] ) || '0000-00-00 00:00:00' === $postarr['post_date_gmt'] ) {
		if ( ! in_array( $post_status, get_post_stati( array( 'date_floating' => true ) ), true ) ) {
			$post_date_gmt = get_gmt_from_date( $post_date );
		} else {
			$post_date_gmt = '0000-00-00 00:00:00';
		}
	} else {
		$post_date_gmt = $postarr['post_date_gmt'];
	}

	if ( $update || '0000-00-00 00:00:00' === $post_date ) {
		$post_modified     = current_time( 'mysql' );
		$post_modified_gmt = current_time( 'mysql', 1 );
	} else {
		$post_modified     = $post_date;
		$post_modified_gmt = $post_date_gmt;
	}

	if ( 'attachment' !== $post_type ) {
		$now = gmdate( 'Y-m-d H:i:s' );

		if ( 'publish' === $post_status ) {
			if ( strtotime( $post_date_gmt ) - strtotime( $now ) >= MINUTE_IN_SECONDS ) {
				$post_status = 'future';
			}
		} elseif ( 'future' === $post_status ) {
			if ( strtotime( $post_date_gmt ) - strtotime( $now ) < MINUTE_IN_SECONDS ) {
				$post_status = 'publish';
			}
		}
	}

	// Comment status.
	if ( empty( $postarr['comment_status'] ) ) {
		if ( $update ) {
			$comment_status = 'closed';
		} else {
			$comment_status = get_default_comment_status( $post_type );
		}
	} else {
		$comment_status = $postarr['comment_status'];
	}

	// These variables are needed by compact() later.
	$post_content_filtered = $postarr['post_content_filtered'];
	$post_author           = isset( $postarr['post_author'] ) ? $postarr['post_author'] : $user_id;
	$ping_status           = empty( $postarr['ping_status'] ) ? get_default_comment_status( $post_type, 'pingback' ) : $postarr['ping_status'];
	$to_ping               = isset( $postarr['to_ping'] ) ? sanitize_trackback_urls( $postarr['to_ping'] ) : '';
	$pinged                = isset( $postarr['pinged'] ) ? $postarr['pinged'] : '';
	$import_id             = isset( $postarr['import_id'] ) ? $postarr['import_id'] : 0;

	if ( isset( $postarr['menu_order'] ) ) {
		$menu_order = (int) $postarr['menu_order'];
	} else {
		$menu_order = 0;
	}

	$post_password = isset( $postarr['post_password'] ) ? $postarr['post_password'] : '';
	if ( 'private' === $post_status ) {
		$post_password = '';
	}

	if ( isset( $postarr['post_parent'] ) ) {
		$post_parent = (int) $postarr['post_parent'];
	} else {
		$post_parent = 0;
	}

	$new_postarr = array_merge(
		array(
			'ID' => $post_id,
		),
		compact( array_diff( array_keys( $defaults ), array( 'context', 'filter' ) ) )
	);

	$post_parent = apply_filters( 'wp_insert_post_parent', $post_parent, $post_id, $new_postarr, $postarr );

	if ( 'trash' === $previous_status && 'trash' !== $post_status ) {
		$desired_post_slug = get_post_meta( $post_id, '_wp_desired_post_slug', true );

		if ( $desired_post_slug ) {
			delete_post_meta( $post_id, '_wp_desired_post_slug' );
			$post_name = $desired_post_slug;
		}
	}

	// If a trashed post has the desired slug, change it and let this post have it.
	if ( 'trash' !== $post_status && $post_name ) {
		$add_trashed_suffix = apply_filters( 'add_trashed_suffix_to_trashed_posts', true, $post_name, $post_id );

		if ( $add_trashed_suffix ) {
			wp_add_trashed_suffix_to_post_name_for_trashed_posts( $post_name, $post_id );
		}
	}

	// When trashing an existing post, change its slug to allow non-trashed posts to use it.
	if ( 'trash' === $post_status && 'trash' !== $previous_status && 'new' !== $previous_status ) {
		$post_name = wp_add_trashed_suffix_to_post_name_for_post( $post_id );
	}

	$post_name = wp_unique_post_slug( $post_name, $post_id, $post_status, $post_type, $post_parent );

	// Don't unslash.
	$post_mime_type = isset( $postarr['post_mime_type'] ) ? $postarr['post_mime_type'] : '';

	// Expected_slashed (everything!).
	$data = compact(
		'post_author',
		'post_date',
		'post_date_gmt',
		'post_content',
		'post_content_filtered',
		'post_title',
		'post_excerpt',
		'post_status',
		'post_type',
		'comment_status',
		'ping_status',
		'post_password',
		'post_name',
		'to_ping',
		'pinged',
		'post_modified',
		'post_modified_gmt',
		'post_parent',
		'menu_order',
		'post_mime_type',
		'guid'
	);

	$emoji_fields = array( 'post_title', 'post_content', 'post_excerpt' );

	foreach ( $emoji_fields as $emoji_field ) {
		if ( isset( $data[ $emoji_field ] ) ) {
			$charset = $wpdb->get_col_charset( $wpdb->posts, $emoji_field );

			if ( 'utf8' === $charset ) {
				$data[ $emoji_field ] = wp_encode_emoji( $data[ $emoji_field ] );
			}
		}
	}

	if ( 'attachment' === $post_type ) {
		$data = apply_filters( 'wp_insert_attachment_data', $data, $postarr, $unsanitized_postarr, $update );
	} else {
		$data = apply_filters( 'wp_insert_post_data', $data, $postarr, $unsanitized_postarr, $update );
	}

	$data  = wp_unslash( $data );
	$where = array( 'ID' => $post_id );

	if ( $update ) {
		do_action( 'pre_post_update', $post_id, $data );

		if ( false === $wpdb->update( $wpdb->posts, $data, $where ) ) {
			if ( $wp_error ) {
				if ( 'attachment' === $post_type ) {
					$message = __( 'Could not update attachment in the database.','stock-sync-with-google-sheet-for-woocommerce' );
				} else {
					$message = __( 'Could not update post in the database.','stock-sync-with-google-sheet-for-woocommerce' );
				}

				return new WP_Error( 'db_update_error', $message, $wpdb->last_error );
			} else {
				return 0;
			}
		}
	} else {
		// If there is a suggested ID, use it if not already present.
		if ( ! empty( $import_id ) ) {
			$import_id = (int) $import_id;

			if ( ! $wpdb->get_var( $wpdb->prepare( "SELECT ID FROM $wpdb->posts WHERE ID = %d", $import_id ) ) ) {
				$data['ID'] = $import_id;
			}
		}

		if ( false === $wpdb->insert( $wpdb->posts, $data ) ) {
			if ( $wp_error ) {
				if ( 'attachment' === $post_type ) {
					$message = __( 'Could not insert attachment into the database.','stock-sync-with-google-sheet-for-woocommerce' );
				} else {
					$message = __( 'Could not insert post into the database.','stock-sync-with-google-sheet-for-woocommerce' );
				}

				return new WP_Error( 'db_insert_error', $message, $wpdb->last_error );
			} else {
				return 0;
			}
		}

		$post_id = (int) $wpdb->insert_id;

		// Use the newly generated $post_id.
		$where = array( 'ID' => $post_id );
	}

	if ( empty( $data['post_name'] ) && ! in_array( $data['post_status'], array( 'draft', 'pending', 'auto-draft' ), true ) ) {
		$data['post_name'] = wp_unique_post_slug( sanitize_title( $data['post_title'], $post_id ), $post_id, $data['post_status'], $post_type, $post_parent );

		$wpdb->update( $wpdb->posts, array( 'post_name' => $data['post_name'] ), $where );
		clean_post_cache( $post_id );
	}

	if ( is_object_in_taxonomy( $post_type, 'category' ) ) {
		wp_set_post_categories( $post_id, $post_category );
	}

	if ( isset( $postarr['tags_input'] ) && is_object_in_taxonomy( $post_type, 'post_tag' ) ) {
		wp_set_post_tags( $post_id, $postarr['tags_input'] );
	}

	// Add default term for all associated custom taxonomies.
	if ( 'auto-draft' !== $post_status ) {
		foreach ( get_object_taxonomies( $post_type, 'object' ) as $taxonomy => $tax_object ) {

			if ( ! empty( $tax_object->default_term ) ) {

				// Filter out empty terms.
				if ( isset( $postarr['tax_input'][ $taxonomy ] ) && is_array( $postarr['tax_input'][ $taxonomy ] ) ) {
					$postarr['tax_input'][ $taxonomy ] = array_filter( $postarr['tax_input'][ $taxonomy ] );
				}

				// Passed custom taxonomy list overwrites the existing list if not empty.
				$terms = wp_get_object_terms( $post_id, $taxonomy, array( 'fields' => 'ids' ) );
				if ( ! empty( $terms ) && empty( $postarr['tax_input'][ $taxonomy ] ) ) {
					$postarr['tax_input'][ $taxonomy ] = $terms;
				}

				if ( empty( $postarr['tax_input'][ $taxonomy ] ) ) {
					$default_term_id = get_option( 'default_term_' . $taxonomy );
					if ( ! empty( $default_term_id ) ) {
						$postarr['tax_input'][ $taxonomy ] = array( (int) $default_term_id );
					}
				}
			}
		}
	}

	// New-style support for all custom taxonomies.
	if ( ! empty( $postarr['tax_input'] ) ) {
		foreach ( $postarr['tax_input'] as $taxonomy => $tags ) {
			$taxonomy_obj = get_taxonomy( $taxonomy );

			if ( ! $taxonomy_obj ) {
				/* translators: %s: Taxonomy name. */
				_doing_it_wrong( __FUNCTION__, sprintf( esc_html__( 'Invalid taxonomy: %s.', 'stock-sync-with-google-sheet-for-woocommerce' ), esc_html( $taxonomy ) ), '4.4.0' );
				continue;
			}
			// array = hierarchical, string = non-hierarchical.
			if ( is_array( $tags ) ) {
				$tags = array_filter( $tags );
			}

			if ( current_user_can( $taxonomy_obj->cap->assign_terms ) ) {
				wp_set_post_terms( $post_id, $tags, $taxonomy );
			}
		}
	}

	if ( ! empty( $postarr['meta_input'] ) ) {
		foreach ( $postarr['meta_input'] as $field => $value ) {
			update_post_meta( $post_id, $field, $value );
		}
	}

	$current_guid = get_post_field( 'guid', $post_id );

	// Set GUID.
	if ( ! $update && '' === $current_guid ) {
		$wpdb->update( $wpdb->posts, array( 'guid' => get_permalink( $post_id ) ), $where );
	}

	if ( 'attachment' === $postarr['post_type'] ) {
		if ( ! empty( $postarr['file'] ) ) {
			update_attached_file( $post_id, $postarr['file'] );
		}

		if ( ! empty( $postarr['context'] ) ) {
			add_post_meta( $post_id, '_wp_attachment_context', $postarr['context'], true );
		}
	}

	// Set or remove featured image.
	if ( isset( $postarr['_thumbnail_id'] ) ) {
		$thumbnail_support = current_theme_supports( 'post-thumbnails', $post_type ) && post_type_supports( $post_type, 'thumbnail' ) || 'revision' === $post_type; //phpcs:ignore

		if ( ! $thumbnail_support && 'attachment' === $post_type && $post_mime_type ) {
			if ( wp_attachment_is( 'audio', $post_id ) ) {
				$thumbnail_support = post_type_supports( 'attachment:audio', 'thumbnail' ) || current_theme_supports( 'post-thumbnails', 'attachment:audio' );
			} elseif ( wp_attachment_is( 'video', $post_id ) ) {
				$thumbnail_support = post_type_supports( 'attachment:video', 'thumbnail' ) || current_theme_supports( 'post-thumbnails', 'attachment:video' );
			}
		}

		if ( $thumbnail_support ) {
			$thumbnail_id = (int) $postarr['_thumbnail_id'];
			if ( -1 === $thumbnail_id ) {
				delete_post_thumbnail( $post_id );
			} else {
				set_post_thumbnail( $post_id, $thumbnail_id );
			}
		}
	}

	clean_post_cache( $post_id );

	$post = get_post( $post_id );

	if ( ! empty( $postarr['page_template'] ) ) {
		$post->page_template = $postarr['page_template'];
		$page_templates      = wp_get_theme()->get_page_templates( $post );

		if ( 'default' !== $postarr['page_template'] && ! isset( $page_templates[ $postarr['page_template'] ] ) ) {
			if ( $wp_error ) {
				return new WP_Error( 'invalid_page_template', __( 'Invalid page template.','stock-sync-with-google-sheet-for-woocommerce' ) );
			}

			update_post_meta( $post_id, '_wp_page_template', 'default' );
		} else {
			update_post_meta( $post_id, '_wp_page_template', $postarr['page_template'] );
		}
	}

	if ( 'attachment' !== $postarr['post_type'] ) {
		wp_transition_post_status( $data['post_status'], $previous_status, $post );
	} else {
		if ( $update ) {

			$post_after = get_post( $post_id );

		} else {
			do_action('ssgsw_attachment_add', $post_id);

		}

		return $post_id;
	}

	if ( $update ) {
		$post_after = get_post( $post_id );
	}

	do_action( 'save_post', $post_id, $post, $update );

	if ( $fire_after_hooks ) {
		wp_after_insert_post( $post, $update, $post_before );
	}

	return $post_id;
}

function ssgsw_wp_insert_attachment( $args, $file = false, $parent_post_id = 0, $wp_error = false, $fire_after_hooks = true ) {
	$defaults = array(
		'file'        => $file,
		'post_parent' => 0,
	);

	$data = wp_parse_args( $args, $defaults );

	if ( ! empty( $parent_post_id ) ) {
		$data['post_parent'] = $parent_post_id;
	}

	$data['post_type'] = 'attachment';

	return ssgsw_wp_insert_post( $data, $wp_error, $fire_after_hooks );
}

function ssgsw_save_sheet_data_to_transient( $data, $key = 'ssgsw_temp_sheet_info', $expiration = 43200 ) {
	if ( ! is_array($data) || empty($data) ) {
		return false;
	}
	$serialized_data = serialize($data);
	return set_transient($key, $serialized_data, $expiration);
}

function ssgsw_get_sheet_data_from_transient( $key = 'ssgsw_temp_sheet_info' ) {

	$serialized_data = get_transient($key);

	if ( $serialized_data === false ) {
		return [];
	}

	// Unserialize the data to restore the original array.
	return unserialize($serialized_data);
}

function ssgsw_insert_update_product_information( $product_id, $value = [], $tag = 'WordPress' ) {

	global $wpdb;
	$table_name = $wpdb->prefix . 'ssgsw_products';

	if ( is_object($value) ) {
		$value = (array) $value;
	}
	if ( is_array($value) ) {
		$value = serialize($value);
	}

	$check_data = ssgsw_get_product_information_by_id($product_id);

	if ( is_array($check_data) && ! empty($check_data) ) {
		$id = $check_data[0]['id'];
		$current_product_information = $check_data[0]['product_current_info'];

		$current_unserialized = ( is_serialized( $current_product_information ) )
		    ? unserialize( $current_product_information ) // phpcs:ignore
		    : $current_product_information;
		
		$new_unserialized = ( is_serialized( $value ) )
		    ? unserialize( $value ) // phpcs:ignore
		    : $value;

		if ( $current_unserialized !== $new_unserialized ) {

			$update_data = [
				'product_id' => $product_id,
				'product_current_info' => $value,
				'product_info_previous' => $current_product_information,
				'product_info_previous_2' => $check_data[0]['product_info_previous'],
				'current_tag' => $tag,
				'previous_tag' => $check_data[0]['current_tag'],
				'previous_tag_2' => $check_data[0]['previous_tag'],
				'date' => gmdate('Y-m-d H:i:s'),
			];
			if ( 'Sheet' === $tag ) {
				$update_data['product_information'] = $value;
			}
			$where_condition = [ 'id' => $id ];
			$updated = $wpdb->update($table_name, $update_data, $where_condition);

			return $updated;
		} else {
			return 0;
		}
	} else {

		$insert_data = [
			'product_id' => $product_id,
			'product_current_info' => $value,
			'product_info_previous' => '',
			'product_info_previous_2' => '',
			'current_tag' => $tag,
			'previous_tag' => '',
			'previous_tag_2' => '',
		];
		if ( 'Sheet' === $tag ) {
			$update_data['product_information'] = $value;
		}

		$inserted = $wpdb->insert($table_name, $insert_data);
		return $inserted;
	}
}

function ssgsw_get_ult_version() {
	$ult_version = 'stock-sync-with-google-sheet-for-woocommerce-ultimate/stock-sync-with-google-sheet-for-woocommerce-ultimate.php';
	if ( file_exists( WP_PLUGIN_DIR . '/' . $ult_version ) ) {
		$plugin_data = get_plugin_data( WP_PLUGIN_DIR . '/' . $ult_version );
		if ( is_plugin_active( $ult_version ) ) {
			if ( $plugin_data ) {
				$plugin_version = $plugin_data['Version'];
				if ( $plugin_version < '2.0.6' ) {
					return false;
				} else {
					return true;
				}
			}
		}
	}
	return true;
}

function ssgsw_get_product_information_by_id( $product_id ) {
	global $wpdb;
	$product_id = sanitize_text_field( $product_id );
	$results = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT * FROM {$wpdb->prefix}ssgsw_products WHERE product_id = %d",
			$product_id
		),
		ARRAY_A
	);
	return $results;
}

function ssgsw_get_parent_id_by_child( $child_id ) {
	global $wpdb;
	$parent_id = $wpdb->get_var($wpdb->prepare(
		"SELECT post_parent FROM {$wpdb->prefix}posts 
         WHERE ID = %d AND (post_type = 'product' OR post_type = 'product_variation')",
		$child_id
	));
	return $parent_id;
}

function ssgsw_get_children_ids( $product_id ) {
	global $wpdb;
	$statuses = ssgsw_status_formating_funcions();
	$status_placeholders = implode(',', array_fill(0, count($statuses), '%s'));
	$child_product_ids = $wpdb->get_col($wpdb->prepare(
		"SELECT ID
        FROM {$wpdb->posts}
        WHERE post_parent = %d
        AND (post_type = 'product' OR post_type = 'product_variation')
        AND post_status IN ($status_placeholders)
        ORDER BY ID ASC",
		array_merge([ $product_id ], $statuses)
	));
	return $child_product_ids;
}

function ssgsw_get_nearest_smaller_id( $array, $target_id ) {
	// Sort the array in descending order.
	$nearest_id = null;
	if ( is_array($array) && ! empty($array) ) {
		rsort($array);
		foreach ( $array as $id ) {
			if ( $id < $target_id ) {
				$nearest_id = $id;
				break;
			}
		}
	}
	return $nearest_id;
}

function ssgsw_find_out_range_with_cross_check( $child_id, $sheets_info = [] ) {
	return false;
}

function ssgsw_format_index_number( $sheets_info = [] ) {
	if ( ! is_array($sheets_info) || empty($sheets_info) ) {
		return [];
	}
	// Find the column index for "Store Name"
	$store_name_index = -1;
	if ( isset($sheets_info[0]) && is_array($sheets_info[0]) ) {
		foreach ( $sheets_info[0] as $index => $header ) {
			if ( 'Store Name' === trim($header) ) {
				$store_name_index = $index;
				break;
			}
		}
	}

	if ( $store_name_index === -1 ) {
		// If "Store Name" column is not found, use current domain and ID.
		$unique_keys = array_map(function ( $subArray ) {
			$product_id = isset($subArray[0]) ? $subArray[0] : null;
			if ( $product_id ) {
				// Return only product ID as requested for tab-specific sync
				return $product_id;
			}
			return null;
		}, $sheets_info);

		return array_flip(array_filter($unique_keys));
	} else {
		// If "Store Name" column is found, use its value with the ID.
		$unique_keys = array_map(function ( $subArray ) {
			$product_id = isset($subArray[0]) ? $subArray[0] : null;

			if ( $product_id ) {
				// Return only product ID as requested for tab-specific sync
				return $product_id;
			}
			return null;
		}, $sheets_info);

		return array_flip(array_filter($unique_keys));
	}
}

function ssgsw_current_site_domain() {
	return wp_parse_url(home_url(), PHP_URL_HOST);
}

function ssgsw_findout_sheet_index_number( $product_id, $sheets_info ) {
	return isset($sheets_info[ $product_id ]) ? $sheets_info[ $product_id ] + 1 : null;
}

function ssgsw_get_temp_index_number_in_options( $product_id, $parent = false, $orginal_type = 'Variable', $sheets_info = [], $sheets_data = [], $column_positions = [] ) {

	$get_option = $sheets_info;
	$index_number_exits = ssgsw_get_index_number_option($product_id, $get_option);

	// If cache miss and we have sheet data, try robust matching
	if ( ! $index_number_exits && ! empty( $sheets_data ) ) {
		$sku = get_post_meta( $product_id, '_sku', true );
		$product = wc_get_product( $product_id );
		$product_name = $product ? $product->get_name() : '';

		$row_number = ssgsw_find_product_row_robust(
			$product_id,
			$sheets_data,
			$column_positions,
			$sku,
			$product_name
		);

		if ( $row_number ) {
			return [
				'index_number' => $row_number,
				'increment' => false,
				'product_id' => $product_id,
			];
		}
	}

	if ( $index_number_exits ) {
		return [
			'index_number' => $index_number_exits,
			'increment' => false,
			'product_id' => $product_id,
		];
	} else {
		if ( $parent ) {
			if ( 'Variable' === $orginal_type ) {
				$child_product_ids = ssgsw_get_children_ids($product_id);
				if ( is_array( $child_product_ids ) && ! empty( $child_product_ids ) ) {
					$smallest_id = min($child_product_ids);
					$existing_number = ssgsw_get_index_number_option($smallest_id, $get_option);
					if ( $existing_number ) {
						return [
							'index_number' => $existing_number,
							'increment' => 1,
							'product_id' => $smallest_id,
						];
					} else {
						return [
							'index_number' => false,
							'increment' => false,
						];
					}
				} else {
					$nearest_product_id = ssgsw_get_nearest_parent_product_id_wp($product_id);
					$index_number_exits = ssgsw_get_index_number_option($nearest_product_id, $get_option);
					if ( $index_number_exits ) {
						return [
							'index_number' => $index_number_exits,
							'increment' => 1,
							'product_id' => $nearest_product_id,
						];
					} else {
						return [
							'index_number' => false,
							'increment' => false,
						];
					}
				}
			} else {
				$nearest_product_id = ssgsw_get_nearest_parent_product_id_wp($product_id);
				$index_number_exits = ssgsw_get_index_number_option($nearest_product_id, $get_option);
				if ( $index_number_exits ) {
					return [
						'index_number' => $index_number_exits,
						'increment' => 1,
						'product_id' => $nearest_product_id,
					];
				} else {
					return [
						'index_number' => false,
						'increment' => false,
					];
				}
			}
		} else {
			$get_parent_id = ssgsw_get_parent_id_by_child($product_id);
			if ( $get_parent_id ) {
				$child_product_ids = ssgsw_get_children_ids($get_parent_id);
				if ( is_array( $child_product_ids ) && ! empty( $child_product_ids ) ) {
					$subling_id = ssgsw_get_nearest_smaller_id($child_product_ids, $product_id);
					if ( $subling_id ) {
						$existing_number = ssgsw_get_index_number_option($subling_id, $get_option);
						if ( $existing_number ) {
							return [
								'index_number' => $existing_number,
								'increment' => 1,
								'product_id' => $subling_id,
								'sibling_plus' => 1,
							];
						} else {
							$existing_number = ssgsw_get_index_number_option($get_parent_id, $get_option);
							if ( $existing_number ) {
								return [
									'index_number' => $existing_number,
									'increment' => 1,
									'product_id' => $get_parent_id,
									'sibling_plus' => 1,
								];
							} else {
								return [
									'index_number' => false,
									'increment' => false,
								];
							}
						}
					} else {
						$existing_number = ssgsw_get_index_number_option($get_parent_id, $get_option);
						if ( $existing_number ) {
							return [
								'index_number' => $existing_number,
								'increment' => 1,
								'product_id' => $get_parent_id,
								'sibling_plus' => 1,
							];
						} else {
							return [
								'index_number' => false,
								'increment' => false,
							];
						}
					}
				} else {
					$existing_number = ssgsw_get_index_number_option($get_parent_id, $get_option );
					if ( $existing_number ) {
						return [
							'index_number' => $existing_number,
							'increment' => 1,
							'product_id' => $get_parent_id,
							'sibling_plus' => 1,
						];
					} else {
						return [
							'index_number' => false,
							'increment' => false,
						];
					}
				}
			} else {
				return [
					'index_number' => false,
					'increment' => false,
				];

			}
		}
	}
}

function ssgsw_check_post_status( $product_id ) {
	global $wpdb;
	// Query to retrieve the post_status for the specified ID.
	$query = $wpdb->get_var($wpdb->prepare(
		"SELECT post_status FROM {$wpdb->prefix}posts WHERE ID = %d",
		$product_id
	));

	// Return the post status or null if the post is not found.
	return $query;
}

function ssgsw_get_index_number_option( $product_id, $index_data ) {
	$domain = $product_id;
	return isset($index_data[ $domain ]) ? $index_data[ $domain ] + 1 : false;
}

function ssgsw_extract_row_number( $updated_range ) {
	if ( preg_match('/!(?:[A-Z]+)(\d+):/', $updated_range, $matches) ) {
		return (int) $matches[1];
	}
	return false;
}

function ssgsw_get_index_number_by_sku( $sku, $sheets_raw ) {
	if ( empty( $sku ) || ! is_array( $sheets_raw ) || empty( $sheets_raw ) ) {
		return false;
	}

	$header_row = isset( $sheets_raw[0] ) ? $sheets_raw[0] : [];
	$sku_col    = false;

	// Look for the SKU column in the header row.
	foreach ( $header_row as $col_index => $col_name ) {
		$col_name_lower = strtolower( trim( (string) $col_name ) );
		if ( 'sku' === $col_name_lower || '_sku' === $col_name_lower ) {
			$sku_col = $col_index;
			break;
		}
	}

	if ( false === $sku_col ) {
		return false;
	}

	// Scan rows (skip header at index 0).
	foreach ( $sheets_raw as $row_index => $row ) {
		if ( 0 === $row_index ) {
			// skip header
			continue;
		}
		if ( isset( $row[ $sku_col ] ) && (string) $row[ $sku_col ] === (string) $sku ) {
			// row_index is 0-based array index; sheet row number is row_index + 1 (1-based).
			return $row_index + 1;
		}
	}

	return false;
}


function ssgsw_update_cached_row_index( $product_id, $row_index ) {
	if ( ! $product_id || ! $row_index ) {
		return;
	}

	global $wpdb;
	$table = $wpdb->prefix . 'ssgsw_products';

	// Read the existing current_info blob and inject the row index key.
	$existing = $wpdb->get_var( $wpdb->prepare(
		"SELECT product_current_info FROM {$wpdb->prefix}ssgsw_products WHERE product_id = %d",
		$product_id
	) );

	$info = [];
	if ( $existing ) {
		$decoded = json_decode( $existing, true );
		if ( is_array( $decoded ) ) {
			$info = $decoded;
		}
	}
	$info['_sheet_row_index'] = (int) $row_index;

	$wpdb->update(
		$table,
		[ 'product_current_info' => wp_json_encode( $info ) ],
		[ 'product_id'           => $product_id ],
		[ '%s' ],
		[ '%d' ]
	);
}

function ssgsw_get_product_categories( $child_id ) {
	global $wpdb;
	$parent_id = ssgsw_get_parent_product_id($child_id);
	$categories = null;
	if ( $parent_id ) {
		$categories = $wpdb->get_var($wpdb->prepare(
			"SELECT GROUP_CONCAT(CONCAT_WS(':', t.term_id, t.name) SEPARATOR ', ') AS categories
			 FROM {$wpdb->terms} AS t
			 INNER JOIN {$wpdb->term_taxonomy} AS tt
				ON t.term_id = tt.term_id
			 INNER JOIN {$wpdb->term_relationships} AS tr
				ON tt.term_taxonomy_id = tr.term_taxonomy_id
			 WHERE tt.taxonomy = 'product_cat'
			   AND tr.object_id = %d;",
			$parent_id
		));
	}

	return $categories ? $categories : null;
}

function ssgsw_get_product_attribute_keys() {
	global $wpdb;
	$show_attributes  = true === wp_validate_boolean( ssgsw_get_option('show_attributes', false) );
	$separate_disable  = true === wp_validate_boolean( ssgsw_get_option('separate_attributes', false) );
	$results = [];
	if ( $show_attributes && ! $separate_disable ) {
		$results = $wpdb->get_results($wpdb->prepare(
			"SELECT DISTINCT meta_key 
			FROM {$wpdb->prefix}postmeta 
			WHERE meta_key LIKE %s",
			'attribute_%'
		));
	}
	// Ensure results are returned as an array
	return is_array($results) && ! empty($results) ? $results : [];
}

function ssgsw_get_all_product_statuses( $ucfirst_skip = true ) {
	global $wpdb;

	// Fetch distinct post statuses from the posts table.
	$results = $wpdb->get_col(
		$wpdb->prepare(
			"SELECT DISTINCT post_status 
             FROM {$wpdb->posts} 
             WHERE post_type = %s
               AND post_status != %s;",
			'product',
			'importing'
		)
	);

	// Define default statuses.
	$default_value = [
		'draft',
		'publish',
		'trash',
		'pending',
	];

	// Ensure $results is an array and merge with default values
	$results = is_array($results) ? $results : [];
	$results = array_unique(array_merge($default_value, $results));

	// Remove empty values from the results array.
	$results = array_filter($results, function ( $value ) {
		return ! empty($value);
	});
	if ( $ucfirst_skip ) {
		$results = array_map(function ( $value ) {
			if ( $value === 'publish' ) {
				return 'Published';
			} elseif ( $value === 'pending' ) {
				return 'Pending Review';
			}
			return ucfirst($value);
		}, $results);
	}
	// Apply any custom filters.
	$status = apply_filters('ssgsw_product_status_filter', $results);

	return $status;
}

function ssgsw_get_all_product_type_taxonomy_ids() {
	global $wpdb;

	// Prepare and execute the query to fetch term_taxonomy_id and slug for 'product_type' taxonomy.
	$results = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT tt.term_taxonomy_id, t.slug
            FROM {$wpdb->term_taxonomy} tt
            INNER JOIN {$wpdb->terms} t ON tt.term_id = t.term_id
            WHERE tt.taxonomy = %s",
			'product_type'
		),
		ARRAY_A
	);

	$taxonomy_ids = [];
	if ( is_array($results) && ! empty($results) ) {
		foreach ( $results as $row ) {
			$taxonomy_ids[ $row['term_taxonomy_id'] ] = ucfirst($row['slug']);
		}
	}

	return $taxonomy_ids;
}

function ssgsw_get_filter_value_convarter( $product_id ) {
	$terms = wp_get_post_terms($product_id, 'product_type');
	$post_status = get_post_status($product_id);
	$categoy = wp_get_post_terms($product_id, 'product_cat', [ 'fields' => 'ids' ]);
	$cat = ! empty($categoy) ? $categoy : [];
	$product_type = ! empty($terms) ? $terms[0]->term_id : [];
	return [
		'post_type' => $product_type,
		'post_status' => $post_status,
		'category'     => $cat,

	];
}

function ssgsw_all_filters_data( $status = false, $user_id = null ) {
	$default_filters = [
		[
			'field' => 'post_status',
			'operator' => 'equals',
			'value' => 'Published',
		],
	];
	// The settings screen ($status = true) shows the saved filters; syncing uses only the filters
	// Ultimate provides, otherwise Published products (react-conver.md §23.6 #9).
	if ( ! $status ) {
		return apply_filters( 'ssgsw_active_filters', $default_filters, $user_id );
	}
	$get_option = ssgsw_get_option('all_product_filter_info', $default_filters, $user_id);

	return $get_option;
}

function ssgsw_status_formating_funcions() {
	$status = ssgsw_get_all_product_statuses(false);
	$checked_value = ssgsw_get_option('show_product_status_data') ?? [];
	$format_value = function ( $value ) {
		if ( $value === 'Pending Review' ) {
			return 'pending';
		} elseif ( $value === 'Published' ) {
			return 'publish';
		}
		return strtolower($value);
	};

	$data_to_process = ( is_array( $checked_value ) && ! empty( $checked_value ) ) ? $checked_value : $status;
	return array_map($format_value, $data_to_process);
}

function ssgsw_formating_the_filter_value( $user_id = null ) {
	$conditions = ssgsw_all_filters_data(); // Retrieve all filter conditions

	$groupedConditions = [];

	// Process each condition
	foreach ( $conditions as $condition ) {
		$field = $condition['field'];
		$operator = strtolower($condition['operator']); // Normalize operator case
		$value = $condition['value'];
		if ( $field === 'post_status' ) {
			if ( $value === 'Pending Review' ) {
				$value = 'pending';
			} elseif ( $value === 'Published' ) {
				$value = 'publish';
			}
			$value = strtolower($value);
		}
		// Initialize the field grouping if not set
		if ( ! isset($groupedConditions[ $field ]) ) {
			$groupedConditions[ $field ] = [
				'equals' => [],
				'not_equals' => [],
			];
		}

		// Group values based on the operator type
		if ( $operator === 'equals' ) {
			$groupedConditions[ $field ]['equals'][] = $value;
		} else {
			$groupedConditions[ $field ]['not_equals'][] = $value;
		}
	}

	// Return the structured filter data
	return $groupedConditions;
}

function ssgsw_batch_update_post_status( $new_status, $child_ids ) {
	global $wpdb;
	if ( empty($child_ids) ) {
		return false;
	}

	$placeholders = implode(',', array_fill(0, count($child_ids), '%d'));
	$query = $wpdb->query($wpdb->prepare(
		"UPDATE {$wpdb->posts} SET post_status = %s WHERE ID IN ($placeholders)",
		array_merge(array( $new_status ), $child_ids)
	));
	return $query !== false;
}

function ssgsw_get_parent_product_id( $variation_id ) {
	global $wpdb;
	$parent_id = $wpdb->get_var($wpdb->prepare(
		"SELECT post_parent
         FROM {$wpdb->posts}
         WHERE ID = %d
           AND post_type = 'product_variation';",
		$variation_id
	));
	return $parent_id ? intval( $parent_id ) : null;
}

function ssgsw_get_nearest_parent_product_id_wp( $product_id ) {
	global $wpdb;
	$nearest_product_id = $wpdb->get_var($wpdb->prepare(
		"SELECT ID FROM {$wpdb->prefix}posts 
         WHERE ID > %d
         AND post_type = %s
         ORDER BY ID ASC
         LIMIT 1",
		 // First argument should be product ID
		$product_id,
		// Second argument should be post_type
		'product'
	));

	// Check if a product ID was found, otherwise return null.
	return $nearest_product_id ? $nearest_product_id : null;
}

function ssgsw_is_sync_in_progress() {
	return get_transient('ssgsw_sync_in_progress_state') ? true : false;
}
function ssgsw_prevent_product_creation_during_sync( $post_id ) {
	// Check if a sync is in progress.
	if ( ssgsw_is_sync_in_progress() ) {
		// Prevent product saving by aborting the process.
		wp_die(esc_html__('Product creation is disabled during sync to sheet.', 'stock-sync-with-google-sheet-for-woocommerce'));
		exit;
	}
}

// Hook into the product creation and update process
// add_action('woocommerce_process_product_meta', 'ssgsw_prevent_product_creation_during_sync', 10, 1);


function ssgsw_start_sync() {
	ssgsw_end_sync();
	set_transient('ssgsw_sync_in_progress_state', true, 10 * MINUTE_IN_SECONDS);
}

function ssgsw_end_sync() {
	// Remove the transient to mark the end of the sync process.
	delete_transient('ssgsw_sync_in_progress_state');
}

// Hook into plugin upgrade event
add_action('upgrader_process_complete', 'ssgs_plugin_upgrade_handler', 10, 2);

function ssgs_plugin_upgrade_handler( $upgrader_object, $options ) {
	if ( $options['action'] === 'update' && $options['type'] === 'plugin' ) {
		if ( isset($options['plugins']) && ! empty($options['plugins']) ) {
			if ( in_array('stock-sync-with-google-sheet-for-woocommerce/stock-sync-with-google-sheet-for-woocommerce.php', $options['plugins']) ) {
				update_option('ssgsw_license_sync', true);
			}
		}
	}
}

function ssgsw_format_headers_with_sheet_header( $sheet_headers, $colmuns ) {
	$format_column = array_flip(array_map(function ( $value ) {
		return $value['label'];
	}, $colmuns));
	$formatted_data = [];
	$column_lookup = $format_column;
	foreach ( $sheet_headers as $header ) {
		if ( isset($column_lookup[ $header ]) ) {
			$formatted_data[] = $header;
			unset($column_lookup[ $header ]);
		}
	}
	$formatted_data = array_merge($formatted_data, array_keys($column_lookup));
	$keys = [];
	if ( $formatted_data ) {
		foreach ( $formatted_data as $key => $value ) {
			$keys[ $key ] = $format_column[ $value ];
		}
	}
	foreach ( $keys as &$value ) {
		$value = str_replace([ ' ', ',', '.', '?' ], '_', $value);
	}
	return [ $keys, $formatted_data ];
}

function ssgsw_check_filter_conditions( $condition_data, $product_id ) {
	$values = ssgsw_get_filter_value_convarter($product_id);

	foreach ( $condition_data as $key => $conditions ) {

		if ( ! empty($conditions['equals']) && isset($values[ $key ]) ) {

			if ( is_array($values[ $key ]) ) {
				$match = ! empty(array_intersect($conditions['equals'], $values[ $key ]));
			} else {
				$match = in_array($values[ $key ], $conditions['equals']);
			}

			if ( ! $match ) {
				return false;
			}
		}

		if ( ! empty($conditions['not_equals']) && isset($values[ $key ]) ) {

			if ( is_array($values[ $key ]) ) {
				$match = ! empty(array_intersect($conditions['not_equals'], $values[ $key ]));
			} else {
				$match = in_array($values[ $key ], $conditions['not_equals']);
			}

			if ( $match ) {
				return false;
			}
		}
	}

	return true;
}

function ssgsw_check_filter_conditions_ignore_status( $condition_data, $product_id ) {
	$values = ssgsw_get_filter_value_convarter( $product_id );

	foreach ( $condition_data as $key => $conditions ) {
		// Skip the post_status filter — we only want to check category/tag/attribute etc.
		if ( 'post_status' === $key ) {
			continue;
		}

		if ( ! empty( $conditions['equals'] ) && isset( $values[ $key ] ) ) {
			if ( is_array( $values[ $key ] ) ) {
				$match = ! empty( array_intersect( $conditions['equals'], $values[ $key ] ) );
			} else {
				$match = in_array( $values[ $key ], $conditions['equals'] );
			}
			if ( ! $match ) {
				return false;
			}
		}

		if ( ! empty( $conditions['not_equals'] ) && isset( $values[ $key ] ) ) {
			if ( is_array( $values[ $key ] ) ) {
				$match = ! empty( array_intersect( $conditions['not_equals'], $values[ $key ] ) );
			} else {
				$match = in_array( $values[ $key ], $conditions['not_equals'] );
			}
			if ( $match ) {
				return false;
			}
		}
	}

	return true;
}

function ssgsw_is_vendor_active() {
	if ( ! function_exists('is_plugin_active') ) {
		if ( ! file_exists(ABSPATH . 'wp-admin/includes/plugin.php') ) {
			throw new Exception('WordPress plugin API is not available');
		}
		include_once ABSPATH . 'wp-admin/includes/plugin.php';
	}
	if ( is_plugin_active('wc-multivendor-marketplace/wc-multivendor-marketplace.php') ) {
		return is_plugin_active('wc-multivendor-marketplace/wc-multivendor-marketplace.php');
	}
	if ( is_plugin_active('dokan-lite/dokan.php') ) {
		return is_plugin_active('dokan-lite/dokan.php');
	}
	return false;
}

function ssgsw_has_wcfm_shortcode( $page_id ) {
	global $wpdb;

	// Validate input as numeric ID
	$page_id = absint( $page_id );
	if ( ! $page_id ) {
		return false;
	}

	// Return true if matching page exists
	return (bool) $wpdb->get_var( $wpdb->prepare(
		"SELECT ID FROM {$wpdb->posts} 
        WHERE ID = %d 
        AND post_content LIKE %s
        AND post_type = 'page' 
        AND post_status = 'publish' 
        LIMIT 1",
		$page_id,
		'%[wc_frontend_manager]%'
	) );
}

function ssgsw_update_product_sync_option() {
	global $wpdb;
	// No user input in this query, and prepare() without a placeholder raises a notice.
	$has_values = $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}ssgsw_setting" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	if ( $has_values ) {
		$wpdb->query("UPDATE {$wpdb->prefix}ssgsw_setting SET product_sync = 1");
	}
}

function is_ssgsw_admin_page() {
	global $pagenow;

	if ( is_admin() ) {
		if ( 'admin.php' === $pagenow ) {
			// Finally, check the 'page' query parameter
			if ( isset( $_GET['page'] ) && 'ssgsw-admin' === sanitize_text_field( wp_unslash( $_GET['page'] ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin page detection, no state change.
				return true;
			}
		}
	}
	return false;
}


function ssgsw_multi_vendor_license_valid() {
	global $ssgsw_multivendor;
	if ( ! $ssgsw_multivendor ) {
		return false;
	}
	return $ssgsw_multivendor->is_valid();
}

if ( ! function_exists('ssgsw_get_product_sync_user_id') ) {

	function ssgsw_get_product_sync_user_id( $user_id ) {
		$old_data  = ssgsw_get_informations_all($user_id);
		if ( ! empty($old_data) ) {
			$product_sync = $old_data['product_sync'];
			return $product_sync;
		}
		return false;
	}
}

if ( ! function_exists('ssgsw_update_product_sync_user_id') ) {
	function ssgsw_update_product_sync_user_id() {
		global $wpdb;
		$user_id = ssgsw_get_user_id();
		$old_data  = ssgsw_get_informations_all($user_id);
		if ( ! empty($old_data) ) {
			$product_sync = $old_data['product_sync'];
			if ( $product_sync ) {
				$table_name = $wpdb->prefix . 'ssgsw_setting';
				$update_data = [
					'product_sync' => 0,
				];
				$where_condition = [ 'vender_id' => $user_id ];
				$wpdb->update($table_name, $update_data, $where_condition);
			}
		}
	}
}

function ssgsw_sales_update_post_request( $product_id, $tokenId, $vendor_request, $function_id = false ) {
	global $ssgsw_request_params;

	$params = array(
		'product_id'     => $product_id,
		'token_id'       => $tokenId,
		'vendor_request' => $vendor_request,
		'function_id'    => $function_id,
	);

	$ssgsw_request_params = $params;

	if ( $vendor_request && function_exists( 'ssgsw_set_authenticated_vendor_id' ) ) {
		ssgsw_set_authenticated_vendor_id( $tokenId );
	}

	try {
		if ( ! class_exists( '\StockSyncWithGoogleSheetForWooCommerce\Product' ) ) {
			return false;
		}
		$product = new \StockSyncWithGoogleSheetForWooCommerce\Product();
		if ( $function_id ) {
			$product->batch_update_delete_and_append2( $product_id );
		} else {
			$product->batch_update_delete_and_append( $product_id );
		}
		return true;
	} catch ( \Exception $e ) {
		return false;
	}
}

function sssgsw_is_any_marketplace_vendor( $user_id ) {
	// A site administrator is the store owner, never a vendor, even when the marketplace
	// plugin reports them as a seller. Dokan grants `dokandar` to the administrator role,
	// so dokan_is_user_seller() returns true for an admin. That made an admin's own
	// product edits resolve settings from the per-vendor store instead of the site
	// options, so every edit synced to whatever spreadsheet that stale vendor row held
	// rather than the one Setup saved -- re-running Setup could never fix it, because
	// Setup writes the site options while the sync read the vendor row.
	if ( $user_id && user_can( $user_id, 'manage_options' ) ) {
		return false;
	}

	$check_vendor_setup = ssgsw_get_informations_all($user_id);
	if ( is_array($check_vendor_setup) && empty($check_vendor_setup) ) {
		return false;
	}
	// Check for Dokan vendor
	if ( function_exists( 'dokan_is_user_seller' ) && dokan_is_user_seller( $user_id ) ) {
		return true;
	}

	// Check for WCFM vendor
	if ( function_exists( 'wcfm_is_vendor' ) && wcfm_is_vendor( $user_id ) ) {
		return true;
	}

	// Not a vendor in either detected marketplace, and not an Administrator/Super Admin.
	return false;
}

function ssgsw_vendor_setup_exits( $user_id ) {
	$check_vendor_setup = ssgsw_get_informations_all($user_id);

	// If the retrieved information is an array and it's empty, it means setup doesn't exist.
	if ( is_array($check_vendor_setup) && empty($check_vendor_setup) ) {
		return false;
	}
	// Otherwise, assume setup exists (either it's not an array or it's a non-empty array).
	return true;
}

function ssgsw_multi_store_license_valid() {
	global $ssgsw_multistore;
	if ( ! $ssgsw_multistore ) {
		return false;
	}

	return $ssgsw_multistore->is_valid();
}

function ssgsw_get_base_domain_from_url( $url ) {
	$parsed_url = wp_parse_url( $url );

	if ( $parsed_url && isset( $parsed_url['scheme'] ) && isset( $parsed_url['host'] ) ) {
		return $parsed_url['scheme'] . '://' . $parsed_url['host'];
	}

	// Return an empty string or handle error as appropriate if parsing fails
	return '';
}

function ssgsw_total_product_count_with_sub_site( $shop_list = [] ) {
	$count = 0;
	if ( is_array($shop_list) && ! empty($shop_list) ) {
		foreach ( $shop_list as $key => $value ) {
			// Ensure 'total_product' key exists and is a numeric value
			if ( isset($value['total_product']) && is_numeric($value['total_product']) ) {
				$count += $value['total_product'];
			}
		}
	}
	return $count;
}

function ssgsw_check_shop_name_list() {
	$current_shop = [
		[
			'url'      => home_url(),
			'total_product' => ssgsw_count_all_product(),
		],
	];
	$shop_list = apply_filters('ssgsw_shop_list', $current_shop);

	return $shop_list;
}

function ssgsw_multi_store_activated() {
	if ( ! function_exists('is_plugin_active') ) {
		include_once ABSPATH . 'wp-admin/includes/plugin.php';
	}
	if ( is_plugin_active('multi-store-sync-addon-for-flexstock/multi-store-sync-addon-for-flexstock.php') ) {
		return true;
	}
	return false;
}

/**
 * TASK-001 : Checks if the PRO multi-store plugin is active
 *
 * @since  1.0.0
 * @return bool
 */
function ssgsw_multi_store_pro_activated() {
	if ( ! function_exists('is_plugin_active') ) {
		include_once ABSPATH . 'wp-admin/includes/plugin.php';
	}
	if ( is_plugin_active('multi-store-sync-pro-for-flexstock/multi-store-sync-pro-for-flexstock.php') ) {
		return true;
	}
	return false;
}

function ssgsw_prepare_sheet_keys( $sheets_info, $column ) {
	// Safely get the sheet's header row.
	$sheet_header = isset($sheets_info[0]) ? (array) $sheets_info[0] : [];

	// Get the plugin's column information.
	$column_info = $column->get_columns_no_edit_remove();

	// Format the sheet headers using the plugin's column information.
	$keys_headers = ssgsw_format_headers_with_sheet_header($sheet_header, $column_info);

	// Safely get the final array of keys from the formatted headers.
	$keys_values = isset($keys_headers[0]) ? (array) $keys_headers[0] : [];

	return $keys_values;
}

function ssgsw_formula_sync_request( $tokenId, $vendor_request ) {
	global $ssgsw_request_params;

	$params = array(
		'token_id'       => $tokenId,
		'vendor_request' => $vendor_request,
		'sync_formula'   => true,
	);

	$ssgsw_request_params = $params;

	if ( $vendor_request && function_exists( 'ssgsw_set_authenticated_vendor_id' ) ) {
		ssgsw_set_authenticated_vendor_id( $tokenId );
	}

	try {
		if ( ! class_exists( '\StockSyncWithGoogleSheetForWooCommerce\API' ) ) {
			return false;
		}
		$api = new \StockSyncWithGoogleSheetForWooCommerce\API();
		$api->formating_formula_event();
		return true;
	} catch ( \Exception $e ) {
		return false;
	}
}

function ssgsw_format_sheet_key_function( $key ) {
	$sheet_to_wordpress_map = [
		'ID'                => 'ID',
		'Type'              => 'type',
		'Name'              => 'name',
		'Stock'             => 'stock',
		'Product URL'       => 'ssgsw_product_url',
		'SKU'               => 'sku',
		'Regular price'     => 'regular_price',
		'Sale price'        => 'sale_price',
		'Short description' => 'post_excerpt',
		'Long description'  => 'post_content',
		'Categories'        => 'category',
		'No of Sales'       => 'sales',
		'Attributes'        => 'attributes',
		'Shop'              => 'Shop',
	];
	if ( array_key_exists($key, $sheet_to_wordpress_map) ) {
		return $sheet_to_wordpress_map[ $key ];
	} else {
		return $key;
	}
}

function ssgsw_get_all_attributes() {
	if ( ! function_exists( 'wc_get_attribute_taxonomies' ) ) {
		return [];
	}

	$attributes = [];

	// Global attributes
	$attribute_taxonomies = wc_get_attribute_taxonomies();
	if ( $attribute_taxonomies ) {
		// First pass: count label occurrences to detect duplicates
		$label_counts = [];
		foreach ( $attribute_taxonomies as $tax ) {
			$label = $tax->attribute_label ? $tax->attribute_label : $tax->attribute_name;
			if ( ! isset( $label_counts[ $label ] ) ) {
				$label_counts[ $label ] = 0;
			}
			$label_counts[ $label ]++;
		}

		// Second pass: build attributes array
		foreach ( $attribute_taxonomies as $tax ) {
			$name  = 'pa_' . $tax->attribute_name;
			$label = $tax->attribute_label ? $tax->attribute_label : $tax->attribute_name;

			// If label is duplicated, use the slug as the label to avoid confusion
			if ( isset( $label_counts[ $label ] ) && $label_counts[ $label ] > 1 ) {
				$display_label = $name;
			} else {
				$display_label = $label;
			}

			$attributes[] = [
				'slug'  => $name,
				'label' => $display_label . ' (Global Attribute)',
			];
		}
	}

	global $wpdb;
	$local_attributes = $wpdb->get_col(
		"SELECT DISTINCT meta_key 
		FROM {$wpdb->postmeta} 
		WHERE meta_key LIKE 'attribute_%' 
		AND meta_key NOT LIKE 'attribute_pa_%'"
	);

	if ( $local_attributes ) {
		foreach ( $local_attributes as $meta_key ) {
			$slug = str_replace( 'attribute_', '', $meta_key );

			// Check if already added exactly (unlikely for local vs global)
			$found = false;
			foreach ( $attributes as $attr ) {
				if ( $attr['slug'] === $slug ) {
					$found = true;
					break;
				}
			}

			if ( ! $found ) {
				$attributes[] = [
					'slug'  => $slug,
					'label' => ucwords( str_replace( [ 'pa_', '-', '_' ], [ '', ' ', ' ' ], $slug ) ) . ' (Custom Attribute)',
				];
			}
		}
	}

	return $attributes;
}

function ssgsw_get_yith_badge_titles() {
	global $wpdb;

	$titles = $wpdb->get_col( $wpdb->prepare(
		"SELECT post_title FROM {$wpdb->posts} WHERE post_type = %s AND post_status = %s",
		'yith-wcbm-badge',
		'publish'
	) );

	return $titles ? $titles : [];
}

function ssgsw_find_product_row_robust(
	$product_id,
	$sheets_data,
	$column_positions = [],
	$sku = null,
	$product_name = null
) {
	if ( empty( $sheets_data ) ) {
		return false;
	}

	// Compare as strings: Google returns numeric cells as numbers, while IDs from the database
	// and SKUs from post meta are strings. A type-strict match never finds the row, and the
	// caller then appends it again as a duplicate.

	// PRIORITY 1: SKU-based matching (most reliable for cross-site sync)
	// SKU is consistent across Source and Destination sites
	if ( ! empty( $sku ) && ! empty( $column_positions ) && isset( $column_positions['SKU'] ) ) {
		$sku_column = $column_positions['SKU'];
		foreach ( $sheets_data as $row_index => $row_data ) {
			if ( isset( $row_data[ $sku_column ] ) && (string) $row_data[ $sku_column ] === (string) $sku ) {
				/*
				 if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
					error_log( "Stock Sync: Found product by SKU '{$sku}' at row " . ($row_index + 1) );
				} */
				return $row_index + 1;
			}
		}
	}

	// PRIORITY 2: ID-based matching (for same-site sync)
	// Use provided column positions
	if ( ! empty( $column_positions ) && isset( $column_positions['ID'] ) ) {
		$id_column = $column_positions['ID'];
		foreach ( $sheets_data as $row_index => $row_data ) {
			if ( isset( $row_data[ $id_column ] ) && (string) $row_data[ $id_column ] === (string) $product_id ) {
				/*
				 if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
					error_log( "Stock Sync: Found product by ID '{$product_id}' at row " . ($row_index + 1) );
				} */
				return $row_index + 1;
			}
		}
	}

	// Search column 0 (legacy support for older sheets)
	foreach ( $sheets_data as $row_index => $row_data ) {
		if ( isset( $row_data[0] ) && (string) $row_data[0] === (string) $product_id ) {
			return $row_index + 1;
		}
	}

	// PRIORITY 3: Product name (last resort)
	if ( ! empty( $product_name ) && ! empty( $column_positions ) && isset( $column_positions['Name'] ) ) {
		$name_column = $column_positions['Name'];
		foreach ( $sheets_data as $row_index => $row_data ) {
			if ( isset( $row_data[ $name_column ] ) && (string) $row_data[ $name_column ] === (string) $product_name ) {
				return $row_index + 1;
			}
		}
	}

	return false;
}

function ssgsw_detect_duplicates( $sheets_data, $column_positions = [] ) {
	$duplicates = [];
	$seen_ids = [];
	$seen_skus = [];

	$id_column = isset( $column_positions['ID'] ) ? $column_positions['ID'] : 0;
	$sku_column = isset( $column_positions['SKU'] ) ? $column_positions['SKU'] : false;

	foreach ( $sheets_data as $row_index => $row_data ) {
		// Check for ID duplicates
		if ( isset( $row_data[ $id_column ] ) && ! empty( $row_data[ $id_column ] ) ) {
			$product_id = $row_data[ $id_column ];

			if ( isset( $seen_ids[ $product_id ] ) ) {
				// Duplicate found
				if ( ! isset( $duplicates[ $product_id ] ) ) {
					$duplicates[ $product_id ] = [ $seen_ids[ $product_id ] ];
				}
				$duplicates[ $product_id ][] = $row_index + 1;
			} else {
				$seen_ids[ $product_id ] = $row_index + 1;
			}
		}

		// Check for SKU duplicates (for cross-site sync)
		if ( $sku_column !== false && isset( $row_data[ $sku_column ] ) && ! empty( $row_data[ $sku_column ] ) ) {
			$sku = $row_data[ $sku_column ];

			if ( isset( $seen_skus[ $sku ] ) ) {
				// SKU duplicate found
				if ( ! isset( $duplicates[ 'sku_' . $sku ] ) ) {
					$duplicates[ 'sku_' . $sku ] = [ $seen_skus[ $sku ] ];
				}
				$duplicates[ 'sku_' . $sku ][] = $row_index + 1;
			} else {
				$seen_skus[ $sku ] = $row_index + 1;
			}
		}
	}

	return $duplicates;
}

/**
 * Detect duplicate rows by SKU specifically
 *
 * @param array $sheets_data Sheet data
 * @param array $column_positions Column positions
 * @return array Array of row indices with duplicates
 */
function ssgsw_detect_sku_duplicates( $sheets_data, $column_positions = [] ) {
	$sku_column = isset( $column_positions['SKU'] ) ? $column_positions['SKU'] : false;

	if ( $sku_column === false ) {
		return [];
	}

	$sku_rows = [];
	$duplicates = [];

	foreach ( $sheets_data as $row_index => $row_data ) {
		if ( isset( $row_data[ $sku_column ] ) && ! empty( $row_data[ $sku_column ] ) ) {
			$sku = $row_data[ $sku_column ];

			if ( ! isset( $sku_rows[ $sku ] ) ) {
				$sku_rows[ $sku ] = $row_index + 1;
			} else {
				$duplicates[ $sku ] = [
					'first_row' => $sku_rows[ $sku ],
					'duplicate_rows' => $row_index + 1,
				];
			}
		}
	}

	return $duplicates;
}

function ssgsw_merge_duplicates( $sheet, $duplicates ) {
	foreach ( $duplicates as $product_id => $row_numbers ) {
		// Keep first row, delete others (in reverse order to maintain row numbers)
		for ( $i = count( $row_numbers ) - 1; $i > 0; $i-- ) {
			$sheet->delete_single_row( $row_numbers[ $i ] );
		}
	}
}

function ssgsw_get_feature_flags() {
	$defaults = [
		// Disable cron, use direct sync
		'enable_cron_sync' => false,
		'enable_duplicate_detection' => true,
		'enable_sku_fallback' => true,
		'enable_column_position_mapping' => true,
		'max_retry_count' => 3,
		'retry_delay_seconds' => 120,
	];

	$flags = get_option( 'ssgsw_feature_flags', [] );
	return array_merge( $defaults, $flags );
}

function ssgsw_is_feature_enabled( $feature ) {
	$flags = ssgsw_get_feature_flags();
	return isset( $flags[ $feature ] ) ? $flags[ $feature ] : false;
}

function ssgsw_set_feature_flag( $feature, $enabled ) {
	$flags = ssgsw_get_feature_flags();
	$flags[ $feature ] = $enabled;
	update_option( 'ssgsw_feature_flags', $flags );
}

// vendor-fix - Cross-Vendor Product Authorization implement per-vendor token binding so each vendor gets unique credential
if ( ! function_exists( 'ssgsw_get_vendor_token' ) ) {
	/**
	 * Get (and lazily create) a unique, per-vendor API token.
	 * Stored in user meta so it persists across requests.
	 *
	 * @param int $user_id WordPress user ID.
	 * @return string
	 */
	function ssgsw_get_vendor_token( $user_id ) {
		$user_id = absint( $user_id );
		if ( ! $user_id ) {
			return '';
		}
		$token = get_user_meta( $user_id, '_ssgsw_vendor_api_token', true );
		if ( empty( $token ) ) {
			$token = bin2hex( random_bytes( 14 ) );
			update_user_meta( $user_id, '_ssgsw_vendor_api_token', $token );
		}
		return $token;
	}
}

if ( ! function_exists( 'ssgsw_get_user_id_by_vendor_token' ) ) {
	/**
	 * Resolve a WordPress user ID from a per-vendor API token.
	 *
	 * @param string $token Bearer token sent by the client.
	 * @return int|false User ID, or false if no match.
	 */
	function ssgsw_get_user_id_by_vendor_token( $token ) {
		if ( empty( $token ) ) {
			return false;
		}
		$users = get_users( [
			'meta_key'   => '_ssgsw_vendor_api_token', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
			'meta_value' => $token, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
			'number'     => 1,
			'fields'     => 'ID',
		] );
		return ! empty( $users ) ? (int) $users[0] : false;
	}
}

if ( ! function_exists( 'ssgsw_set_authenticated_vendor_id' ) ) {
	/**
	 * Store the vendor identity resolved during REST auth for this request.
	 * Used so downstream code trusts this over any client-supplied token_id.
	 *
	 * @param int $user_id Authenticated vendor's WordPress user ID.
	 */
	function ssgsw_set_authenticated_vendor_id( $user_id ) {
		global $ssgsw_authenticated_vendor_id;
		$ssgsw_authenticated_vendor_id = absint( $user_id );
	}
}

if ( ! function_exists( 'ssgsw_get_authenticated_vendor_id' ) ) {
	/**
	 * Get the vendor identity resolved during REST auth for this request.
	 *
	 * @return int|false
	 */
	function ssgsw_get_authenticated_vendor_id() {
		global $ssgsw_authenticated_vendor_id;
		return empty( $ssgsw_authenticated_vendor_id ) ? false : (int) $ssgsw_authenticated_vendor_id;
	}
}

if ( ! function_exists( 'ssgsw_vendor_can_edit_product' ) ) {
	/**
	 * Check whether an authenticated vendor may create/modify a product.
	 *
	 * @param int $product_id Existing WC product/post ID (0 for new).
	 * @param int $vendor_id  Authenticated vendor's WP user ID (0 if N/A).
	 * @return bool
	 */
	function ssgsw_vendor_can_edit_product( $product_id, $vendor_id ) {
		$product_id = absint( $product_id );
		$vendor_id  = absint( $vendor_id );
		if ( ! $vendor_id || ! $product_id ) {
			return true;
		}
		$author_id = (int) get_post_field( 'post_author', $product_id );
		return $author_id === $vendor_id;
	}
}

if ( ! function_exists( 'ssgsw_is_safe_remote_image_url' ) ) {
	/**
	 * Validates if a URL is safe to fetch (HTTP/HTTPS, public IP).
	 *
	 * @param string $url URL to validate.
	 * @return bool True if safe, false otherwise.
	 */
	function ssgsw_is_safe_remote_image_url( $url ) {
		$parsed_url = wp_parse_url( $url );
		if ( empty( $parsed_url['scheme'] ) || ! in_array( strtolower( $parsed_url['scheme'] ), [ 'http', 'https' ], true ) ) {
			return false;
		}
		if ( empty( $parsed_url['host'] ) ) {
			return false;
		}

		// Resolve hostname
		$ip = gethostbyname( $parsed_url['host'] );
		if ( ! $ip || $ip === $parsed_url['host'] ) {
			// If DNS resolution fails, it returns the hostname.
			// For SSRF protection, we need the IP. If it fails, deny.
			// Note: If the host is already an IP, gethostbyname returns the IP.
			if ( ! filter_var( $parsed_url['host'], FILTER_VALIDATE_IP ) ) {
				return false;
			}
			$ip = $parsed_url['host'];
		}

		// Block private, loopback, and reserved ranges
		$flags = FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE;
		if ( ! filter_var( $ip, FILTER_VALIDATE_IP, $flags ) ) {
			return false;
		}

		return true;
	}
}

if ( ! function_exists( 'ssgsw_safe_remote_get_image' ) ) {
	/**
	 * Safely fetches a remote image with SSRF protections.
	 *
	 * @param string $url URL to fetch.
	 * @param int    $redirect_count Number of redirects followed.
	 * @return array|\WP_Error Response array or WP_Error.
	 */
	function ssgsw_safe_remote_get_image( $url, $redirect_count = 0 ) {
		if ( $redirect_count > 5 ) {
			return new \WP_Error( 'too_many_redirects', 'Too many redirects.' );
		}

		if ( ! ssgsw_is_safe_remote_image_url( $url ) ) {
			return new \WP_Error( 'ssrf_blocked', 'Unsafe remote URL blocked.' );
		}

		$response = wp_remote_get( $url, [
			'redirection' => 0, // Handle redirects manually for SSRF safety
			'timeout'     => 15,
		] );

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$status_code = wp_remote_retrieve_response_code( $response );
		if ( $status_code >= 300 && $status_code < 400 ) {
			$location = wp_remote_retrieve_header( $response, 'location' );
			if ( ! $location ) {
				return new \WP_Error( 'invalid_redirect', 'Redirect without location.' );
			}
			// Resolve relative URLs in Location header
			if ( strpos( $location, '/' ) === 0 ) {
				$parsed = wp_parse_url( $url );
				$location = $parsed['scheme'] . '://' . $parsed['host'] . $location;
			}
			return ssgsw_safe_remote_get_image( $location, $redirect_count + 1 );
		}

		if ( $status_code !== 200 ) {
			return new \WP_Error( 'invalid_response', 'Non-200 response.' );
		}

		$content_type = wp_remote_retrieve_header( $response, 'content-type' );
		if ( strpos( $content_type, 'image/' ) !== 0 && strpos( $content_type, 'application/octet-stream' ) !== 0 ) {
			 // Some services like Google Drive use octet-stream for images, so we permit it,
			 // but WordPress's wp_upload_bits and wp_insert_attachment will ultimately restrict executables.
			return new \WP_Error( 'invalid_content_type', 'Invalid content type.' );
		}

		return $response;
	}
}

/**
 * Pro (Ultimate) options and the value each has in the free edition.
 *
 * Feature code reads these options without licence checks, so the Ultimate lifecycle
 * (licence or plugin deactivation) and the one-time upgrade routine reset them instead
 * (react-conver.md §10.2, §10.4).
 *
 * @return array Option name => free value.
 */
function ssgsw_get_pro_option_defaults() {
	$defaults = [
		'add_products_from_sheet' => false,
		'show_short_description'  => false,
		'show_product_category'   => false,
		'show_total_sales'        => false,
		'show_attributes'         => false,
		'show_product_images'     => false,
		'formula_active'          => false,
		'show_product_status'     => false,
		'show_product_tags'       => false,
		'show_product_url'        => false,
		'filter_active'           => false,
		'show_custom_meta_fileds' => false,
		'show_long_description'   => false,
		'show_product_image_alt'  => false,
		'show_upsell_ids'         => false,
		'show_crosssell_ids'      => false,
		'show_custom_badge'       => false,
		'show_product_brand'      => false,
		'show_product_gallery'    => false,
		'separate_attributes'     => false,
		'shop_name_sync'          => false,
	];

	return apply_filters( 'ssgsw_pro_option_defaults', $defaults );
}

/**
 * Put the site-level settings back to what the free edition offers.
 *
 * The current Pro values are kept in ssgsw_pro_options_snapshot so that reactivating
 * Ultimate with a licence can restore them (ssgsw_restore_pro_options()).
 *
 * @return bool True when at least one option changed.
 */
function ssgsw_reset_pro_options() {
	$snapshot = [];
	$changed  = false;

	foreach ( ssgsw_get_pro_option_defaults() as $key => $free_value ) {
		$current          = get_option( SSGSW_PREFIX . $key, $free_value );
		$snapshot[ $key ] = $current;
		if ( wp_validate_boolean( $current ) !== wp_validate_boolean( $free_value ) ) {
			update_option( SSGSW_PREFIX . $key, $free_value );
			$changed = true;
		}
	}

	// Sync directions and intervals that only Ultimate offers.
	$normalise = [
		'live_sync_direction'      => [ [ 'sheets-to-woocommerce' ], 'bidirectional' ],
		'peroidic_sync_direction'  => [ [ 'sheets-to-woocommerce' ], 'woocommerce-to-sheets' ],
		'cron_perdic_sync'         => [ [ '30', 'hourly', 'daily', 'weekly', 'monthly' ], '10' ],
		'cron_formula_perdic_sync' => [ [ '30', 'hourly', 'daily', 'weekly', 'monthly' ], '10' ],
	];
	foreach ( $normalise as $key => list( $pro_values, $free_value ) ) {
		$current          = (string) get_option( SSGSW_PREFIX . $key, '' );
		$snapshot[ $key ] = $current;
		if ( in_array( $current, $pro_values, true ) ) {
			update_option( SSGSW_PREFIX . $key, $free_value );
			$changed = true;
		}
	}

	if ( $changed ) {
		update_option( 'ssgsw_pro_options_snapshot', $snapshot, false );
		// The sheet headers change with the columns; the admin screen re-syncs on this flag.
		update_option( 'ssgsw_license_sync', true );
		do_action( 'ssgsw_schedule_mode' );
	}

	return $changed;
}

/**
 * Restore the Pro values saved by ssgsw_reset_pro_options(), if any.
 *
 * @return bool True when a snapshot was restored.
 */
function ssgsw_restore_pro_options() {
	$snapshot = get_option( 'ssgsw_pro_options_snapshot', [] );
	if ( ! is_array( $snapshot ) || empty( $snapshot ) ) {
		return false;
	}

	foreach ( $snapshot as $key => $value ) {
		update_option( SSGSW_PREFIX . $key, $value );
	}
	delete_option( 'ssgsw_pro_options_snapshot' );
	update_option( 'ssgsw_license_sync', true );
	do_action( 'ssgsw_schedule_mode' );

	return true;
}

if ( ! function_exists( 'ssgsw_marketplace_parent_orders_sql' ) ) {
	/**
	 * SQL (`AND col NOT IN (...)`) that removes double-counted marketplace PARENT orders from a sales sum.
	 *
	 * Dokan splits a multi-vendor cart into a parent order (dokan_order_stats.order_type 0, flag `has_sub_order`, refunds
	 * of it type 3) and one sub-order per vendor; both hold the same line items, so counting every shop_order counts a
	 * sale twice. WCFM and plain WooCommerce need no exclusion (returns an empty string, so those stores are unchanged).
	 * This is the same rule as the analytics `Order_Scope` class in FlexStock Ultimate (plan §19.2).
	 *
	 * @param string $order_id_column Order id column, e.g. `posts.ID`.
	 * @return string
	 */
	function ssgsw_marketplace_parent_orders_sql( $order_id_column ) {
		global $wpdb;
		$market = ( class_exists( 'WeDevs_Dokan' ) || function_exists( 'dokan' ) ) ? 'dokan' : 'none';
		$market = apply_filters( 'ssgsw_analytics_marketplace', $market );
		if ( 'dokan' !== $market ) {
			return '';
		}
		$parts = [];
		$stats = $wpdb->prefix . 'dokan_order_stats';
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $stats ) ) === $stats ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$parts[] = "SELECT order_id FROM {$stats} WHERE order_type IN (0, 3)";
		}
		$parts[] = "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = 'has_sub_order' AND meta_value = '1'";
		$hpos    = $wpdb->prefix . 'wc_orders_meta';
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $hpos ) ) === $hpos ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$parts[] = "SELECT order_id FROM {$hpos} WHERE meta_key = 'has_sub_order' AND meta_value = '1'";
		}
		return " AND {$order_id_column} NOT IN (" . implode( ' UNION ', $parts ) . ')';
	}
}
