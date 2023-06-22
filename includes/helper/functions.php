<?php
/**
 * Non-object helpers functions.
 *
 * @package StockSyncWithGoogleSheetForWooCommerce
 * @since 1.2.2
 */

// Exit if accessed directly.
defined('ABSPATH') || exit;

/**
 * Get an option from the options table
 */
if ( ! function_exists('ssgsw_get_option') ) {
	/**
	 * Get an option from the options table
	 *
	 * @param string $option_name The option name.
	 * @param mixed  $default     The default value.
	 * @return mixed
	 */
	function ssgsw_get_option( $option_name, $default = null ) {
		$value = get_option(SSGSW_PREFIX . $option_name);

		if ( ! $value ) {
			return $default;
		}

		return apply_filters( 'ssgsw_get_' . $option_name, $value );
	}
}

/**
 * Update an option in the options table
 */
if ( ! function_exists('ssgsw_update_option') ) {
	/**
	 * Update an option in the options table
	 *
	 * @param string $option_name The option name.
	 * @param mixed  $value       The value.
	 * @return bool
	 */
	function ssgsw_update_option( $option_name, $value ) {

		$value = apply_filters( 'ssgsw_update_' . $option_name, $value );

		do_action( 'ssgsw_before_update_' . $option_name, $value );

		$updated = update_option(SSGSW_PREFIX . $option_name, $value);

		if ( $updated ) {
			do_action( 'ssgsw_updated_' . $option_name, $value );
		}

		return $updated;
	}
}


/**
 * Get the app instance
 */
if ( ! function_exists('ssgsw') ) {
	/**
	 * Get the app instance
	 *
	 * @return \StockSyncWithGoogleSheetForWooCommerce\App
	 */
	function ssgsw() {
		return new \StockSyncWithGoogleSheetForWooCommerce\App();
	}
}

/**
 * Get all custom meta fields data
 *
 * @return array
 */
if ( ! function_exists('ssgsw_get_product_custom_fields') ) {
	function ssgsw_get_product_custom_fields() {
		global $wpdb;

		// Replace 'wp_posts' with your actual posts table name if it's different.
		$postmeta_table = $wpdb->prefix . 'postmeta';
	
		// Replace 'product' with your actual post type for products.
		$post_type = 'product';
	
		$query = $wpdb->prepare("
			SELECT DISTINCT meta_key, meta_value
			FROM $postmeta_table
			INNER JOIN $wpdb->posts ON $wpdb->posts.ID = $postmeta_table.post_id
			WHERE $wpdb->posts.post_type = %s
			AND $postmeta_table.meta_key NOT LIKE '\_%'
		", $post_type);
	
		$results = $wpdb->get_results($query);
	
		$custom_fields = array();
	
		foreach ($results as $result) {
			$custom_fields[$result->meta_key] = $result->meta_value;
		}
		
		$valueToRemove = 'total_sales';
		unset($custom_fields[$valueToRemove]);
		
		return $custom_fields;
	}
}
/**
 * Save meta fields value
 *
 * @return void
 */
function ssgsw_meta_field_value_save($id, $meta_key, $value ) {
	if ( function_exists('get_field') ) {
		$field_object = acf_get_field($meta_key);
		if (is_array($field_object) && !empty($field_object)) {
			if ( array_key_exists( 'choices', $field_object ) ) {
				$choices = $field_object['choices'];
				if ( array_key_exists( $value, $choices ) ) {
					update_post_meta($id, $meta_key, $value );
				}
			} else {
				update_post_meta($id, $meta_key, $value );
			}
		} else {
			update_post_meta($id, $meta_key, $value );
		}
	} else {
		update_post_meta($id, $meta_key, $value );
	}
}

/**
 * Function Check file type
 *
 * @return string
 */
function check_ssgsw_file_type($meta_key) {
	$all_acf_type = ssgsw_all_type_field_in_acf();
	if ( function_exists('get_field') ) {
		$field_object = acf_get_field($meta_key);
		if ( is_array($field_object) && !empty($field_object)) {
			if ( array_key_exists('type',$field_object ) ) {
				if ( 'select' == $field_object['type'] ) {
					if ( 1 == $field_object['multiple'] ) {
						return 'not_suported';
					}
				} else if ( in_array( $field_object['type'], $all_acf_type ) ) {
					return 'not_suported';
				}
			}
		} 
	}
	return 'suported';
}


/**
 * sql reserved keyword check
 *
 * @return string
 */
function ssgsw_reserved_keyword( $key ) {
	$reservedKeywords = array(
		'ADD', 'ALL', 'ALTER', 'AND', 'AS', 'ASC', 'BETWEEN', 'BY', 'CHAR', 'CHECK', 'COLUMN', 'CONNECT', 'CREATE', 'CURRENT', 'DECIMAL', 'DEFAULT',
		'DELETE', 'DESC', 'DISTINCT', 'DROP', 'ELSE', 'EXCLUSIVE', 'EXISTS', 'FILE',
		'FLOAT', 'FOR', 'FROM', 'GRANT', 'GROUP', 'HAVING', 'IDENTIFIED', 'IMMEDIATE',
		'IN', 'INCREMENT', 'INDEX', 'INITIAL', 'INSERT', 'INTEGER', 'INTERSECT',
		'INTO', 'IS', 'JOIN', 'LIKE', 'LOCK', 'LONG', 'MAXEXTENTS', 'MINUS', 'MLSLABEL',
		'MODE', 'MODIFY', 'NOAUDIT', 'NOCOMPRESS', 'NOT', 'NOWAIT', 'NULL', 'NUMBER',
		'OF', 'OFFLINE', 'ON', 'ONLINE', 'OPTION', 'OR', 'ORDER', 'PCTFREE', 'PRIOR',
		'PRIVILEGES', 'PUBLIC', 'RAW', 'RENAME', 'RESOURCE', 'REVOKE', 'ROW', 'ROWID',
		'ROWNUM', 'ROWS', 'SELECT', 'SESSION', 'SET', 'SMALLINT',
		'START', 'SYNONYM', 'SYSDATE', 'TABLE', 'THEN', 'TO', 'TRIGGER',
		'UID', 'UNION', 'UNIQUE', 'UPDATE', 'USER', 'VALIDATE', 'VALUES', 'VARCHAR', 'VIEW', 'WHENEVER', 'WHERE', 'WITH','RANGE','LIMIT','GROUP BY','ORDER BY','WHERE','FROM'
	);
	$valueLower = strtolower($key);
	$keywordsLower = array_map('strtolower', $reservedKeywords);
	if ( in_array( $valueLower, $keywordsLower ) ) {
		return 'yes';	
	} else {
		return 'no';
	}
}
/**
 * collection of all type fields in acf.
 *
 * @return array
 */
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
		'button_group',
		'link'
	);
	return $field_types;
}

/**
 * Check if license is activated and valid.
 *
 * @return bool
 */
 function osgsw_is_license_valid() {
	global $ssgsw_license;

	if ( ! $ssgsw_license ) {
		return false;
	}

	return $ssgsw_license->is_valid();
}