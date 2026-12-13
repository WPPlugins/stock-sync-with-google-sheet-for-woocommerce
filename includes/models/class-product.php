<?php
/**
 * Product Model for FlexStock.
 *
 * @package StockSyncWithGoogleSheetForWooCommerce
 * @since 1.0.0
 */
// Namespace.
namespace StockSyncWithGoogleSheetForWooCommerce;

use Error;

use function Avifinfo\read;

// Exit if accessed directly.
defined('ABSPATH') || exit;

if ( ! class_exists('\StockSyncWithGoogleSheetForWooCommerce\Product') ) {

	/**
	 * Product Model for FlexStock.
	 *
	 * @package StockSyncWithGoogleSheetForWooCommerce
	 * @since 1.0.0
	 */
	class Product extends Base {

		/**
		 * Utilities Trait to use in all classes globally.
		 */
		use Utilities;

		/**
		 * Get raw data from database.
		 *
		 * @param array $ids Product ids.
		 * @return mixed
		 */
		public function get_raw_data( ?array $ids = null, $offset = 0, $batch_size = 0, array $product_type = [ 'product', 'product_variation' ], $status_active = true ) {

			global $wpdb;
			$quoted_product_types = array_map(function ( $type ) {
				return "'" . esc_sql($type) . "'";
			}, $product_type);

			$column = new Column();

			$fields = $column->get_queryable_fields();

			$main_table = $wpdb->prefix . 'posts';

			$query  = 'SELECT ';
			$query .= implode(', ', array_map(function ( $field ) use ( $main_table ) {
				return "$main_table.$field";
			}, $fields));

			// From post meta table
			$post_meta_table = $wpdb->prefix . 'postmeta';
			$atum_table = $wpdb->prefix . 'atum_product_data';
			$meta_fields     = $column->get_queryable_metas();

			if ( $meta_fields && count($meta_fields) > 0 ) {
				$query .= ', ';

				$meta_query = [];

				foreach ( $meta_fields as $meta_field_key => $meta_field ) {
					$meta_field_key_name = str_replace([ ' ', ',', '.', '?' ], '_', $meta_field_key);
					$escaped_meta_field_key = $wpdb->prepare('%s', $meta_field_key);
					$check_atum_exists = ssgsw_check_atum_key_exits($meta_field_key_name);
					if ( $check_atum_exists ) {
						if ( ssgsw_is_atum_plugin_active() ) {
							$new_atum_key = ssgsw_find_atum_key_from_table($meta_field_key_name);
							if ( $new_atum_key ) {
								$meta_query[] = "(SELECT {$atum_table}.{$new_atum_key} FROM $atum_table WHERE $atum_table.product_id = $main_table.ID LIMIT 1) as `$meta_field_key_name`";
							} else {
								$meta_query[] = "(SELECT {$post_meta_table}.meta_value FROM $post_meta_table WHERE $post_meta_table.post_id = $main_table.ID AND $post_meta_table.meta_key = $escaped_meta_field_key LIMIT 1) as `$meta_field_key_name`";
							}
						} else {
							$meta_query[] = "(SELECT {$post_meta_table}.meta_value FROM $post_meta_table WHERE $post_meta_table.post_id = $main_table.ID AND $post_meta_table.meta_key = $escaped_meta_field_key LIMIT 1) as `$meta_field_key_name`";
						}
					} else {
						if ( 'product_image' === $meta_field_key ) {
							$file_key = '_wp_attached_file';
							$thubnail_key = '_thumbnail_id';
							$meta_query[] = "(
								SELECT pms.meta_value
								FROM {$post_meta_table} ims
								LEFT JOIN {$post_meta_table} pms ON ims.meta_value = pms.post_id AND pms.meta_key = '{$file_key}'
								WHERE ims.post_id = {$main_table}.ID
								AND ims.meta_key = '{$thubnail_key}'
								LIMIT 1
							) AS `$meta_field_key_name`";
						} elseif ( 'product_image_alt' === $meta_field_key ) {
							$thubnail_key = '_thumbnail_id';
							$alt_key = '_wp_attachment_image_alt';
							$meta_query[] = "(
								SELECT pms.meta_value
								FROM {$post_meta_table} ims
								LEFT JOIN {$post_meta_table} pms ON ims.meta_value = pms.post_id AND pms.meta_key = '{$alt_key}'
								WHERE ims.post_id = {$main_table}.ID
								AND ims.meta_key = '{$thubnail_key}'
								LIMIT 1
							) AS `$meta_field_key_name`";
						} else {
							$meta_query[] = "(SELECT {$post_meta_table}.meta_value FROM $post_meta_table WHERE $post_meta_table.post_id = $main_table.ID AND $post_meta_table.meta_key = $escaped_meta_field_key LIMIT 1) as `$meta_field_key_name`";
						}
					}
				}
				$attribute_keys = ssgsw_get_product_attribute_keys();
				if ( is_array($attribute_keys) && ! empty($attribute_keys) ) {
					foreach ( $attribute_keys as $attribute_key ) {
						$escaped_meta_key = $wpdb->prepare('%s', $attribute_key->meta_key);
						$meta_query[] = "(SELECT {$post_meta_table}.meta_value FROM {$post_meta_table} WHERE {$post_meta_table}.post_id = {$main_table}.ID AND {$post_meta_table}.meta_key = $escaped_meta_key LIMIT 1) AS $escaped_meta_key";
					}
				}

				$query .= implode(', ', $meta_query);
			}

			// From taxonomy table
			$taxonomy_fields = $column->get_queryable_taxonomies();

			if ( $taxonomy_fields && count($taxonomy_fields) > 0 ) {
				$query .= ', ';
				$query .= implode(', ', array_map(function ( $field ) use ( $main_table, $wpdb ) {
					return "(SELECT GROUP_CONCAT(CONCAT_WS(':' , t.term_id, t.name)) FROM $wpdb->term_relationships tr INNER JOIN $wpdb->term_taxonomy tt ON tr.term_taxonomy_id = tt.term_taxonomy_id INNER JOIN $wpdb->terms t ON t.term_id = tt.term_id WHERE tr.object_id = $main_table.ID AND tt.taxonomy = '$field' LIMIT 1)  as $field";
				}, $taxonomy_fields));

			}

			$relations = $column->get_queryable_relations();

			// order lookup.
			$status = apply_filters( 'ssgswc_wc_order_product_lookup_status', [ 'wc-completed', 'wc-processing', 'wc-hold', 'wc-refunded' ] );
			// Marketplaces (Dokan) keep a parent order plus one sub-order per vendor with the same line items: count each sale once.
			$dokan_parents_hpos  = function_exists( 'ssgsw_marketplace_parent_orders_sql' ) ? ssgsw_marketplace_parent_orders_sql( 'posts.id' ) : '';
			$dokan_parents_posts = function_exists( 'ssgsw_marketplace_parent_orders_sql' ) ? ssgsw_marketplace_parent_orders_sql( 'posts.ID' ) : '';

			$order_data_storage_option = get_option('woocommerce_custom_orders_table_enabled');
			if ( 'yes' === $order_data_storage_option ) {
				foreach ( $relations as $relation ) {
					switch ( $relation ) {
						case 'total_sales':
							$status = implode("','", $status);
							$query .= ", (SELECT SUM( order_item_meta__qty.meta_value ) FROM {$wpdb->prefix}woocommerce_order_itemmeta AS order_item_meta__qty
							INNER JOIN {$wpdb->prefix}woocommerce_order_items AS order_items ON order_items.order_item_id = order_item_meta__qty.order_item_id
							INNER JOIN {$wpdb->prefix}wc_orders AS posts ON posts.id = order_items.order_id
							WHERE posts.status IN ( '$status' ) AND posts.type = 'shop_order'{$dokan_parents_hpos} AND order_item_meta__qty.meta_key = '_qty' AND order_item_meta__qty.order_item_id = order_items.order_item_id AND order_items.order_item_type = 'line_item' AND order_items.order_item_id IN ( SELECT order_item_id FROM {$wpdb->prefix}woocommerce_order_itemmeta AS order_item_meta__product_id WHERE order_item_meta__product_id.meta_key IN ( '_product_id', '_variation_id' ) AND order_item_meta__product_id.meta_value = $main_table.ID ) ) AS total_sales";

							break;

						default:
							break;
					}
				}
			} else {
				foreach ( $relations as $relation ) {
					switch ( $relation ) {
						case 'total_sales':
							$status = implode("','", $status);
							$query .= ", (SELECT SUM( order_item_meta__qty.meta_value ) FROM {$wpdb->prefix}woocommerce_order_itemmeta AS order_item_meta__qty
							INNER JOIN {$wpdb->prefix}woocommerce_order_items AS order_items ON order_items.order_item_id = order_item_meta__qty.order_item_id
							INNER JOIN {$wpdb->prefix}posts AS posts ON posts.ID = order_items.order_id
							WHERE posts.post_status IN ( '$status' ) AND posts.post_type = 'shop_order'{$dokan_parents_posts} AND order_item_meta__qty.meta_key = '_qty' AND order_item_meta__qty.order_item_id = order_items.order_item_id AND order_items.order_item_type = 'line_item' AND order_items.order_item_id IN ( SELECT order_item_id FROM {$wpdb->prefix}woocommerce_order_itemmeta AS order_item_meta__product_id WHERE order_item_meta__product_id.meta_key IN ( '_product_id', '_variation_id' ) AND order_item_meta__product_id.meta_value = $main_table.ID ) ) AS total_sales";

							break;

						default:
							break;
					}
				}
			}

			$query .= " From $main_table";

			// Includes variations.
			$query .= " WHERE $main_table.post_type IN (" . implode(',', $quoted_product_types) . ')';

			if ( ssgsw_check_action_api() ) {
				$filter_information = ssgsw_get_external_filters();
			} else {
				$filter_information = ssgsw_formating_the_filter_value();
			}

			$product_type_information = isset($filter_information['post_type']) ? $filter_information['post_type'] : [];

			$status_information = isset($filter_information['post_status']) ? $filter_information['post_status'] : [];
			$product_category = isset($filter_information['category']) ? $filter_information['category'] : [];

			$product_name = isset($filter_information['product_name']) ? $filter_information['product_name'] : [];
			if ( isset($product_name) && ! empty($product_name) ) {
				// Handle "equals" and "not equals" conditions for product name
				$equals = isset($product_name['equals']) ? $product_name['equals'] : [];
				$not_equals = isset($product_name['not_equals']) ? $product_name['not_equals'] : [];

				// Filter by product name (equals) with partial matching
				if ( is_array($equals) && ! empty($equals) ) {
					$query .= ' AND (';
					$equals_conditions = [];
					foreach ( $equals as $equal ) {
						$equal = sanitize_text_field($equal); // Sanitize input for security
						$equals_conditions[] = $wpdb->prepare(
							"$main_table.post_title LIKE %s",
							'%' . $wpdb->esc_like($equal) . '%'
						);
					}
					$query .= implode(' OR ', $equals_conditions) . ')';
				}

				// Filter by product name (not equals) with partial matching
				if ( is_array($not_equals) && ! empty($not_equals) ) {
					$query .= ' AND (';
					$not_equals_conditions = [];
					foreach ( $not_equals as $not_equal ) {
						$not_equal = sanitize_text_field($not_equal); // Sanitize input for security
						$not_equals_conditions[] = $wpdb->prepare(
							"$main_table.post_title NOT LIKE %s",
							'%' . $wpdb->esc_like($not_equal) . '%'
						);
					}
					$query .= implode(' AND ', $not_equals_conditions) . ')';
				}
			}

			if ( is_array($status_information) && ! empty($status_information) ) {
				$status_equals = isset($status_information['equals']) ? $status_information['equals'] : [];
				$status_not_equals = isset($status_information['not_equals']) ? $status_information['not_equals'] : [];
				if ( is_array($status_equals) && ! empty($status_equals) ) {
					$status_equal = implode(',', array_fill(0, count($status_equals), '%s'));
					$query .= $wpdb->prepare(
						" AND $main_table.post_status IN ($status_equal)",
						...$status_equals
					);
				}
				if ( is_array($status_not_equals) && ! empty($status_not_equals) ) {
					$status_not_equal = implode(',', array_fill(0, count($status_not_equals), '%s'));
					$query .= $wpdb->prepare(
						" AND $main_table.post_status NOT IN ($status_not_equal)",
						...$status_not_equals
					);
				}
			}
			if ( ! empty($product_type_information) ) {
				$type_equals = isset($product_type_information['equals']) ? $product_type_information['equals'] : [];
				$type_not_equals = isset($product_type_information['not_equals']) ? $product_type_information['not_equals'] : [];
				if ( ! empty($type_equals) ) {
					$product_type_placeholders = implode(',', array_fill(0, count($type_equals), '%d'));
					$query .= $wpdb->prepare(
						" AND $main_table.ID IN (
							SELECT object_id FROM $wpdb->term_relationships 
							WHERE term_taxonomy_id IN ($product_type_placeholders)
						)",
						...$type_equals
					);
				}
				if ( ! empty($type_not_equals) ) {
					$product_type_exclude_placeholders = implode(',', array_fill(0, count($type_not_equals), '%d'));
					$query .= $wpdb->prepare(
						" AND $main_table.ID NOT IN (
							SELECT object_id FROM $wpdb->term_relationships 
							WHERE term_taxonomy_id IN ($product_type_exclude_placeholders)
						)",
						...$type_not_equals
					);
				}
			}
			if ( is_array($product_category) && ! empty($product_category) ) {
				$cat_equals = isset($product_category['equals']) ? $product_category['equals'] : [];
				$cat_not_equals = isset($product_category['not_equals']) ? $product_category['not_equals'] : [];
				if ( is_array($cat_equals) && ! empty($cat_equals) ) {
					$cat_equal = implode(',', array_fill(0, count($cat_equals), '%d'));
					$query .= $wpdb->prepare(
						" AND $main_table.ID IN (
							SELECT object_id FROM $wpdb->term_relationships 
							WHERE term_taxonomy_id IN ($cat_equal)
						)",
						...$cat_equals
					);
				}
				if ( is_array($cat_not_equals) && ! empty($cat_not_equals) ) {
					$cat_equal_not = implode(',', array_fill(0, count($cat_not_equals), '%d'));
					$query .= $wpdb->prepare(
						" AND $main_table.ID NOT IN (
							SELECT object_id FROM $wpdb->term_relationships 
							WHERE term_taxonomy_id IN ($cat_equal_not)
						)",
						...$cat_not_equals
					);
				}
			}

			// Conditional by in ID.
			if ( $ids && count($ids) > 0 ) {
				$int_ids = array_filter( array_map( 'absint', $ids ) );
				if ( ! empty( $int_ids ) ) {
					$placeholders = implode( ',', array_fill( 0, count( $int_ids ), '%d' ) );
					// phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
					$query .= $wpdb->prepare( " AND $main_table.ID IN ($placeholders)", ...$int_ids );
				}
			}

			if ( ! ssgsw_is_admin() ) {
				$current_user_id = absint( ssgsw_get_user_id() );
				$query .= $wpdb->prepare( ' AND ' . $main_table . '.post_author = %d', $current_user_id );
			} else {
				$new_query = apply_filters( 'ssgsw_sku_checker_filter', false );
				if ( $new_query ) {
					$query .= " AND $main_table.ID IN ( SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_sku' AND meta_value != '')";
				}
			}
			// Avoid duplicating IDs.
			$query .= " GROUP BY $main_table.ID ";

			// Order and Order By.
			$order    = esc_sql( apply_filters( 'ssgs_product_order', 'ASC' ) );
			$order_by = esc_sql( apply_filters( 'ssgs_product_order_by', 'post_date' ) );

			$query .= "ORDER BY $main_table.$order_by $order";

			// Set limit
			$limit = apply_filters('ssgsw_product_limit', false);
			if ( $limit ) {
				if ( $batch_size ) {
					$query .= $wpdb->prepare( ' LIMIT %d OFFSET %d', $batch_size, $offset );
				} else {
					$query .= $wpdb->prepare( ' LIMIT %d OFFSET %d', $limit, $offset );
				}
			} else {
				if ( $batch_size ) {
					$query .= $wpdb->prepare( ' LIMIT %d OFFSET %d', $batch_size, $offset );
				}
			}
			// phpcs:ignore
			$results = $wpdb->get_results( $query ); // db call ok; no-cache ok.
			if ( $wpdb->last_error ) {
				return $wpdb->last_error;
			}

			return self::apply_marketplace_sales( $results );
		}

		/**
		 * Post meta that caches a product's (or variation's) "No of Sales" counted once on a marketplace that splits orders.
		 */
		const MARKETPLACE_SALES_META = '_ssgsw_marketplace_sales';

		/**
		 * "No of Sales" on a marketplace that splits orders (Dokan).
		 *
		 * The column shows WooCommerce's `total_sales` meta. Dokan keeps a parent order plus one sub-order per vendor with
		 * the same line items, and the meta is increased for both, so every sale is counted twice. When Dokan's rule applies
		 * (`ssgsw_marketplace_parent_orders_sql()`, the same rule as FlexStock Ultimate's analytics `Order_Scope`), the value
		 * is replaced by the units counted once from the order items. Plain WooCommerce and WCFM rows are returned untouched.
		 *
		 * @param mixed $results Rows from get_raw_data().
		 * @return mixed
		 */
		public static function apply_marketplace_sales( $results ) {
			if ( ! is_array( $results ) || empty( $results ) || ! is_object( $results[0] ) || ! property_exists( $results[0], 'total_sales' ) ) {
				return $results;
			}
			if ( ! function_exists( 'ssgsw_marketplace_parent_orders_sql' ) || '' === ssgsw_marketplace_parent_orders_sql( 'x' ) ) {
				return $results;
			}
			$counts = self::marketplace_sales_counts( wp_list_pluck( $results, 'ID' ) );
			foreach ( $results as $row ) {
				if ( isset( $counts[ (int) $row->ID ] ) ) {
					$row->total_sales = (string) $counts[ (int) $row->ID ];
				}
			}
			return $results;
		}

		/**
		 * Units sold per product or variation id, each sale counted once (Dokan parent orders skipped).
		 *
		 * Cached per product in post meta (written straight to the table so no product-save hooks run) and cleared by
		 * flush_marketplace_sales() when an order changes. Missing ids are computed with one grouped query.
		 *
		 * @param int[] $ids Product / variation ids.
		 * @return array<int,int>
		 */
		public static function marketplace_sales_counts( $ids ) {
			global $wpdb;
			$ids = array_values( array_unique( array_filter( array_map( 'absint', (array) $ids ) ) ) );
			if ( empty( $ids ) ) {
				return [];
			}
			$counts = [];
			foreach ( array_chunk( $ids, 500 ) as $chunk ) {
				$in   = implode( ',', $chunk );
				$rows = $wpdb->get_results( $wpdb->prepare( "SELECT post_id, meta_value FROM {$wpdb->postmeta} WHERE meta_key = %s AND post_id IN ({$in})", self::MARKETPLACE_SALES_META ) ); // phpcs:ignore
				foreach ( (array) $rows as $r ) {
					$counts[ (int) $r->post_id ] = (int) $r->meta_value;
				}
			}
			$missing = array_values( array_diff( $ids, array_keys( $counts ) ) );
			if ( empty( $missing ) ) {
				return $counts;
			}

			$hpos     = 'yes' === get_option( 'woocommerce_custom_orders_table_enabled' );
			$skip     = ssgsw_marketplace_parent_orders_sql( $hpos ? 'ord.id' : 'ord.ID' );
			$statuses = (array) apply_filters( 'ssgswc_wc_order_product_lookup_status', [ 'wc-completed', 'wc-processing', 'wc-hold', 'wc-refunded' ] );
			if ( in_array( 'wc-hold', $statuses, true ) ) {
				$statuses[] = 'wc-on-hold'; // The real WooCommerce status; WooCommerce counts on-hold orders in total_sales.
			}
			$status_in = "'" . implode( "','", array_map( 'esc_sql', array_unique( $statuses ) ) ) . "'";
			$orders    = $hpos
				? "INNER JOIN {$wpdb->prefix}wc_orders AS ord ON ord.id = oi.order_id WHERE ord.status IN ( {$status_in} ) AND ord.type = 'shop_order'"
				: "INNER JOIN {$wpdb->posts} AS ord ON ord.ID = oi.order_id WHERE ord.post_status IN ( {$status_in} ) AND ord.post_type = 'shop_order'";

			foreach ( array_chunk( $missing, 500 ) as $chunk ) {
				$fresh = array_fill_keys( $chunk, 0 );
				$in    = "'" . implode( "','", $chunk ) . "'";
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$rows = $wpdb->get_results( "SELECT pid.meta_value AS product_id, SUM( qty.meta_value ) AS units
					FROM {$wpdb->prefix}woocommerce_order_itemmeta AS pid
					INNER JOIN {$wpdb->prefix}woocommerce_order_items AS oi ON oi.order_item_id = pid.order_item_id
					INNER JOIN {$wpdb->prefix}woocommerce_order_itemmeta AS qty ON qty.order_item_id = oi.order_item_id AND qty.meta_key = '_qty'
					{$orders}{$skip}
					AND oi.order_item_type = 'line_item'
					AND pid.meta_key IN ( '_product_id', '_variation_id' ) AND pid.meta_value IN ( {$in} )
					GROUP BY pid.meta_value" );
				if ( $wpdb->last_error ) {
					return $counts; // Leave the meta value in place rather than showing a wrong number.
				}
				foreach ( (array) $rows as $r ) {
					$fresh[ (int) $r->product_id ] = max( 0, (int) round( (float) $r->units ) );
				}
				foreach ( $fresh as $id => $units ) {
					$wpdb->delete( $wpdb->postmeta, [ 'post_id' => $id, 'meta_key' => self::MARKETPLACE_SALES_META ] ); // phpcs:ignore
					$wpdb->insert( $wpdb->postmeta, [ 'post_id' => $id, 'meta_key' => self::MARKETPLACE_SALES_META, 'meta_value' => (string) $units ] ); // phpcs:ignore
					wp_cache_delete( $id, 'post_meta' );
					$counts[ $id ] = $units;
				}
			}
			return $counts;
		}

		/**
		 * Clear the cached marketplace "No of Sales" of the given products (and their parent products). No ids: all.
		 *
		 * @param int[]|null $ids Product / variation ids.
		 * @return void
		 */
		public static function flush_marketplace_sales( $ids = null ) {
			global $wpdb;
			if ( null === $ids ) {
				$wpdb->delete( $wpdb->postmeta, [ 'meta_key' => self::MARKETPLACE_SALES_META ] ); // phpcs:ignore
				if ( function_exists( 'wp_cache_flush_group' ) && wp_cache_supports( 'flush_group' ) ) {
					wp_cache_flush_group( 'post_meta' );
				} else {
					wp_cache_flush();
				}
				return;
			}
			$ids = array_values( array_unique( array_filter( array_map( 'absint', (array) $ids ) ) ) );
			if ( empty( $ids ) ) {
				return;
			}
			$in      = implode( ',', $ids );
			$parents = $wpdb->get_col( "SELECT post_parent FROM {$wpdb->posts} WHERE ID IN ({$in}) AND post_parent > 0" ); // phpcs:ignore
			$ids     = array_values( array_unique( array_merge( $ids, array_map( 'intval', (array) $parents ) ) ) );
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->postmeta} WHERE meta_key = %s AND post_id IN (" . implode( ',', $ids ) . ')', self::MARKETPLACE_SALES_META ) ); // phpcs:ignore
			foreach ( $ids as $id ) {
				wp_cache_delete( $id, 'post_meta' );
			}
		}

		/**
		 * Clear the cached marketplace "No of Sales" of every product in an order (hooked to order status changes,
		 * refunds, trash and delete). The order's parent and sub-orders share the same products, so this covers them.
		 *
		 * @param int|\WC_Order $order Order or order id.
		 * @return void
		 */
		public static function flush_marketplace_sales_for_order( $order ) {
			global $wpdb;
			$order_id = is_object( $order ) && method_exists( $order, 'get_id' ) ? (int) $order->get_id() : absint( $order );
			if ( ! $order_id ) {
				return;
			}
			$ids = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT im.meta_value FROM {$wpdb->prefix}woocommerce_order_items AS oi INNER JOIN {$wpdb->prefix}woocommerce_order_itemmeta AS im ON im.order_item_id = oi.order_item_id WHERE oi.order_id = %d AND im.meta_key IN ( '_product_id', '_variation_id' )", $order_id ) ); // phpcs:ignore
			self::flush_marketplace_sales( $ids );
		}

		/**
		 * Clear the cache of one product whenever WooCommerce changes its `total_sales` meta (every recorded sale does).
		 *
		 * @param int    $meta_id   Meta id.
		 * @param int    $object_id Product id.
		 * @param string $meta_key  Meta key.
		 * @return void
		 */
		public static function flush_marketplace_sales_on_meta( $meta_id, $object_id, $meta_key ) {
			if ( 'total_sales' === $meta_key ) {
				self::flush_marketplace_sales( [ $object_id ] );
			}
		}

		public function generate_product_url( $row ) {
			$p_id = $row['ID'];
			return get_permalink($p_id);
		}

		public function get_formatted_data( $ids = null, $sheets_info = [], $formula = false, $offset = 0, $batch_size = 0, array $product_type = [ 'product', 'product_variation' ], $status_active = true, $keys = [] ) {

			if ( is_array($keys) && empty($keys) ) {
				$column = new Column();
				$keys = $column->get_column_keys();
				foreach ( $keys as &$value ) {
					$value = str_replace([ ' ', ',', '.', '?' ], '_', $value);
				}
			}

			$raw_data = $this->get_raw_data($ids, $offset, $batch_size, $product_type, $status_active);
			if ( ! is_array($raw_data) ) {
				return false;
			}
			if ( ! $raw_data || ( is_array($raw_data) && count($raw_data) === 0 ) ) {
				return false;
			}
			$is_admin_check = ssgsw_is_admin();
			$domain_check = ssgsw_check_action_domain();

			$formatted_data = array_map(function ( $row ) use ( $keys, $is_admin_check, $domain_check ) {
				$formatted_row = [];
				foreach ( $keys as $key ) {

					$formatted_row[ $key ] = apply_filters('ssgs_get_column', $row->$key, $key, $row);
				}
				$formatted_row = apply_filters('ssgsw_add_extra', $formatted_row, $is_admin_check, $domain_check);
				if ( '_stock_status' === $key ) {
					unset($formatted_row[ $key ]);
				}
				return $formatted_row;
			}, $raw_data);

			$formatted_data = apply_filters('ssgsw_format_columns_data', $formatted_data, $sheets_info, $formula );
			if ( is_array($formatted_data) && ! empty($formatted_data) && array_key_exists('ID',$formatted_data[0]) ) {
				$formatted_data = array_map(function ( $row ) { //phpcs:ignore
					return array_values( (array) $row);
				}, $formatted_data);
			}
			return $formatted_data;
		}

		public function sync_batch_all_api( $offset, $batch_size, $new_index = 1, $data_divided = [] ) {
			$data = $data_divided;

			$data_count = count($data);
			$google_sheet = new Sheet();
			$updated = $google_sheet->append_batch_product_to_sheet($data, $offset, $new_index, true );
			$update_value = wp_validate_boolean( $updated );
			if ( ! $update_value ) {
				$updated = $google_sheet->append_batch_product_to_sheet($data, $offset, $new_index, true );
				$update_value = wp_validate_boolean( $updated );
			}
			return [
				'count' => $data_count,
				'success' => $update_value,
				'message' => $update_value ? '' : $google_sheet->get_last_error(),
			];
		}

		public function sync_batch_all( $offset, $batch_size, $new_index = 1 ) {
			// Callers (Sync button, cron, Apps Script) advance the index only after a batch succeeds.
			// A later batch arriving with index 1 means batch 0 (clear + header) failed; writing it
			// would leave the old header with part of the catalog and report success.
			if ( $offset > 0 && 1 === (int) $new_index ) {
				return [
					'count'   => 0,
					'success' => false,
					'message' => __( 'Sync stopped because the first batch failed. Run the sync again.', 'stock-sync-with-google-sheet-for-woocommerce' ),
				];
			}
			$data_divided = $this->get_batch_products($offset, $batch_size, $new_index);

			$data = isset($data_divided[0]) ? $data_divided[0] : array();
			$headers_keys = isset($data_divided[1]) ? $data_divided[1] : array();
			$data_count = count($data);
			$google_sheet = new Sheet();
			$updated = $google_sheet->append_batch_product_to_sheet($data, $offset, $new_index );
			$update_value = wp_validate_boolean( $updated );
			if ( ! $update_value ) {
				$updated = $google_sheet->append_batch_product_to_sheet($data, $offset, $new_index );
				$update_value = wp_validate_boolean( $updated );
			}

			if (0 == $offset ) { //phpcs:ignore
				$data_count = $data_count - 1;
				// Ultimate adds the Status and Custom badge dropdowns (react-conver.md §23.6 #7).
				// Only after a written batch: on a failed one there is no header row to decorate.
				if ( $update_value ) {
					do_action( 'ssgsw_after_batch_headers', $google_sheet, $headers_keys );
				}
			}
			return [
				'count' => $data_count,
				'success' => $update_value,
				'message' => $update_value ? '' : $google_sheet->get_last_error(),
			];
		}

		public function get_first_500_elements( $array ) {
			return array_slice($array, 0, 500);
		}

		public function get_batch_products_for_api( $offset, $batch_size, $keys, $product_ids = [], $sheet_data = [], $formula = false ) {

			if ( is_array($product_ids) && ! empty($product_ids) ) {
				return $this->get_formatted_data($product_ids, $sheet_data, $formula, 0, 0, [ 'product', 'product_variation' ], true, $keys );
			} else {
				$formatted_data = $this->get_formatted_data(null, $sheet_data, $formula, $offset, $batch_size, [ 'product' ], true, $keys );
			}

			$new_format_store = [];
			if ( is_array($formatted_data) && ! empty($formatted_data) ) {
				foreach ( $formatted_data as $value ) {
					$new_format_store[] = $value;
					if ( isset($value['1']) && 'Variable' === $value['1'] ) {
						$child_ids = $this->get_children_id($value['0']);
						if ( ! empty($child_ids) ) {
							$formatted_data_variation = $this->get_formatted_data($child_ids, $sheet_data, $formula, 0, 0, [ 'product_variation' ], true, $keys);
							if ( is_array($formatted_data_variation) && ! empty($formatted_data_variation) ) {
								foreach ( $formatted_data_variation as $variation ) {
									$new_format_store[] = $variation;
								}
							}
						}
					}
				}
			}
			return $new_format_store;
		}

		public function get_batch_products( $offset, $batch_size, $new_index = 1, $api = false ) {

			$sheets_info = [];
			if (0 == $offset && !$api) { //phpcs:ignore
				if ( empty($sheets_info) ) {
					$sheet = new Sheet();
					$sheets_info = $sheet->get_formula_value();
				}
				if ( empty($sheets_info) ) {
					$sheet = new Sheet();
					$sheets_info = $sheet->get_formula_value();
				}
				ssgsw_save_sheet_data_to_transient($sheets_info);
			} else {
				$sheets_info = ssgsw_get_sheet_data_from_transient();
			}
			$columns = new Column();
			$columns_info = $columns->get_columns_no_edit_remove();

			$sheet_header = isset($sheets_info[0]) ? $sheets_info[0] : [];
			$key_with_headers = ssgsw_format_headers_with_sheet_header($sheet_header, $columns_info);
			$keys = isset($key_with_headers[0]) ? $key_with_headers[0] : [];
			$headers = isset($key_with_headers[1]) ? $key_with_headers[1] : [];
			$formatted_data = $this->get_formatted_data(null, $sheets_info, false, $offset, $batch_size, [ 'product' ], true, $keys );
			$new_format_store = [];
			if ( is_array($formatted_data) && ! empty($formatted_data) ) {
				foreach ( $formatted_data as $value ) {
					$new_format_store[] = $value;
					if ( isset($value['1']) && 'Variable' === $value['1'] ) {
						$child_ids = $this->get_children_id($value['0']);
						if ( ! empty($child_ids) ) {
							$formatted_data_variation = $this->get_formatted_data($child_ids, $sheets_info, false, 0, 0, [ 'product_variation' ], true, $keys);
							if ( is_array($formatted_data_variation) && ! empty($formatted_data_variation) ) {
								foreach ( $formatted_data_variation as $variation ) {
									$new_format_store[] = $variation;
								}
							}
						}
					}
				}
			}
			if(0 == $offset && !$api ) { //phpcs:ignore
				if ( $new_format_store && count($new_format_store) > 0 ) {
					array_unshift($new_format_store, $headers);
				}
			}
			return [ $new_format_store, $keys ];
		}

		public function get_single_product( $ids = [], $sheet = [], $check_status = true ) {
			if ( empty($sheet) ) {
				$sheet_ob = new Sheet();
				$sheet = $sheet_ob->get_formula_value();
			}

			$columns = new Column();
			$sheet_header = isset($sheet[0]) ? $sheet[0] : [];
			$column_info = $columns->get_columns_no_edit_remove();
			$keys_headers = ssgsw_format_headers_with_sheet_header($sheet_header, $column_info);
			$keys_values = isset($keys_headers[0]) ? $keys_headers[0] : [];
			$headers = isset($keys_headers[1]) ? $keys_headers[1] : [];

			$formatted_data = $this->get_formatted_data($ids, $sheet, true, 0, 0, [ 'product', 'product_variation' ], $check_status, $keys_values );
			if ( $formatted_data && count($formatted_data) > 0 ) {
				array_unshift($formatted_data, $headers);
			}
			return $formatted_data;
		}


		public function get_all_products() {

			$formatted_data = $this->get_formatted_data();

			$columns = new Column();
			$headers = $columns->get_column_names();

			if ( $formatted_data && count($formatted_data) > 0 ) {
				array_unshift($formatted_data, $headers);
			}

			return $formatted_data;
		}

		public function find_out_range( $id, $data, $sheet_ob ) {
			$matching_row_index = null;
			if ( is_array( $data ) && ! empty( $data ) ) {
				$matching_row_index = $this->find_out_range_row( $data, $id );
			} else {
				$data = $sheet_ob->get_formula_value();
				if ( is_array( $data ) && ! empty( $data ) ) {
					$matching_row_index = $this->find_out_range_row( $data, $id );
				}
			}
			return $matching_row_index;
		}

		public function find_out_range2( $id, $data, $sheet_ob, $product_name ) {
			$matching_row_index = [
				'range' => null,
				'name' => null,
			];
			if ( is_array( $data ) && ! empty( $data ) ) {
				$matching_row_index = $this->find_out_range_row2($data, $id, $product_name );
			} else {
				$data = $sheet_ob->get_formula_value();
				if ( is_array( $data ) && ! empty( $data ) ) {
					$matching_row_index = $this->find_out_range_row2( $data, $id, $product_name );
				}
			}
			return $matching_row_index;
		}

		public function find_out_range_row( $data, $id, $column_positions = [], $sku = null, $product_name = null ) {
			// Use new robust function with multiple fallback strategies
			return ssgsw_find_product_row_robust(
				$id,
				$data,
				$column_positions,
				$sku,
				$product_name
			);
		}

		public function find_out_range_row2( $data, $id, $name ) {
			$new_index = [
				'range' => null,
				'name'  => null,
			];
			foreach ( $data as $row => $row_data ) {
				if ( is_array($row_data) && array_key_exists( 0, $row_data ) ) {
					if ( $row_data[0] == $id ) { //phpcs:ignore
						$new_index['range'] = $row + 1;
						if ( $row_data[2] !== $name ) {
							$new_index['name'] = true;
						}
						break;
					}
				}
			}
			return $new_index;
		}

		/**
		 * Normalize stock data to ensure consistency between manage_stock, stock quantity, and stock status
		 *
		 * @param mixed $stock_input The stock value (numeric or status string)
		 * @param array $backorder_settings Backorder configuration
		 * @return array Normalized stock data with keys: manage_stock, stock_quantity, stock_status
		 */
		public function normalize_stock_data( $stock_input, $backorder_settings = [] ) {
			$normalized = [
				'manage_stock' => 'no',
				'stock_quantity' => 0,
				'stock_status' => 'outofstock',
			];

			// Handle numeric stock values
			if ( is_numeric( $stock_input ) ) {
				$quantity = absint( $stock_input );
				$normalized['manage_stock'] = 'yes';
				$normalized['stock_quantity'] = $quantity;

				if ( $quantity > 0 ) {
					$normalized['stock_status'] = 'instock';
				} else {
					// Check backorder settings for zero quantity
					$backorders = isset( $backorder_settings['backorders'] ) ? $backorder_settings['backorders'] : 'no';
					if ( $backorders === 'yes' || $backorders === 'notify' ) {
						$normalized['stock_status'] = 'onbackorder';
					} else {
						$normalized['stock_status'] = 'outofstock';
					}
				}

				return $normalized;
			}

			// Handle status string values
			$stock_normalized = strtolower( preg_replace( '/\s+/', '', trim( $stock_input ) ) );

			// Remove any parenthesized quantity (e.g., "In Stock (10)" -> "In Stock")
			$stock_normalized = preg_replace( '/\s*\(\d+\)\s*$/', '', $stock_normalized );

			// Validate against known valid statuses
			$valid_statuses = [ 'instock', 'outofstock', 'onbackorder' ];

			if ( in_array( $stock_normalized, $valid_statuses, true ) ) {
				$normalized['stock_status'] = $stock_normalized;
			} else {
				// Invalid input - log and return safe default
				$normalized['stock_status'] = 'outofstock';
			}

			return $normalized;
		}

		/**
		 * Apply stock updates atomically to ensure all three fields are consistent
		 *
		 * @param int   $product_id Product ID
		 * @param mixed $stock_input The stock value (numeric or status string)
		 */
		public function apply_stock_update_atomically( $product_id, $stock_input ) {
			// Get backorder settings
			$backorder_settings = [
				'backorders' => get_post_meta( $product_id, '_backorders', true ),
			];

			// Normalize stock data
			$normalized = $this->normalize_stock_data( $stock_input, $backorder_settings );

			// Get current values to determine if update is needed
			$current_manage = get_post_meta( $product_id, '_manage_stock', true );
			$current_quantity = get_post_meta( $product_id, '_stock', true );
			$current_status = get_post_meta( $product_id, '_stock_status', true );

			// Only update if values have changed
			if ( $current_manage !== $normalized['manage_stock'] ||
				 $current_quantity !== $normalized['stock_quantity'] ||
				 $current_status !== $normalized['stock_status'] ) {

				// Update all three fields atomically
				update_post_meta( $product_id, '_manage_stock', $normalized['manage_stock'] );
				update_post_meta( $product_id, '_stock', $normalized['stock_quantity'] );
				update_post_meta( $product_id, '_stock_status', $normalized['stock_status'] );

			}
		}

		public function batch_update_delete_and_append( $product_id, $sheets = [] ) {
			if ( ! $this->app->is_plugin_ready() ) {
				return __('Plugin is not ready to use.', 'stock-sync-with-google-sheet-for-woocommerce');
			}

			$sheet = new Sheet();
			if ( empty($sheets) ) {
				$sheets = $sheet->get_formula_value();
			}
			if ( empty($sheets) ) {
				$sheets = $sheet->get_formula_value();
			}
			// A failed read looks like an empty sheet. Going on would treat the product as
			// missing and append it again, so skip this update and retry it later.
			if ( empty( $sheets ) && $sheet->last_read_failed() ) {
				ssgsw_sync_log( 'row_update_skipped_read_failed', [ 'product_id' => $product_id ] );
				if ( $sheet->last_read_failure_is_temporary() ) {
					$this->schedule_row_update_retry( $product_id, false );
				}
				return false;
			}

			// Get column positions for robust matching
			$sheet_name = ssgsw_get_option('sheet_tab', false);
			$column_positions = get_transient( 'ssgsw_column_positions_' . md5( $sheet_name ) );
			if ( ! $column_positions ) {
				$column_positions = get_option( 'ssgsw_column_positions_' . $sheet_name, [] );
			}

			// Get product SKU and name for fallback matching
			$sku = get_post_meta( $product_id, '_sku', true );
			$product = wc_get_product( $product_id );
			$product_name = $product ? $product->get_name() : '';

			if ( ssgsw_check_action_api() ) {
				$filter_information = ssgsw_get_external_filters();
			} else {
				$filter_information = ssgsw_formating_the_filter_value();
			}
			$sheets_info = ssgsw_format_index_number($sheets);
			if ( ! ssgsw_check_filter_conditions($filter_information, $product_id ) ) {
				// distinguish "fails only because of status" vs "fails category/tag filter".
				// If the product passes all non-status filters, it means the status changed to
				// draft/pending — update the status cell in the sheet instead of deleting the row.
				$current_status = get_post_status( $product_id );
				$status_only_fail = function_exists( 'ssgsw_check_filter_conditions_ignore_status' )
					&& ssgsw_check_filter_conditions_ignore_status( $filter_information, $product_id );

				if ( $status_only_fail && in_array( $current_status, [ 'draft', 'pending' ], true ) ) {
					// Find the row and update only the Status column value.
					$index_number = ssgsw_get_index_number_option( $product_id, $sheets_info );
					if ( $index_number ) {
						// Find the post_status column index in the sheet header.
						$header_row = isset( $sheets[0] ) ? $sheets[0] : [];
						$status_col = false;
						foreach ( $header_row as $col_idx => $col_name ) {
							$col_lower = strtolower( trim( (string) $col_name ) );
							if ( in_array( $col_lower, [ 'status', 'post_status' ], true ) ) {
								$status_col = $col_idx;
								break;
							}
						}
						if ( false !== $status_col ) {
							// Map WP status to the display value used in the sheet.
							$display_status = ( 'pending' === $current_status ) ? 'Pending Review' : ucfirst( $current_status );
							$sheet->update_single_cell( $index_number, $status_col + 1, $display_status );
						}
					}
					// Propagate the status change to connected sites.
					do_action( 'ssgsw_collection_of_update_ids', [ $product_id ], false, '' );
				} else {
					// Fails category/tag/attribute filter OR is trash — delete the row.
					$index_number = ssgsw_get_index_number_option($product_id, $sheets_info);
					if ( $index_number ) {
						$sheet->delete_single_row($index_number);
					}
				}
			} else {
				$get_product = $this->get_single_product([ $product_id ], $sheets, false);

				if ( is_array( $get_product ) && ! empty( $get_product) ) {
					$product_type = isset($get_product[1][1]) ? $get_product[1][1] : 'Simple';
					if ( 'Variation' === $product_type ) {
						$find_range = ssgsw_get_temp_index_number_in_options($product_id, false, $product_type, $sheets_info, $sheets, $column_positions);
					} else {
						$find_range = ssgsw_get_temp_index_number_in_options($product_id, true, $product_type, $sheets_info, $sheets, $column_positions);
					}
					$product_info = isset($get_product['1']) ? $get_product['1'] : [];

					$this->update_sheet_data_with_temp_index( $find_range, $product_info, $product_type, $sheets, $product_id );
					$columns = new Column();
					$sheet_header = isset($sheets[0]) ? $sheets[0] : [];
					$column_info = $columns->get_columns_no_edit_remove();
					$keys_headers = ssgsw_format_headers_with_sheet_header($sheet_header, $column_info);
					$keys = isset($keys_headers[0]) ? $keys_headers[0] : [];
					if ( is_array($keys) && is_array($product_info) ) {
						if ( count($keys) === count($product_info) ) {
							$new_combaine = array_combine($keys, $product_info);
							ssgsw_insert_update_product_information($product_id, $new_combaine, 'Wordpress' );
						}
					}
				}
			}

			return true;
		}

		/**
		 * Queue a later retry of a row update that was skipped because the sheet could not be read.
		 *
		 * Without it the row keeps its old values (stock, price) until the product changes again,
		 * and a sheet-to-WooCommerce sync could push those old values back into the store.
		 * Callers only queue retries for temporary failures (timeout, 429, 5xx).
		 *
		 * Limits: one queued retry per product at a time; 3 per product and 50 per site, counted
		 * over a rolling hour since the last queued retry; spaced 2, 4 and 6 minutes apart plus
		 * jitter so retries do not add to a quota burst. The ssgsw_retry_row_update handler
		 * re-checks the sync settings before it runs.
		 *
		 * @param int  $product_id  Product or variation ID.
		 * @param bool $function_id True for the batch_update_delete_and_append2() path.
		 * @return void
		 */
		private function schedule_row_update_retry( $product_id, $function_id ) {
			$product_id = absint( $product_id );
			if ( ! $product_id ) {
				return;
			}
			// Replay only an identity this request authenticated. On the REST path the request
			// body is client-supplied, so its token_id must never decide whose sheet is written.
			$vendor_id = ssgsw_get_authenticated_vendor_id();
			if ( $vendor_id ) {
				$token_id       = $vendor_id;
				$vendor_request = true;
			} elseif ( ssgsw_is_admin() ) {
				$token_id       = get_current_user_id();
				$vendor_request = false;
			} else {
				ssgsw_sync_log( 'row_update_retry_no_identity', [ 'product_id' => $product_id ] );
				return;
			}
			$args = [
				[
					'product_id'     => $product_id,
					'token_id'       => (int) $token_id,
					'vendor_request' => $vendor_request,
					'function_id'    => (bool) $function_id,
				],
			];
			if ( wp_next_scheduled( 'ssgsw_retry_row_update', $args ) ) {
				return;
			}
			$key      = 'ssgsw_row_retry_' . $product_id;
			$attempts = (int) get_transient( $key );
			$total    = (int) get_transient( 'ssgsw_row_retry_total' );
			if ( $attempts >= 3 || $total >= 50 ) {
				ssgsw_sync_log(
					'row_update_retry_gave_up',
					[
						'product_id' => $product_id,
						'attempts'   => $attempts,
						'site_total' => $total,
					]
				);
				return;
			}
			set_transient( $key, $attempts + 1, HOUR_IN_SECONDS );
			set_transient( 'ssgsw_row_retry_total', $total + 1, HOUR_IN_SECONDS );
			wp_schedule_single_event( time() + ( 2 * MINUTE_IN_SECONDS * ( $attempts + 1 ) ) + wp_rand( 0, MINUTE_IN_SECONDS ), 'ssgsw_retry_row_update', $args );
		}

		public function find_out_range_new_data( $start_index, $data, $id ) {
			$new_index = null;
			foreach ( $data as $row => $row_data ) {
				if ( is_array($row_data) && array_key_exists( 0, $row_data ) ) {
					if ( $row_data[0] == $id ) { //phpcs:ignore
						$new_index = $start_index;
						break;
					}
				}
				$start_index++;
			}
			return $new_index;
		}


		public function update_sheet_data_with_temp_index( $find_range, $values, $product_type = 'parent', $sheets = [], $product_id = 0 ) {
			$sheet = new Sheet();
			$index_number = isset($find_range['index_number']) ? $find_range['index_number'] : false;

			$increment = isset($find_range['increment']) ? $find_range['increment'] : false;

			if ('Variation' == $product_type) { //phpcs:ignore
				$product_type = 'child';
			}
			if ( $index_number && $increment ) {
				$shift_middile = $sheet->insert_data_into_google_sheet($index_number, [ $values ]);
				if ( ! $shift_middile ) {
					$shift_middile = $sheet->insert_data_into_google_sheet($index_number, [ $values ]);
				}
			} else if ( $index_number ) {
				$update = $sheet->update_single_row_values($index_number, $values);
				if ( ! $update ) {
					$update = $sheet->update_single_row_values($index_number, $values);
				}
			} else {
				$new_index = $sheet->append_new_row($values);
				if ( ! $new_index ) {
					$new_index = $sheet->append_new_row($values);
				}
				// After appending, store the new row index in the DB
				// cache so subsequent calls find this row and don't append a duplicate.
				if ( $new_index && ! empty( $product_id ) ) {
					ssgsw_update_cached_row_index( $product_id, $new_index );
				}
			}
		}

		public function batch_update_delete_and_append_for_sheet( $product_id, $type = 'update', $type2 = 'test', $sheets = [] ) {
			if ( ! $this->app->is_plugin_ready() ) {
				return __('Plugin is not ready to use.', 'stock-sync-with-google-sheet-for-woocommerce');
			}

			$sheet = new Sheet();
			$get_product = $this->get_single_product([ $product_id ], $sheets, false);
			if ( is_array( $get_product ) && ! empty( $get_product) ) {
				$get_product_name = $get_product[1][2];
				$product_type = $get_product[1][1];
				$find_range = $this->find_out_range2($product_id, $sheets, $sheet, $get_product_name);
				$range_value = $find_range['range'];
				if ( 'Variable' === $product_type ) {
					$child_product_ids = $this->get_children_id($product_id);
					if ( is_array( $child_product_ids ) && ! empty( $child_product_ids ) ) {
						foreach ( $child_product_ids as $child_id ) {
							$get_products = $this->get_single_product([ $child_id ], $sheets, false);
							$find_ranges = $this->find_out_range($child_id, $sheets, $sheet);
							$this->variable_product_formating_sync_method($type, $type2, $find_ranges, $sheet, $sheets, $get_products );
						}
					}
				}
				$this->variable_product_formating_sync_method($type, $type2, $range_value, $sheet, $sheets, $get_product );
			} else {
				$find_range = $this->find_out_range($product_id, $sheets, $sheet);
				if ( $find_range !== null ) { //phpcs:ignore
					return $sheet->delete_single_row($find_range);
				}
			}
			return false;
		}

		public function batch_update_delete_and_append2( $product_id, $sheets = [] ) {

			if ( ! $this->app->is_plugin_ready() ) {
				return __('Plugin is not ready to use.', 'stock-sync-with-google-sheet-for-woocommerce');
			}

			$sheet = new Sheet();
			if ( empty($sheets) ) {
				$sheets = $sheet->get_formula_value();
			}
			if ( empty($sheets) ) {
				$sheets = $sheet->get_formula_value();
			}
			// A failed read looks like an empty sheet. Going on would treat the product as
			// missing and append it again, so skip this update and retry it later.
			if ( empty( $sheets ) && $sheet->last_read_failed() ) {
				ssgsw_sync_log( 'row_update_skipped_read_failed', [ 'product_id' => $product_id ] );
				if ( $sheet->last_read_failure_is_temporary() ) {
					$this->schedule_row_update_retry( $product_id, true );
				}
				return false;
			}
			$sheets_info = ssgsw_format_index_number($sheets);
			$collection_index_number = [];
			$get_product = $this->get_single_product([ $product_id ], $sheets, false);

			if ( is_array( $get_product ) && ! empty( $get_product) ) {
				$product_type = isset($get_product[1][1]) ? $get_product[1][1] : '';
				$product_info = isset($get_product[1]) ? $get_product[1] : [];
				if ( $product_type === 'Variation' ) {
					$find_range = ssgsw_get_temp_index_number_in_options($product_id, false, $product_type, $sheets_info, $sheets, []);
				} else {
					$find_range = ssgsw_get_temp_index_number_in_options($product_id, true, $product_type, $sheets_info, $sheets, []);
				}
				$this->update_sheet_data_with_temp_index($find_range, $product_info, $product_type, $sheets, $product_id );
				$columns = new Column();
				$sheet_header = isset($sheets[0]) ? $sheets[0] : [];
				$column_info = $columns->get_columns_no_edit_remove();
				$keys_headers = ssgsw_format_headers_with_sheet_header($sheet_header, $column_info);
				$keys = isset($keys_headers[0]) ? $keys_headers[0] : [];

				if ( is_array($keys) && is_array($product_info) ) {
					if ( count($keys) === count($product_info) ) {
						$new_combaine = array_combine($keys, $product_info);
						ssgsw_insert_update_product_information($product_id, $new_combaine, 'Wordpress' );
					}
				}
				if ( 'Variable' === $product_type ) {
					$child_product_ids = $this->get_children_id($product_id);
					if ( is_array( $child_product_ids ) && ! empty( $child_product_ids ) ) {
						foreach ( $child_product_ids as $child_id ) {
							$find_ranges = ssgsw_get_temp_index_number_in_options($child_id, false, 'child', $sheets_info, $sheets, []);
							$get_products = $this->get_single_product([ $child_id ], $sheets, false);
							$product_info = isset($get_products['1']) ? $get_products['1'] : [];
							$this->update_sheet_data_with_temp_index($find_ranges, $product_info, 'child', $sheets, $child_id );
							$columns = new Column();
							$sheet_header = isset($sheets[0]) ? $sheets[0] : [];
							$column_info = $columns->get_columns_no_edit_remove();
							$keys_headers = ssgsw_format_headers_with_sheet_header($sheet_header, $column_info);
							$keys = isset($keys_headers[0]) ? $keys_headers[0] : [];
							if ( is_array($keys) && is_array($product_info) ) {
								if ( count($keys) === count($product_info) ) {
									$new_combaine = array_combine($keys, $product_info);
									ssgsw_insert_update_product_information($product_id, $new_combaine, 'Wordpress' );
								}
							}
						}
					}
				}
			} else {
				$index_number = ssgsw_get_index_number_option($product_id, $sheets_info);
				if ( $index_number ) {
					$collection_index_number[] = $index_number;
				}
				$product_type = $this->get_product_type_by_id($product_id);
				if ( $product_type === 'variable' ) {
					$child_product_ids = $this->get_children_id($product_id);
					if ( is_array( $child_product_ids ) && ! empty( $child_product_ids ) ) {
						foreach ( $child_product_ids as $child_id ) {
							$get_products = $this->get_single_product([ $child_id ], $sheets, false);
							if ( empty($get_products) ) {
								$index_number = ssgsw_get_index_number_option($child_id, $sheets_info);
								if ( $index_number ) {
									$collection_index_number[] = $index_number;
								}
							}
						}
					}
				}
				if ( ! empty($collection_index_number) ) {
					$sheet->delete_batch_rows($collection_index_number);
				}
				return false;
			}
		}

		public function get_product_type_by_id( $product_id ) {
			global $wpdb;
			$result = $wpdb->get_var($wpdb->prepare("
				SELECT t.slug AS product_type
				FROM {$wpdb->prefix}posts p
				JOIN {$wpdb->prefix}term_relationships tr ON p.ID = tr.object_id
				JOIN {$wpdb->prefix}term_taxonomy tt ON tr.term_taxonomy_id = tt.term_taxonomy_id
				JOIN {$wpdb->prefix}terms t ON tt.term_id = t.term_id
				WHERE p.ID = %d AND tt.taxonomy = 'product_type'
			", $product_id));
			return $result ? $result : 'Unknown';
		}

		public function delete_product_from_sheet( $post_id ) {
			$sheet = new Sheet();

			$sheets = $sheet->get_first_columns();
			if ( empty($sheets) ) {
				$sheets = $sheet->get_first_columns();
			}
			$sheets_info = ssgsw_format_index_number($sheets);
			$existing_number = ssgsw_get_temp_index_number_in_options($post_id, $sheets_info);
			$index_number = $existing_number['index_number'];
			if ( $index_number ) {
				$deleted = $sheet->delete_single_row($index_number);
				if ( ! $deleted ) {
					$deleted = $sheet->delete_single_row($index_number);
				}
			}
		}

		public function get_children_id( $product_id ) {
			global $wpdb;
			$child_product_ids = $wpdb->get_col(
				$wpdb->prepare(
					"
					SELECT ID
					FROM {$wpdb->posts}
					WHERE post_parent = %d
					AND (post_type = 'product' OR post_type = 'product_variation')
					",
					$product_id
				)
			);
			return $child_product_ids;
		}

		public function variable_product_formating_sync_method( $type, $type2, $find_range, $sheet, $sheets, $get_product ) {
			if ( 'update' == $type && null == $find_range ) { //phpcs:ignore
				// No row found because the sheet could not be read, not because the product is
				// missing: appending would add a duplicate. The row keeps its old values until the
				// next full sync or product save.
				if ( $sheet instanceof Sheet && $sheet->last_read_failed() ) {
					ssgsw_sync_log( 'row_append_skipped_read_failed', [ 'product_id' => isset( $get_product[1][0] ) ? $get_product[1][0] : 0 ] );
					return false;
				}
				if ( is_array( $get_product ) && array_key_exists( '1', $get_product ) ) {
					return $sheet->append_new_row( $get_product[1], $type2 );
				}
			} else {
				if ( $find_range != null ) { //phpcs:ignore
					if ( 'update' == $type ) { //phpcs:ignore
						return $sheet->update_single_row_values($find_range,$get_product[1]);
					} else {
						return $sheet->delete_single_row($find_range);
					}
				}
			}
		}

		public function update_single_product_data_to_sheet( $find_range, $product_id, $sheets = [] ) {
			$get_products = $this->get_single_product([ $product_id ], $sheets, false );
			$sheet = new Sheet();
			$sheet->update_single_row_values($find_range, $get_products[1] );
		}

		public function sheet_row_count( $sheet_ob, $sheets ) {
			$sheet_count = 0;
			if ( is_array($sheets) && ! empty( $sheets ) ) {
				$sheet_count = count($sheets);
			}
			if ( 0 === $sheet_count ) {
				$sheets_info = $sheet_ob->get_formula_value();
				if ( is_array( $sheets_info ) && ! empty( $sheets_info ) ) {
					$sheet_count = count($sheets_info);
				}
			}
			return $sheet_count;
		}
		/**
		 * Sync all products.
		 *
		 * @return mixed
		 */
		public function sync_all() {

			if ( ! $this->app->is_plugin_ready() ) {
				return __('Plugin is not ready to use.', 'stock-sync-with-google-sheet-for-woocommerce');
			}

			$data = $this->get_all_products();

			if ( ! $data || count($data) === 0 ) {

				return sprintf(
					'%s <a style="text-decoration:none;" href="%s">%s <i class="ssgs-arrow-right"></i></a>',
					__('No products found!', 'stock-sync-with-google-sheet-for-woocommerce'),
					esc_url(admin_url('edit.php?post_type=product')),
					__('Add New Product', 'stock-sync-with-google-sheet-for-woocommerce')
				);
			}

			$google_sheet = new Sheet();

			$updated = $google_sheet->update_values('A1', $data);

			return wp_validate_boolean( $updated );
		}

		public function prepare_for_batch_update( $product_id, $value, $tag, $now_datetime, $wpdb ) {
			if ( is_object($value) ) {
				$value2 = (array) $value;
			}

			$product_informations = $value2;
			if ( isset($value2['ssgsw_extra_data_info']) ) {
				$product_informations = json_decode($value2['ssgsw_extra_data_info'], true);
				unset($value2['ssgsw_extra_data_info']);
			}
			if ( is_array($product_informations) ) {
				$product_info = serialize($product_informations);
			}
			if ( is_array($value2) ) {
				$value = serialize($value2);
			}
			$query_values = '';
			$check_data = ssgsw_get_product_information_by_id($product_id);
			if ( ! empty($check_data) ) {
				$current_product_information = $check_data[0]['product_current_info'];
				$current_unserialized = unserialize($current_product_information);
				if ( $current_unserialized !== $value2 ) {
					$query_values = $wpdb->prepare(
						'(%d, %s, %s, %s, %s, %s, %s, %s, %s)',
						$product_id,
						$product_info,
						$value,
						$current_product_information,
						$check_data[0]['product_info_previous'],
						$tag,
						$check_data[0]['current_tag'],
						$check_data[0]['previous_tag'],
						$now_datetime
					);
				}
			} else {
				$query_values = $wpdb->prepare(
					"(%d, %s, %s, '', '', %s, '', '', %s)",
					$product_id,
					$product_info,
					$value,
					$tag,
					$now_datetime
				);
			}
			return $query_values;
		}

		public function save_batch_informations( $query_values, $wpdb ) {
			if ( empty( $query_values ) ) {
				return false;
			}
			$query_values = implode(', ', $query_values);
			// Prepare the SQL query for batch insert/update.
			// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter
			$result = $wpdb->query("INSERT INTO {$wpdb->prefix}ssgsw_products 
			(product_id, product_information, product_current_info, product_info_previous, 
			 product_info_previous_2, current_tag, previous_tag, previous_tag_2, date)
			VALUES {$query_values}
			ON DUPLICATE KEY UPDATE 
				product_information = VALUES(product_information),
				product_current_info = VALUES(product_current_info),
				product_info_previous = VALUES(product_info_previous),
				product_info_previous_2 = VALUES(product_info_previous_2),
				current_tag = VALUES(current_tag),
				previous_tag = VALUES(previous_tag),
				previous_tag_2 = VALUES(previous_tag_2),
				date = VALUES(date);");
			// Execute the query and return the result (true if successful, false otherwise).
			return $result !== false;
		}

		public function cron_product_update( array $products = [] ) {
			global $wpdb;
			$column  = new Column();

			foreach ( $products as $data ) {
				$data = (object) $data;
				$product_id = isset($data->ID) && $data->ID > 0 ? $data->ID : null;

				if ( $product_id ) {
					$product_exists = $wpdb->get_var($wpdb->prepare(
						"SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type IN (%s, %s) AND ID = %d",
						'product',
						'product_variation',
						$product_id
					));
					if ( ! $product_exists ) {
						continue;
					}
				}
				$product_data = [];
				if ( isset($data->name) && ! $this->is_parent_only_variation_name( $product_id, $data->name ) ) {
					$product_data['post_title'] = isset($data->name) ? $data->name : '';
				}

				if ( $product_id ) {
					if ( isset($data->post_excerpt) ) {
						$product_data['post_excerpt'] = $data->post_excerpt;
					}
					if ( isset($data->post_content) ) {
						$product_data['post_content'] = $data->post_content;
					}

					if ( isset($data->Status) ) {
						$post_status_sheet = ! empty($data->Status) ? strtolower($data->Status) : 'publish';
						if ( $post_status_sheet === 'pending review' ) {
							$post_status_sheet = 'pending';
						} elseif ( $post_status_sheet === 'published' ) {
							$post_status_sheet = 'publish';
						}

						// Trash fix: use wp_trash_post() so hooks fire and all sheets/sites are cleaned.
						if ( 'trash' === $post_status_sheet && 'trash' !== get_post_status( $product_id ) ) {
							wp_trash_post( $product_id );
							unset( $product_data['post_status'] );
						} else {
							if ( 'trash' === get_post_status( $product_id ) && 'trash' !== $post_status_sheet ) {
								wp_untrash_post( $product_id );
							}
							$product_data['post_status'] = $post_status_sheet;
						}
					}
					if ( isset($data->Status) || isset($data->name) || isset($data->post_excerpt) || isset($data->post_content) ) {
						if ( ( ! isset( $product_data['post_status'] ) || 'trash' !== $product_data['post_status'] ) && ! empty( $product_data ) ) {
							// Security fix: sanitize rich-text columns before this raw write.
							// $wpdb->update() does NO HTML sanitization, so unsanitized post_content
							// /post_excerpt would allow stored XSS. wp_kses_post() keeps the HTML
							// WooCommerce descriptions legitimately use while stripping scripts.
							// Strip tags from the title only when it contains markup, so normal
							// titles (and titles with "&") stay byte-identical to the sheet value
							// and do not trigger re-sync loops, while <script>/on* payloads cannot
							// be stored through products[].name.
							if ( isset( $product_data['post_title'] ) && false !== strpos( $product_data['post_title'], '<' ) ) {
								$product_data['post_title'] = wp_strip_all_tags( $product_data['post_title'] );
							}
							if ( isset( $product_data['post_content'] ) ) {
								$product_data['post_content'] = wp_kses_post( $product_data['post_content'] );
							}
							if ( isset( $product_data['post_excerpt'] ) ) {
								$product_data['post_excerpt'] = wp_kses_post( $product_data['post_excerpt'] );
							}
							$wpdb->update($wpdb->posts, $product_data, array( 'ID' => $product_id ));
						}
					}
				} else {
					continue;
					$product_data['post_type'] = 'product';
					$product_data['post_status'] = 'publish';

					if ( isset($data->post_excerpt) && ! empty($data->post_excerpt) ) {
						$product_data['post_excerpt'] = $data->post_excerpt;
					} else {
						$product_data['post_excerpt'] = 'This is a simple product';
					}
					if ( isset($data->post_content) ) {
						$product_data['post_content'] = $data->post_content;
					}

					$product_id = ssgsw_wp_insert_post($product_data);

					if ( ssgsw_is_atum_plugin_active() ) {
						ssgsw_insert_atum_table($product_id);
					}
					wp_set_object_terms($product_id, 'simple', 'product_type');
					$default_category = get_term_by('name', 'uncategorized', 'product_cat');
					if ( $default_category ) {
						wp_set_object_terms($product_id, $default_category->term_id, 'product_cat');
					}
					update_post_meta($product_id, '_visibility', 'visible');
					update_post_meta($product_id, '_stock_status', 'instock' );
				}

				/*
				 if ( isset( $data->Image ) ) { //phpcs:ignore
					$this->process_google_sheets_image( $product_id, $data->Image ); //phpcs:ignore
				} */

				$pro_fields = [];
				if ( isset( $data->{'Featured image'} ) ) { //phpcs:ignore
					$pro_fields['image'] = $data->{'Featured image'}; //phpcs:ignore
				}
				if ( true === wp_validate_boolean( ssgsw_get_option( 'show_product_gallery', false ) ) ) {
					$pro_fields['gallery'] = true;
				}
				// Ultimate imports these fields (react-conver.md §23.6 #3); nothing happens without it.
				do_action( 'ssgsw_import_pro_fields', $product_id, $data, $pro_fields );

				if ( isset($data->regular_price) || isset($data->sale_price) ) {
					if ( isset($data->regular_price) ) {
						if ( $data->regular_price === '' || $data->regular_price === null ) {
							$regular_price = '';
						} elseif ( is_numeric($data->regular_price) ) {
							$regular_price = wc_format_decimal($data->regular_price);
						} else {
							$regular_price = get_post_meta($product_id, '_regular_price', true);
						}
					} else {
						$regular_price = get_post_meta($product_id, '_regular_price', true);
					}

					if ( isset($data->sale_price) ) {
						if ( $data->sale_price === '' || $data->sale_price === null ) {
							$sale_price = '';
						} elseif ( is_numeric($data->sale_price) ) {
							$sale_price = wc_format_decimal($data->sale_price);
						} else {
							$sale_price = get_post_meta($product_id, '_sale_price', true);
						}
					} else {
						$sale_price = get_post_meta($product_id, '_sale_price', true);
					}

					if ( is_numeric($regular_price) && is_numeric($sale_price) ) {
						if ( $regular_price < $sale_price ) {
						}
					} elseif ( is_numeric($sale_price) && $regular_price === '' ) {
						$sale_price = '';
					}

					$this->update_product_prices($product_id, $data, $regular_price, $sale_price);
				}
				if ( isset($data->category) ) {
					$this->assign_existing_taxonomies_to_product($product_id, $data->category, 'product_cat');
				}
				if ( isset($data->Tags) ) {
					$this->assign_existing_taxonomies_to_product($product_id, $data->Tags, 'product_tag');
				}
				if ( isset($data->Brands) ) {
					$this->assign_existing_taxonomies_to_product($product_id, $data->Brands, 'product_brand');
				}
				if ( isset( $data->sku ) ) {
					update_post_meta( $product_id, '_sku', $data->sku );
				}
				$variable_product = $this->is_variable_product($product_id);
				if ( isset($data->attributes) ) {
					$this->update_product_attributes($product_id, $data->attributes, $variable_product);
				}
				if ( isset($data->stock) ) {
					// Use atomic stock update for consistency
					$this->apply_stock_update_atomically( $product_id, $data->stock );

					// Handle variable product variations separately
					if ( $variable_product ) {
						if ( is_numeric($data->stock) ) {
							$this->variation_product_stock_update_for_numaric_chank($product_id);
						} else {
							// For non-numeric stock status, update variations
							$stock_status = $column->get_stock_status($data->stock, true);
							if ( 'instock' === $stock_status || 'In Stock' === $stock_status ) {
								$this->variation_product_stock_update_for_numaric_chank($product_id);
							}
						}
					}
				}

				$columns = $column->get_all_columns();
				foreach ( $data as $data_key => $data_value ) {
					foreach ( $columns as $key => $value ) {
						if ( $value['label'] === $data_key ) {
							if ( 'meta' === $value['type'] ) {
								if ( ! in_array($value['label'], $this->colleciton_of_meta_columns()) ) {
									if ( ssgsw_check_atum_key_exits($key) ) { //phpcs:ignore
										if ( ssgsw_is_atum_plugin_active() ) {
											ssgsw_update_atum_price($product_id, $key, $data_value);
										}
									} else {
										ssgsw_meta_field_value_save( $product_id, $key, $data_value );
									}
								}
							}
						}
					}
				}

				$this->clear_woocommerce_caches($product_id);
				do_action('ssgsw_after_cron_product_update', $products);

			}
			// $this->save_batch_informations($query_values, $wpdb);
			return true;
		}

		public function chunk_product_update( array $products = [], $first_index = 2, $last_index = 2 ) {

			global $wpdb;
			$column  = new Column();

			$sale_error = 0;
			$status_error = 0;
			$attribute_error = 0;
			$ownership_error = 0; // vendor-fix - Issue 1: count cross-vendor write rejections
			$add_products_from_sheet = wp_validate_boolean(apply_filters('ssgsw_add_products_from_sheet', false)); // Ultimate enables it (react-conver.md §23.6 #6).
			$get_bulk_edit_option = wp_validate_boolean(ssgsw_get_option( 'bulk_edit_option', true));
			$chunk_started = microtime( true );
			$new_sheet = new Sheet();

			// Performance fix: the whole sheet used to be downloaded on every chunk.
			// The Apps Script now sends a `sync_id` per sync run, so one snapshot is
			// reused for all chunks of that run (it is dropped whenever rows are deleted,
			// because that shifts row numbers). Requests without sync_id (older scripts)
			// keep the previous behavior.
			$chunk_body   = ssgsw_get_body();
			$snapshot_key = ! empty( $chunk_body->sync_id ) ? 'ssgsw_snap_' . md5( (string) $chunk_body->sync_id ) : '';
			$sheets_info  = $snapshot_key ? get_transient( $snapshot_key ) : false;
			$snapshot_hit = ! empty( $sheets_info );
			if ( ! $snapshot_hit ) {
				$sheets_info = $new_sheet->get_formula_value();
				if ( empty($sheets_info) ) {
					$sheets_info = $new_sheet->get_formula_value();
				}
				if ( $snapshot_key && ! empty( $sheets_info ) ) {
					set_transient( $snapshot_key, $sheets_info, 15 * MINUTE_IN_SECONDS );
				}
			}
			$sheet_read_ms = round( ( microtime( true ) - $chunk_started ) * 1000 );
			// Built once per chunk; it does not depend on the product (was rebuilt per product).
			$columns = $column->get_all_columns();
			if ( ssgsw_check_action_api() ) {
				$filter_information = ssgsw_get_external_filters();
			} else {
				$filter_information = ssgsw_formating_the_filter_value();
			}
			$sheets_index = ssgsw_format_index_number($sheets_info);
			$collection_of_ids = [];
			$query_values = [];
			$collection_of_delete_row = [];
			$now_date = gmdate('Y-m-d H:i:s');

			// vendor-fix - resolve authenticated vendor ID once for this request
			$chunk_vendor_id = function_exists( 'ssgsw_get_authenticated_vendor_id' ) ? ssgsw_get_authenticated_vendor_id() : 0;

			// Idempotent product creation within one sync run. The Apps Script may resend a
			// chunk after a timeout while this server already finished it, so rows with an
			// empty ID (new products) would be created twice. Remember sheet row => created
			// product for this sync_id and reuse it on a resend (only if the name matches).
			$created_map_key = ! empty( $chunk_body->sync_id ) ? 'ssgsw_created_' . md5( (string) $chunk_body->sync_id ) : '';
			$created_map     = $created_map_key ? get_transient( $created_map_key ) : [];
			$created_map     = is_array( $created_map ) ? $created_map : [];

			foreach ( $products as $data ) {

				$data = (object) $data;
				$product_id = isset($data->ID) && $data->ID > 0 ? $data->ID : null;

				if ( ! $product_id && $created_map_key && isset( $data->index_number, $data->name ) ) {
					$row_key = (int) $data->index_number;
					if ( isset( $created_map[ $row_key ] ) && (string) $created_map[ $row_key ]['name'] === (string) $data->name && get_post_status( $created_map[ $row_key ]['id'] ) ) {
						$product_id = (int) $created_map[ $row_key ]['id']; // treat the resend as an update.
						ssgsw_sync_log( 'create_deduplicated', [ 'row' => $row_key, 'product_id' => $product_id ] );
					}
				}

				if ( $product_id ) {
					$product_exists = $wpdb->get_var($wpdb->prepare(
						"SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type IN (%s, %s) AND ID = %d",
						'product',
						'product_variation',
						$product_id
					));
					if ( ! $product_exists ) {
						continue;
					}

					// vendor-fix - start — Issue 1: per-product ownership check
					if ( function_exists( 'ssgsw_vendor_can_edit_product' ) && ! ssgsw_vendor_can_edit_product( $product_id, $chunk_vendor_id ) ) {
						$ownership_error++;
						continue;
					}
				}
				$product_data = [];
				if ( isset($data->name) && ! $this->is_parent_only_variation_name( $product_id, $data->name ) ) {
					$product_data['post_title'] = isset($data->name) ? $data->name : '';
				}

				if ( $product_id ) {
					$collection_of_ids[] = $product_id;
					if ( isset($data->post_excerpt) ) {
						$product_data['post_excerpt'] = $data->post_excerpt;
					}
					if ( isset($data->post_content) ) {
						$product_data['post_content'] = $data->post_content;
					}

					if ( isset($data->Status) ) {
						$post_status_sheet = ! empty($data->Status) ? strtolower($data->Status) : 'publish';
						if ( $post_status_sheet === 'pending review' ) {
							$post_status_sheet = 'pending';
						} elseif ( $post_status_sheet === 'published' ) {
							$post_status_sheet = 'publish';
						}

						// "Trash" from the sheet, use wp_trash_post()
						if ( 'trash' === $post_status_sheet && 'trash' !== get_post_status( $product_id ) ) {
							wp_trash_post( $product_id );
							unset( $product_data['post_status'] );
						} else {
							if ( 'trash' === get_post_status( $product_id ) && 'trash' !== $post_status_sheet ) {
								wp_untrash_post( $product_id );
							}
							$product_data['post_status'] = $post_status_sheet;
							$post_type = get_post_type($product_id);
							if ( 'product_variation' === $post_type ) {
								$parent_id = ssgsw_get_parent_id_by_child( $product_id );
								if ( $parent_id ) {
									$parent_status = ssgsw_check_post_status($parent_id );
									if ( $parent_status !== $post_status_sheet ) {
										$product_data['post_status'] = $parent_status;
										$status_error++;
									}
								}
							}
						}
					}
					if ( isset($data->Status) || isset($data->name) || isset($data->post_excerpt) || isset($data->post_content) ) {
						if ( ( ! isset( $product_data['post_status'] ) || 'trash' !== $product_data['post_status'] ) && ! empty( $product_data ) ) {
							// Security fix: sanitize rich-text columns before this raw write.
							// $wpdb->update() does NO HTML sanitization, so unsanitized post_content
							// /post_excerpt would allow stored XSS. wp_kses_post() keeps the HTML
							// WooCommerce descriptions legitimately use while stripping scripts.
							// Strip tags from the title only when it contains markup, so normal
							// titles (and titles with "&") stay byte-identical to the sheet value
							// and do not trigger re-sync loops, while <script>/on* payloads cannot
							// be stored through products[].name.
							if ( isset( $product_data['post_title'] ) && false !== strpos( $product_data['post_title'], '<' ) ) {
								$product_data['post_title'] = wp_strip_all_tags( $product_data['post_title'] );
							}
							if ( isset( $product_data['post_content'] ) ) {
								$product_data['post_content'] = wp_kses_post( $product_data['post_content'] );
							}
							if ( isset( $product_data['post_excerpt'] ) ) {
								$product_data['post_excerpt'] = wp_kses_post( $product_data['post_excerpt'] );
							}
							$wpdb->update($wpdb->posts, $product_data, array( 'ID' => $product_id ));
						}
					}
				} else {
					if ( ! $add_products_from_sheet ) {
						continue;
					}
					if ( ! isset($data->name) ) {
						continue;
					}
					$product_data['post_type'] = 'product';
					$product_data['post_status'] = 'publish';

					if ( isset($data->post_excerpt) && ! empty($data->post_excerpt) ) {
						$product_data['post_excerpt'] = $data->post_excerpt;
					} else {
						$product_data['post_excerpt'] = 'This is a simple product';
					}
					if ( isset($data->post_content) ) {
						$product_data['post_content'] = $data->post_content;
					}

					$product_id = ssgsw_wp_insert_post($product_data);

					if ( $created_map_key && $product_id && ! is_wp_error( $product_id ) && isset( $data->index_number ) ) {
						$created_map[ (int) $data->index_number ] = [ 'id' => (int) $product_id, 'name' => (string) $data->name ];
						set_transient( $created_map_key, $created_map, HOUR_IN_SECONDS );
					}

					$collection_of_ids[] = $product_id;
					if ( ssgsw_is_atum_plugin_active() ) {
						ssgsw_insert_atum_table($product_id);
					}
					wp_set_object_terms($product_id, 'simple', 'product_type');
					$default_category = get_term_by('name', 'uncategorized', 'product_cat');
					if ( $default_category ) {
						wp_set_object_terms($product_id, $default_category->term_id, 'product_cat');
					}
					update_post_meta($product_id, '_visibility', 'visible');
					update_post_meta($product_id, '_stock_status', 'instock' );
				}

				// Featured image: check direct payload first, then fall back to ssgsw_extra_data_info
				// The newapp live-edit path only sends edited cells; image formula cells are excluded
				// from the direct payload by the AppScript, but ARE present in ssgsw_extra_data_info.
				$featured_image_value = null;
				if ( isset( $data->Image ) ) {
					$featured_image_value = $data->Image;
				} elseif ( isset( $data->{'Featured image'} ) ) { //phpcs:ignore
					$featured_image_value = $data->{'Featured image'}; //phpcs:ignore
				} elseif ( isset( $data->ssgsw_extra_data_info ) && '' !== $data->ssgsw_extra_data_info ) {
					$extra_data = json_decode( $data->ssgsw_extra_data_info, true );
					if ( is_array( $extra_data ) ) {
						if ( isset( $extra_data['Image'] ) ) {
							$featured_image_value = $extra_data['Image'];
						} elseif ( isset( $extra_data['Featured image'] ) ) {
							$featured_image_value = $extra_data['Featured image'];
						}
					}
				}
				$pro_fields = [];
				if ( null !== $featured_image_value ) {
					$pro_fields['image'] = $featured_image_value;
				} else {
					// Most sheets have no image column; this wrote to the PHP error log for every edited row.
					ssgsw_sync_log( 'chunk_no_featured_image', [ 'product_id' => $product_id ] );
				}
				if ( true === wp_validate_boolean( ssgsw_get_option( 'show_product_gallery', false ) ) ) {
					$pro_fields['gallery'] = true;
				}

				if ( isset( $data->ImageALT ) ) { //phpcs:ignore
					$pro_fields['alt'] = $data->ImageALT; //phpcs:ignore
				}
				if ( isset( $data->Upsell_IDS ) ) { //phpcs:ignore
					$pro_fields['upsell'] = $data->Upsell_IDS; //phpcs:ignore
				}
				if ( isset( $data->Crosssell_IDS ) ) { //phpcs:ignore
					$pro_fields['crosssell'] = $data->Crosssell_IDS; //phpcs:ignore
				}
				if ( isset( $data->CustomBadge ) ) { //phpcs:ignore
					$pro_fields['badge'] = $data->CustomBadge; //phpcs:ignore
				}
				// Ultimate imports these fields (react-conver.md §23.6 #3); nothing happens without it.
				do_action( 'ssgsw_import_pro_fields', $product_id, $data, $pro_fields );
				if ( isset($data->regular_price) || isset($data->sale_price) ) {
					if ( isset($data->regular_price) ) {
						if ( $data->regular_price === '' || $data->regular_price === null ) {
							$regular_price = '';
						} elseif ( is_numeric($data->regular_price) ) {
							$regular_price = wc_format_decimal($data->regular_price);
						} else {
							$regular_price = get_post_meta($product_id, '_regular_price', true);
						}
					} else {
						$regular_price = get_post_meta($product_id, '_regular_price', true);
					}

					if ( isset($data->sale_price) ) {

						if ( $data->sale_price === '' || $data->sale_price === null ) {
							$sale_price = '';
						} elseif ( is_numeric($data->sale_price) ) {
							$sale_price = wc_format_decimal($data->sale_price);
						} else {
							$sale_price = get_post_meta($product_id, '_sale_price', true);
						}
					} else {
						$sale_price = get_post_meta($product_id, '_sale_price', true);
					}

					if ( is_numeric($regular_price) && is_numeric($sale_price) ) {
						if ( $regular_price < $sale_price ) {
							$sale_error++;
						}
					} elseif ( is_numeric($sale_price) && $regular_price === '' ) {
						$sale_error++;
						$sale_price = '';
					}

					$this->update_product_prices($product_id, $data, $regular_price, $sale_price);
				}
				if ( isset($data->category) ) {
					$this->assign_existing_taxonomies_to_product($product_id, $data->category, 'product_cat');
				}
				if ( isset($data->Tags) ) {
					$this->assign_existing_taxonomies_to_product($product_id, $data->Tags, 'product_tag');
				}
				if ( isset($data->Brands) ) {
					$this->assign_existing_taxonomies_to_product($product_id, $data->Brands, 'product_brand');
				}
				if ( isset( $data->sku ) ) {
					$current_sku = get_post_meta( $product_id, '_sku', true );
					if ( $data->sku !== $current_sku ) {
						update_post_meta( $product_id, '_ssgsw_old_sku_temp', $current_sku );
						update_post_meta( $product_id, '_sku', $data->sku );
						do_action( 'ssgsw_product_sku_changed', $product_id, $current_sku, $data->sku );
					} else {
						update_post_meta( $product_id, '_sku', $data->sku );
					}
				}
				$variable_product = $this->is_variable_product($product_id);
				if ( isset($data->attributes) ) {
					$this->update_product_attributes($product_id, $data->attributes, $variable_product);
				}
				if ( isset($data->stock) ) {
					// Use atomic stock update for consistency
					$this->apply_stock_update_atomically( $product_id, $data->stock );

					// Handle variable product variations separately
					if ( $variable_product ) {
						if ( is_numeric($data->stock) ) {
							$this->variation_product_stock_update_for_numaric_chank($product_id, $sheets_info, $sheets_index);
						} else {
							// For non-numeric stock status, update variations
							$stock_status = $column->get_stock_status($data->stock, true);
							if ( 'instock' === $stock_status || 'In Stock' === $stock_status ) {
								$this->variation_product_stock_update_for_numaric_chank($product_id, $sheets_info, $sheets_index);
							}
						}
					}
				}

				foreach ( $data as $data_key => $data_value ) {
					foreach ( $columns as $key => $value ) {
						if ( $value['label'] === $data_key ) {
							if ( 'meta' === $value['type'] ) {
								if ( ! in_array($value['label'], $this->colleciton_of_meta_columns()) ) {
									$is_attribute_column = false;

									if ( strpos($key, 'attribute_') === 0 ) {
										$is_attribute_column = true;
									}
									// 2. Fallback: Check if the key itself matches a registered taxonomy (for Global Attributes without prefix)
									elseif ( taxonomy_exists($key) || taxonomy_exists( 'pa_' . $key ) ) {
										$is_attribute_column = true;
									}

									if ( $is_attribute_column ) {

										$attribute_check = $this->update_single_column_attribute( $product_id, $key, $data_value, $variable_product );
										if ( ! $attribute_check ) {
											$attribute_error++;
										}
									} else {
										if ( ssgsw_check_atum_key_exits($key) ) { //phpcs:ignore
											if ( ssgsw_is_atum_plugin_active() ) {
												ssgsw_update_atum_price($product_id, $key, $data_value);
											}
										} else {
											ssgsw_meta_field_value_save( $product_id, $key, $data_value );
										}
									}
								}
							}
						}
					}
				}

				$this->clear_woocommerce_caches($product_id);

				$batch_table_info = $this->prepare_for_batch_update($product_id, $data, 'Sheet', $now_date, $wpdb);
				if ( $batch_table_info ) {
					$query_values[] = $batch_table_info;
				}

				if ( ! ssgsw_check_filter_conditions($filter_information, $product_id) ) {
					$current_post_status = get_post_status( $product_id );
					if ( 'trash' !== $current_post_status ) {
						$collection_of_delete_row[] = isset($data->index_number) ? $data->index_number : null;
					}
				}

				if ( ! $get_bulk_edit_option ) {
					return false;
				}
			}

			$this->save_batch_informations($query_values, $wpdb);

			$sheet_header = isset($sheets_info[0]) ? $sheets_info[0] : [];

			$column_info = $column->get_columns_no_edit_remove();
			$keys_headers = ssgsw_format_headers_with_sheet_header($sheet_header, $column_info);
			$keys_values = isset($keys_headers[0]) ? $keys_headers[0] : [];

			$delete_count = count($collection_of_delete_row);
			$id_count = count($collection_of_ids);
			$loop_ms      = round( ( microtime( true ) - $chunk_started ) * 1000 ) - $sheet_read_ms;
			$write_start  = microtime( true );
			$rows_deleted = false;

			if ( empty( $sheet_header ) ) {
				// Safety: the sheet could not be read (timeout / API error). Products were
				// updated above, but writing rows back without the header would scramble the
				// column mapping, so leave the sheet untouched for this chunk.
				ssgsw_sync_log( 'sheet_write_skipped_no_header', [ 'first' => $first_index, 'last' => $last_index ] );
			} elseif ( ! empty($collection_of_delete_row) && ( $delete_count === $id_count ) ) {
				$delete = $new_sheet->delete_single_row_batch($first_index, $last_index);
				if ( ! $delete ) {
					$new_sheet->delete_single_row_batch($first_index, $last_index);
				}
				$rows_deleted = true;
			} else if ( !empty($collection_of_delete_row) && ($delete_count != $id_count) ) { //phpcs:ignore
				if ( is_array($collection_of_ids) && ! empty($collection_of_ids) ) {
					$formatted_data = $this->get_formatted_data($collection_of_ids, $sheets_info, false, 0, 0, [ 'product','product_variation' ], false, $keys_values);

					$updated = $new_sheet->update_multiple_row_values($formatted_data, $first_index, $last_index );
					$update_value = wp_validate_boolean( $updated );
					if ( ! $update_value ) {
						$updated = $new_sheet->update_multiple_row_values($formatted_data, $first_index, $last_index );
						$update_value = wp_validate_boolean( $updated );
					}
				}
				$new_sheet->delete_batch_rows($collection_of_delete_row);
				$rows_deleted = true;
			} else {
				if ( is_array($collection_of_ids) && ! empty($collection_of_ids) ) {
					$formatted_data = $this->get_formatted_data($collection_of_ids, $sheets_info, false, 0, 0, [ 'product','product_variation' ], false, $keys_values);

					$updated = $new_sheet->update_multiple_row_values($formatted_data, $first_index, $last_index );
					$update_value = wp_validate_boolean( $updated );
					if ( ! $update_value ) {
						$updated = $new_sheet->update_multiple_row_values($formatted_data, $first_index, $last_index );
						$update_value = wp_validate_boolean( $updated );
					}
				}
			}

			$child_index = [];
			$child_rows  = []; // row number => values, written in one batch call below.

			// Variation rows are written by row number taken from $sheets_index. Two things
			// invalidate those numbers: the snapshot is reused for up to 15 minutes across the
			// chunks of one sync run (the user can sort or insert rows in between), and the
			// delete above has already shifted every row under it in this same request. Writing
			// by a stale number overwrites another product's row, which is why the same ID could
			// appear twice while the row count stayed the same. Re-read the ID column once and
			// use those numbers; if that read fails, skip the variation rows rather than guess.
			$child_rows_unsafe = false;
			$fresh_row_numbers = null;
			if ( $snapshot_hit || $rows_deleted ) {
				$fresh_row_numbers = $this->sheet_row_numbers_by_id( $new_sheet );
				if ( empty( $fresh_row_numbers ) ) {
					$child_rows_unsafe = true;
					ssgsw_sync_log(
						'child_rows_skipped_stale_index',
						[
							'snapshot_hit' => $snapshot_hit,
							'rows_deleted' => $rows_deleted,
						]
					);
				}
			}

			if ( is_array($collection_of_ids) && ! empty($collection_of_ids) ) {
				$last_product_id = end($collection_of_ids);
				$variable_product = $this->is_variable_product($last_product_id);
				if ( $variable_product ) {
					$parent_status = ssgsw_check_post_status($last_product_id);
					$child_product_ids = $this->get_children_id($last_product_id);
					if ( is_array( $child_product_ids ) && ! empty( $child_product_ids ) ) {
						$check_status = false;
						foreach ( $child_product_ids as $child_id ) {
							$child_status = ssgsw_check_post_status($child_id);

							if ( $parent_status !== $child_status ) {
								$check_status = true;
								$this->clear_woocommerce_caches($child_id);
							}
							$this->clear_woocommerce_caches($child_id);
							$index_number_exits = ssgsw_get_index_number_option($child_id, $sheets_index);
							if ( $child_rows_unsafe ) {
								$index_number_exits = false;
							} elseif ( is_array( $fresh_row_numbers ) ) {
								// Trust only the number just read from the sheet.
								$index_number_exits = isset( $fresh_row_numbers[ (string) $child_id ] )
									? $fresh_row_numbers[ (string) $child_id ]
									: false;
							}

							if ( $index_number_exits ) {
								if ( ! ssgsw_check_filter_conditions($filter_information, $child_id) ) {
									$child_index[] = $index_number_exits;
								} else {
									$get_products = $this->get_single_product([ $child_id ], $sheets_info, false);

									// Collected and written in one batch call after the loop (was one
									// Sheets API call per variation). Same row + values as before.
									if ( is_array($get_products) && isset( $get_products[1] ) && is_array( $get_products[1] ) ) {
										$child_rows[ $index_number_exits ] = $get_products[1];
									}
								}
							}
						}
						if ( ! empty( $child_rows ) ) {
							$new_sheet->update_rows_batch( $child_rows );
						}
						if ( ! empty($child_index) ) {
							$new_sheet->delete_batch_rows($child_index);
							$rows_deleted = true;
						}
						if ( $check_status ) {
							ssgsw_batch_update_post_status($parent_status, $child_product_ids);
						}
					}
				}
			}

			// Deleting rows shifts row numbers, so the cached snapshot and the
			// row => created-product map are no longer valid for this sync run.
			if ( $rows_deleted && $snapshot_key ) {
				delete_transient( $snapshot_key );
			}
			if ( $rows_deleted && $created_map_key ) {
				delete_transient( $created_map_key );
			}

			ssgsw_sync_log( 'chunk_done', [
				'first'         => $first_index,
				'last'          => $last_index,
				'rows'          => count( $products ),
				'snapshot_hit'  => $snapshot_hit,
				'sheet_read_ms' => $sheet_read_ms,
				'loop_ms'       => $loop_ms,
				'write_ms'      => round( ( microtime( true ) - $write_start ) * 1000 ),
				'child_rows'    => count( $child_rows ),
				'rows_deleted'  => $rows_deleted,
			] );

			do_action('ssgsw_multistore_after_chunk_product_update', $products, $sheets_info, $first_index, $last_index);

			$sync_mode  = get_option('ssgsw_multi_store_mode_on');
			if ( 'shop_to_sheet' !== $sync_mode ) {
				// Exclude trashed/deleted products from the multistore sync collection.
				// Trashed product IDs have no row in the sheet anymore — passing them
				// downstream causes infinite append loops on connected sites.
				$syncable_ids = array_filter( (array) $collection_of_ids, function ( $id ) {
					$status = get_post_status( $id );
					return $status && 'trash' !== $status;
				} );
				if ( ! empty( $syncable_ids ) ) {
					do_action('ssgsw_collection_of_update_ids', ssgsw_multistore_propagation_ids( $syncable_ids ), false, home_url(), [], false);
				}
			}

			// Clean up _ssgsw_old_sku_temp if cron sync is disabled (meaning sync already ran synchronously).
			$enable_cron_sync = wp_validate_boolean( ssgsw_get_option( 'enable_cron_sync', false ) );
			if ( ! $enable_cron_sync && is_array( $collection_of_ids ) && ! empty( $collection_of_ids ) ) {
				foreach ( $collection_of_ids as $pid ) {
					delete_post_meta( $pid, '_ssgsw_old_sku_temp' );
				}
			}

			unset($collection_of_delete_row);
			unset($products);
			unset($collection_of_ids);
			gc_collect_cycles();
			return [
				'sale_error'      => $sale_error,
				'status_error'    => $status_error,
				'attribute_error' => $attribute_error,
				'ownership_error' => $ownership_error, // vendor-fix - Issue 1: cross-vendor write rejections
			];
		}

		public function update_product_attributes( $product_id, $attributes, $variable_product ) {
			$format_attr = $this->parse_api_attributes($attributes);

			if ( ! ssgsw_get_parent_id_by_child($product_id) ) {
				$this->set_product_attributes_from_api($product_id, $format_attr, $variable_product);
			} else {
				$get_parent_id = ssgsw_get_parent_id_by_child($product_id);

				$this->update_variation_attribute($product_id, $format_attr, $get_parent_id);
			}
		}

		/**
		 * Current sheet row number of every product, read from the ID column.
		 *
		 * One narrow A:A read, used when a cached row index may have shifted (a reused
		 * snapshot, or rows deleted earlier in the same request). Row numbers follow the
		 * same convention as ssgsw_get_index_number_option(): the header is row 1.
		 *
		 * @param Sheet $sheet Sheet to read.
		 * @return array Map of product ID (string) => row number. Empty when the read failed.
		 */
		private function sheet_row_numbers_by_id( $sheet ) {
			if ( ! $sheet instanceof Sheet ) {
				return [];
			}
			$column = $sheet->get_first_columns();
			if ( ! is_array( $column ) || empty( $column ) ) {
				return [];
			}
			$map = [];
			foreach ( $column as $offset => $row ) {
				$id = is_array( $row ) ? ( isset( $row[0] ) ? $row[0] : '' ) : $row;
				$id = trim( (string) $id );
				if ( '' === $id ) {
					continue;
				}
				// First occurrence wins, matching ssgsw_format_index_number().
				if ( ! isset( $map[ $id ] ) ) {
					$map[ $id ] = $offset + 1;
				}
			}
			return $map;
		}

		/**
		 * Whether a sheet Name for a variation is only its parent's title.
		 *
		 * WooCommerce names variations "Parent - Attribute". A row whose Name lost that
		 * suffix must not overwrite the variation's own title.
		 *
		 * @param int    $product_id Product or variation ID.
		 * @param string $name       Name from the sheet.
		 * @return bool
		 */
		private function is_parent_only_variation_name( $product_id, $name ) {
			if ( ! $product_id || 'product_variation' !== get_post_type( $product_id ) ) {
				return false;
			}
			$parent_id = wp_get_post_parent_id( $product_id );
			$name      = trim( (string) $name );
			return $parent_id && '' !== $name && trim( (string) get_post_field( 'post_title', $parent_id ) ) === $name;
		}

		/**
		 * Flag a parent attribute as "used for variations" once a variation sets a value for it.
		 *
		 * @param int    $parent_id      Variable product ID.
		 * @param string $attribute_name Attribute key in _product_attributes.
		 * @return void
		 */
		private function mark_parent_attribute_for_variations( $parent_id, $attribute_name ) {
			$attributes = get_post_meta( $parent_id, '_product_attributes', true );
			if ( is_array( $attributes ) && isset( $attributes[ $attribute_name ] ) && empty( $attributes[ $attribute_name ]['is_variation'] ) ) {
				$attributes[ $attribute_name ]['is_variation'] = 1;
				update_post_meta( $parent_id, '_product_attributes', $attributes );
			}
		}

		public function update_variation_attribute( $variation_id, $attribute_changes, $parent_product_id ) {
			if ( ! $parent_product_id ) {
				return false;
			}
			if ( is_array($attribute_changes) && ! empty($attribute_changes) ) {
				foreach ( $attribute_changes as $attribute_name => $new_value ) {

					if ( strpos($attribute_name, 'pa_') === 0 ) {
						if ( taxonomy_exists($attribute_name) ) {
							// 1. Resolve to Slug (Do NOT Create)
							$term_slug = null;
							$term_val = trim($new_value);

							// Check by Slug
							$term = get_term_by('slug', $term_val, $attribute_name);
							if ( ! $term || is_wp_error($term) ) {
								// Check by Name
								$term = get_term_by('name', $term_val, $attribute_name);
							}

							if ( $term && ! is_wp_error($term) ) {
								$term_slug = $term->slug;
							} else {
								// Term does not exist globally.
								return false;
							}

							if ( $term_slug ) {
								// Strict Parent Validation
								$parent_terms = wp_get_object_terms($parent_product_id, $attribute_name, [ 'fields' => 'slugs' ]);
								if ( ! is_array($parent_terms) ) {
									$parent_terms = [];
								}

								if ( in_array($term_slug, $parent_terms) ) {
									// Success: In Parent -> Update Variation
									$meta_key = 'attribute_' . $attribute_name;
									update_post_meta($variation_id, $meta_key, $term_slug);
									$this->mark_parent_attribute_for_variations( $parent_product_id, $attribute_name );
								} else {
									// FAIL: Not in parent.
									return false;
								}
							}
						}
					} else {
						// Custom (Local) Attribute Handling
						$parent_attributes = get_post_meta($parent_product_id, '_product_attributes', true);
						if ( ! is_array($parent_attributes) ) {
							$parent_attributes = [];
						}

						// Check if this attribute exists in the parent
						if ( isset($parent_attributes[ $attribute_name ]) ) {
							$parent_values = array_map('trim', explode('|', $parent_attributes[ $attribute_name ]['value']));
							if ( in_array($new_value, $parent_values) ) {
								// Success: In Parent -> Update Variation
								$meta_key = 'attribute_' . $attribute_name;
								update_post_meta($variation_id, $meta_key, $new_value);
								$this->mark_parent_attribute_for_variations( $parent_product_id, $attribute_name );
							} else {
								return false;
							}
						} else {
							// Attribute not in parent.
							return false;
						}
					}
				}
			}

			return true;
		}

		public function parse_api_attributes( $api_data ) {
			$attributes = [];
			$pairs = explode(',', $api_data);
			foreach ( $pairs as $pair ) {
				if ( strpos($pair, ':') === false ) {
					continue;
				}
				$parts = explode(':', $pair, 2);
				$key = trim($parts[0]);
				$value = trim($parts[1]);
				$attributes[ $key ] = $value;
			}
			return $attributes;
		}

		public function set_product_attributes_from_api( $product_id, $attributes, $is_variable = 0 ) {

			if ( ! $product_id ) {
				return;
			}
			// $product_attributes = get_post_meta($product_id, '_product_attributes', true);
			// if (!is_array($product_attributes)) {
				$product_attributes = [];
			// }

			foreach ( $attributes as $attribute_name => $values ) {
				$values_array = array_map('trim', explode('|', $values));
				$is_global = strpos($attribute_name, 'pa_') === 0;
				if ( $is_global ) {
					if ( taxonomy_exists($attribute_name) ) {
						$exits_term = [];
						if ( is_array($values_array) && ! empty($values_array) ) {
							foreach ( $values_array as $term ) {
								$term = trim($term);
								if ( term_exists($term, $attribute_name) ) {
									$exits_term[] = $term;
								}
							}
						}
						wp_set_object_terms($product_id, $exits_term, $attribute_name);
					}
				}
				if ( $is_global ) {
					if ( taxonomy_exists($attribute_name) ) {
						$product_attributes[ $attribute_name ] = array(
							'name'         => $attribute_name,
							'value'        => '',
							'position'     => 1,
							'is_visible'   => 1,
							'is_variation' => $is_variable,
							'is_taxonomy'  => $is_global ? 1 : 0,
						);
					}
				} else {

					$product_attributes[ $attribute_name ] = array(
						'name'         => $attribute_name,
						'value'        => implode(' |', $values_array),
						'position'     => 1,
						'is_visible'   => 1,
						'is_variation' => $is_variable,
						'is_taxonomy'  => 0,
					);

				}
			}
			// Serialize the $product_attributes array before saving it
			update_post_meta($product_id, '_product_attributes', $product_attributes);
		}


		public function assign_existing_taxonomies_to_product( $product_id, $taxonomies, $type ) {
			if ( empty($taxonomies) ) {
				return;
			}

			$taxonomy_names = array_map('trim', explode(',', $taxonomies));
			$term_ids = [];

			if ( is_array($taxonomy_names) && ! empty($taxonomy_names) ) {
				foreach ( $taxonomy_names as $tax_name ) {
					if ( empty($tax_name) ) {
						continue;
					}

					// Case-Insensitive Search
					$term = get_term_by('name', $tax_name, $type);

					if ( ! $term || is_wp_error($term) ) {
						// Double check by slug version of name just in case
						$term = get_term_by('slug', sanitize_title($tax_name), $type);
					}

					if ( $term && ! is_wp_error($term) ) {
						$term_ids[] = (int) $term->term_id;
					} else {
						// 2. Term doesn't exist, create it
						$new_term = wp_insert_term($tax_name, $type);

						if ( ! is_wp_error($new_term) && isset($new_term['term_id']) ) {
							$term_ids[] = (int) $new_term['term_id'];
						} elseif ( is_wp_error($new_term) ) {
							// 3. Robust Error Handling (Case where it exists but was missed)
							$existing_term_id = $new_term->get_error_data('term_exists');
							if ( $existing_term_id ) {
								$term_ids[] = (int) $existing_term_id;
							}
						}
					}
				}

				// 4. Assign all found/created IDs to product
				if ( ! empty($term_ids) ) {
					wp_set_object_terms($product_id, $term_ids, $type);
				}
			}
		}


		public function bulk_update( array $products = [], $sync_all_active = false, $product_length = 1, $custom_handle = true ) {
			if ( $product_length > 70 ) {
				$sync_all_active = true;
			}

			$GLOBALS['ssgs_sync_all_products'] = true;
			$column                            = new Column();
			global $wpdb;
			$column  = new Column();
			// Checks if plugin is ready to use.
			$add_products_from_sheet = wp_validate_boolean(apply_filters('ssgsw_add_products_from_sheet', false)); // Ultimate enables it (react-conver.md §23.6 #6).
			$get_bulk_edit_option = wp_validate_boolean(ssgsw_get_option( 'bulk_edit_option', true));
			$sheet = new Sheet();
			$sheets_info = [];
			$sheets_info2 = [];
			$sheets_info3 = [];
			if ( $custom_handle ) {
				if ( ! $sync_all_active ) {
					if ( is_array($products) && ! array_key_exists( 'index_number', $products['0'] ) ) {
						$sheets_info = $sheet->get_formula_value();
					}
					$check_forumla_active = ssgsw_get_option('formula_active', false);
					if ( $check_forumla_active && empty($sheets_info) ) {
						$sheets_info2 = $sheet->get_formula_value();
					}
					if ( is_array($sheets_info) && ! empty($sheets_info) ) {
						$sheets_info3 = $sheets_info;
					}
					if ( is_array($sheets_info2) && ! empty($sheets_info2) ) {
						$sheets_info3 = $sheets_info2;
					}
					if ( is_array($sheets_info3) && empty($sheets_info3) ) {
						$sheets_info3 = $sheet->get_formula_value();
					}
				}
			}

			// vendor-fix - start — Issue 1: resolve authenticated vendor ID once for this request
			$bulk_vendor_id = function_exists( 'ssgsw_get_authenticated_vendor_id' ) ? ssgsw_get_authenticated_vendor_id() : 0;
			$ownership_error = 0;

			foreach ( $products as $data ) {
				$data = (object) $data;
				$product_id = isset($data->ID) && $data->ID > 0 ? $data->ID : null;

				if ( $product_id ) {
					$product_exists = $wpdb->get_var($wpdb->prepare(
						"SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type IN (%s, %s) AND ID = %d",
						'product',
						'product_variation',
						$product_id
					));
					if ( ! $product_exists ) {
						continue;
					}

					// vendor-fix - per-product ownership check
					if ( function_exists( 'ssgsw_vendor_can_edit_product' ) && ! ssgsw_vendor_can_edit_product( $product_id, $bulk_vendor_id ) ) {
						$ownership_error++;
						continue;
					}
				}
				$product_data = array(
					'post_title' => isset($data->name) ? $data->name : '',
					'post_status' => 'publish',
				);
				if ( $this->is_parent_only_variation_name( $product_id, $product_data['post_title'] ) ) {
					unset( $product_data['post_title'] );
				}
				if ( $product_id ) {
					if ( isset($data->post_excerpt) ) {
						$product_data['post_excerpt'] = $data->post_excerpt;
					}
					if ( isset($data->post_content) ) {
						$product_data['post_content'] = $data->post_content;
					}
					// Security fix: sanitize rich-text columns before this raw write.
					// $wpdb->update() does NO HTML sanitization, so unsanitized post_content
					// /post_excerpt would allow stored XSS. wp_kses_post() keeps the HTML
					// WooCommerce descriptions legitimately use while stripping scripts.
					// Strip tags from the title only when it contains markup, so normal
					// titles (and titles with "&") stay byte-identical to the sheet value
					// and do not trigger re-sync loops, while <script>/on* payloads cannot
					// be stored through products[].name.
					if ( isset( $product_data['post_title'] ) && false !== strpos( $product_data['post_title'], '<' ) ) {
						$product_data['post_title'] = wp_strip_all_tags( $product_data['post_title'] );
					}
					if ( isset( $product_data['post_content'] ) ) {
						$product_data['post_content'] = wp_kses_post( $product_data['post_content'] );
					}
					if ( isset( $product_data['post_excerpt'] ) ) {
						$product_data['post_excerpt'] = wp_kses_post( $product_data['post_excerpt'] );
					}
					$wpdb->update($wpdb->posts, $product_data, array( 'ID' => $product_id ));
				} else {
					if ( ! $add_products_from_sheet ) {
						continue;
					}
					if ( ! isset($data->name) ) {
						continue;
					}
					$product_data['post_type'] = 'product';
					if ( isset($data->post_excerpt) && ! empty($data->post_excerpt) ) {
						$product_data['post_excerpt'] = $data->post_excerpt;
					} else {
						$product_data['post_excerpt'] = 'This is a simple product';
					}
					if ( isset($data->post_content) ) {
						$product_data['post_content'] = $data->post_content;
					}

					$product_id = ssgsw_wp_insert_post($product_data);
					if ( ssgsw_is_atum_plugin_active() ) {
						ssgsw_insert_atum_table($product_id);
					}
					wp_set_object_terms($product_id, 'simple', 'product_type');
					$default_category = get_term_by('name', 'uncategorized', 'product_cat');
					if ( $default_category ) {
						wp_set_object_terms($product_id, $default_category->term_id, 'product_cat');
					}
					update_post_meta($product_id, '_visibility', 'visible');
					update_post_meta($product_id, '_stock_status', 'instock' );
				}

				$pro_fields = [];
				if ( isset( $data->Image ) ) { //phpcs:ignore
					$pro_fields['image'] = $data->Image; //phpcs:ignore
				} elseif ( isset( $data->{'Featured image'} ) ) { //phpcs:ignore
					$pro_fields['image'] = $data->{'Featured image'}; //phpcs:ignore
				}
				if ( true === wp_validate_boolean( ssgsw_get_option( 'show_product_gallery', false ) ) ) {
					$pro_fields['gallery'] = true;
				}

				if ( isset( $data->ImageALT ) ) { //phpcs:ignore
					$pro_fields['alt'] = $data->ImageALT; //phpcs:ignore
				}
				if ( isset( $data->Upsell_IDS ) ) { //phpcs:ignore
					$pro_fields['upsell'] = $data->Upsell_IDS; //phpcs:ignore
				}
				if ( isset( $data->Crosssell_IDS ) ) { //phpcs:ignore
					$pro_fields['crosssell'] = $data->Crosssell_IDS; //phpcs:ignore
				}
				if ( isset( $data->CustomBadge ) ) { //phpcs:ignore
					$pro_fields['badge'] = $data->CustomBadge; //phpcs:ignore
				}
				// Ultimate imports these fields (react-conver.md §23.6 #3); nothing happens without it.
				do_action( 'ssgsw_import_pro_fields', $product_id, $data, $pro_fields );
				if ( isset( $data->Brands ) ) { //phpcs:ignore
					$this->assign_existing_taxonomies_to_product( $product_id, $data->Brands, 'product_brand' ); //phpcs:ignore
				}
				$this->update_product_prices($product_id, $data );
				if ( isset( $data->sku ) ) {
					update_post_meta( $product_id, '_sku', $data->sku );
				}
				$variable_product = $this->is_variable_product($product_id);
				if ( isset($data->stock) ) {
					// Use atomic stock update for consistency
					$this->apply_stock_update_atomically( $product_id, $data->stock );

					// Handle variable product variations separately
					if ( $variable_product ) {
						if ( is_numeric($data->stock) ) {
							$this->variation_product_stock_update_for_numaric($product_id, $sheets_info3, $sync_all_active, $custom_handle);
						} else {
							// For non-numeric stock status, update variations
							$stock_status = $column->get_stock_status($data->stock, true);
							if ( 'instock' === $stock_status || 'In Stock' === $stock_status ) {
								$this->variation_product_stock_update_for_numaric($product_id, $sheets_info3, $sync_all_active, $custom_handle);
							}
						}
					}
				}
				$columns = $column->get_all_columns();
				foreach ( $data as $data_key => $data_value ) {
					foreach ( $columns as $key => $value ) {
						if ( $value['label'] === $data_key ) {
							if ( 'meta' === $value['type'] ) {
								if ( ! in_array($value['label'], $this->colleciton_of_meta_columns()) ) {
									if ( ssgsw_check_atum_key_exits($key) ) { //phpcs:ignore
										if ( ssgsw_is_atum_plugin_active() ) {
											ssgsw_update_atum_price($product_id, $key, $data_value);
										}
									} else {
										ssgsw_meta_field_value_save( $product_id, $key, $data_value );
									}
								}
							}
						}
					}
				}

				$this->clear_woocommerce_caches($product_id);
				ssgsw_insert_update_product_information($product_id, $data, 'Sheet');
				if ( ! $sync_all_active ) {
					if ( $custom_handle ) {
						if ( isset($data->ID) && ! empty($data->ID) ) {
							if ( ! empty($sheets_info) ) {
								$dta = $this->batch_update_delete_and_append_for_sheet($data->ID,'update','',$sheets_info);
							} else {
								$this->update_single_product_data_to_sheet($data->index_number, $data->ID, $sheets_info2 );
							}
						} else {
							if ( empty($sheets_info) ) {
								$this->update_single_product_data_to_sheet($data->index_number, $product_id, $sheets_info2 );
							}
						}
					}
					if ( ! $get_bulk_edit_option ) {
						return false;
					}
				}
			}
			if ( $sync_all_active ) {
				$this->sync_all();
			}
			return [
				'sale_error'      => 0,
				'status_error'    => 0,
				'attribute_error' => 0,
				'ownership_error' => $ownership_error,
			];
		}

		public function colleciton_of_meta_columns() {
			return [
				'Stock',
				'Stock Status',
				'Regular price',
				'Sale price',
				'Image',
				'ImageALT',
				'Upsell_IDS',
				'Crosssell_IDS',
				'CustomBadge',
				'SKU',
				'Attributes',
				'Product URL',
				'No of Sales',
			];
		}

		public function variation_product_stock_update_for_numaric_chank( $product_id, $sheets_info = [], $sheets_index = [] ) {
			$child_product_ids = $this->get_children_id($product_id);
			if ( is_array( $child_product_ids ) && ! empty( $child_product_ids ) ) {
				foreach ( $child_product_ids as $child_id ) {
					$manage_stock = get_post_meta( $child_id, '_manage_stock', true );
					if ( 'yes' !== $manage_stock ) {
						update_post_meta($child_id, '_stock_status', 'instock');
					}
				}
			}
		}

		public function variation_product_stock_update_for_numaric_formula( $product_id, $sheets_info, $sheet_index ) {
			$child_product_ids = $this->get_children_id($product_id);
			$sheet = new Sheet();
			if ( is_array( $child_product_ids ) && ! empty( $child_product_ids ) ) {
				foreach ( $child_product_ids as $child_id ) {
					$manage_stock = get_post_meta( $child_id, '_manage_stock', true );
					if ( 'yes' !== $manage_stock ) {
						update_post_meta($child_id, '_stock_status', 'instock');
					}
					$new_range = ssgsw_get_index_number_option($child_id, $sheet_index);
					if ( $new_range ) {
						$get_products = $this->get_single_product([ $child_id ], $sheets_info, false);
						$type = 'update';
						$type2 = 'test';
						$this->variable_product_formating_sync_method($type, $type2, $new_range, $sheet, $sheets_info, $get_products );
					}
				}
			}
		}

		public function variation_product_stock_update_for_zero_formula( $product_id, $data, $sheets_info, $sheets_index ) {
			$sheet = new Sheet();
			$child_product_ids = $this->get_children_id($product_id);
			if ( is_array( $child_product_ids ) && ! empty( $child_product_ids ) ) {
				foreach ( $child_product_ids as $child_id ) {
					$manage_stock = get_post_meta( $child_id, '_manage_stock', true );
					if ( 'yes' !== $manage_stock ) {
						update_post_meta($child_id, '_stock', 0 );
						$backorder_enable = get_post_meta($product_id, '_backorders', true);
						if ( 'yes' != $backorder_enable || ( isset($data->_backorders) && 'yes' != $data->_backorders ) ) { //phpcs:ignore
							update_post_meta($child_id, '_stock_status', 'outofstock');
						} else {
							update_post_meta($child_id, '_stock_status', 'onbackorder');
						}
					}
					$new_range = ssgsw_get_index_number_option($child_id, $sheets_index);
					if ( $new_range ) {
						$get_products = $this->get_single_product([ $child_id ], $sheets_info, false);
						$type = 'update';
						$type2 = 'test';
						$this->variable_product_formating_sync_method($type, $type2, $new_range, $sheet, $sheets_info, $get_products );
					}
				}
			}
		}

		public function variation_product_stock_update_for_numaric( $product_id, $sheets_info = [], $sync_active = false, $custom_handle = true ) {
			$sheet = new Sheet();
			if ( is_array($sheets_info) && empty($sheets_info) ) {
				if ( $custom_handle ) {
					if ( ! $sync_active ) {
						$sheets_info = $sheet->get_formula_value();
					}
				}
			}
			$child_product_ids = $this->get_children_id($product_id);
			if ( is_array( $child_product_ids ) && ! empty( $child_product_ids ) ) {
				foreach ( $child_product_ids as $child_id ) {
					$manage_stock = get_post_meta( $child_id, '_manage_stock', true );
					if ( 'yes' !== $manage_stock ) {
						update_post_meta($child_id, '_stock_status', 'instock');
						if ( $custom_handle ) {
							if ( ! $sync_active ) {
								$get_products = $this->get_single_product([ $child_id ], $sheets_info, false);
								$find_ranges = $this->find_out_range($child_id, $sheets_info, $sheet);
								$type = 'update';
								$type2 = 'test';
								$this->variable_product_formating_sync_method($type, $type2, $find_ranges, $sheet, $sheets_info, $get_products );
							}
						}
					}
				}
			}
		}

		public function variation_product_stock_update_for_zero_chank( $product_id, $data, $sheets_info = [], $sheet_index = [] ) {
			$child_product_ids = $this->get_children_id($product_id);
			if ( is_array( $child_product_ids ) && ! empty( $child_product_ids ) ) {
				foreach ( $child_product_ids as $child_id ) {
					$manage_stock = get_post_meta( $child_id, '_manage_stock', true );
					if ( 'yes' !== $manage_stock ) {
						update_post_meta($child_id, '_stock', 0 );
						$backorder_enable = get_post_meta($product_id, '_backorders', true);
						if ( 'yes' != $backorder_enable || ( isset($data->_backorders) && 'yes' != $data->_backorders ) ) { //phpcs:ignore
							update_post_meta($child_id, '_stock_status', 'outofstock');
						} else {
							update_post_meta($child_id, '_stock_status', 'onbackorder');
						}
					}
				}
			}
		}

		public function variation_product_stock_update_for_zero( $product_id, $data, $sheets_info = [], $sync_active = false, $custom_handle = true ) {
			$sheet = new Sheet();
			if ( is_array($sheets_info) && empty($sheets_info) ) {
				if ( $custom_handle ) {
					if ( ! $sync_active ) {
						$sheets_info = $sheet->get_formula_value();
					}
				}
			}
			$child_product_ids = $this->get_children_id($product_id);
			if ( is_array( $child_product_ids ) && ! empty( $child_product_ids ) ) {
				foreach ( $child_product_ids as $child_id ) {
					$manage_stock = get_post_meta( $child_id, '_manage_stock', true );
					if ( 'yes' !== $manage_stock ) {
						update_post_meta($child_id, '_stock', 0 );
						$backorder_enable = get_post_meta($product_id, '_backorders', true);
						if ( 'yes' != $backorder_enable || ( isset($data->_backorders) && 'yes' != $data->_backorders ) ) { //phpcs:ignore
							update_post_meta($child_id, '_stock_status', 'outofstock');
						} else {
							update_post_meta($child_id, '_stock_status', 'onbackorder');
						}
						if ( $custom_handle ) {
							if ( ! $sync_active ) {
								$get_products = $this->get_single_product([ $child_id ], $sheets_info, false);
								$find_ranges = $this->find_out_range($child_id, $sheets_info, $sheet);
								$type = 'update';
								$type2 = 'test';
								$this->variable_product_formating_sync_method($type, $type2, $find_ranges, $sheet, $sheets_info, $get_products );
							}
						}
					}
				}
			}
		}

		public function is_variable_product( $product_id ) {
			$product = wc_get_product($product_id);
			return $product && $product->is_type('variable');
		}

		public function clear_woocommerce_caches( $product_id ) {
			global $wpdb;
			// Clear WooCommerce transients and specific product options in a single query.
			$wpdb->query( $wpdb->prepare( "
				DELETE FROM {$wpdb->options}
				WHERE option_name LIKE %s
				OR option_name LIKE %s
				OR option_name = %s
				OR option_name = %s
			", '_transient_wc_%', '_transient_timeout_wc_%', "wc_low_stock_{$product_id}", "wc_outofstock_{$product_id}" ) );
		}

		public function update_product_prices( $product_id, $data, $regular_price = '', $sale_price = '' ) {
			if ( ! $regular_price ) {
				if ( isset($data->regular_price) ) {
					if ( $data->regular_price === '' || $data->regular_price === null ) {
						$regular_price = '';
					} elseif ( is_numeric($data->regular_price) ) {
						$regular_price = wc_format_decimal($data->regular_price);
					} else {
						$regular_price = get_post_meta($product_id, '_regular_price', true);
					}
				} else {
					$regular_price = get_post_meta($product_id, '_regular_price', true);
				}
			}

			if ( ! $sale_price ) {
				if ( isset($data->sale_price) ) {
					if ( $data->sale_price === '' || $data->sale_price === null ) {
						$sale_price = '';
					} elseif ( is_numeric($data->sale_price) ) {
						$sale_price = wc_format_decimal($data->sale_price);
					} else {
						$sale_price = get_post_meta($product_id, '_sale_price', true);
					}
				} else {
					$sale_price = get_post_meta($product_id, '_sale_price', true);
				}
			}

			if ( $regular_price === '' ) {
				delete_post_meta($product_id, '_regular_price');
				delete_post_meta($product_id, '_price');
			} else {
				update_post_meta($product_id, '_regular_price', $regular_price);
			}

			if ( $sale_price === '' ) {
				delete_post_meta($product_id, '_sale_price');
				if ( $regular_price !== '' ) {
					update_post_meta($product_id, '_price', $regular_price);
				} else {
					delete_post_meta($product_id, '_price');
				}
			} else {
				if ( $sale_price < $regular_price ) {
					update_post_meta($product_id, '_sale_price', $sale_price);
					update_post_meta($product_id, '_price', $sale_price);
				} else {
					delete_post_meta($product_id, '_sale_price');
					if ( $regular_price !== '' ) {
						update_post_meta($product_id, '_price', $regular_price);
					}
				}
			}
		}

		public function set_product_image_from_url( $product_id, $image_url ) {
			$image_data = ssgsw_safe_remote_get_image($image_url);
			if ( is_wp_error( $image_data ) || 200 !== wp_remote_retrieve_response_code( $image_data ) ) {
				return false;
			}

			$file_extension = pathinfo($image_url, PATHINFO_EXTENSION);
			$allowed_extensions = array( 'jpg', 'jpeg', 'png', 'gif', 'svg' );

			$upload_dir = wp_upload_dir();
			$image_path = $upload_dir['path'] . '/' . basename($image_url);
			$result = wp_upload_bits( sanitize_file_name( basename( $image_url ) ), null, wp_remote_retrieve_body( $image_data ) );
			if ( $result['error'] ) {

				return false;
			}
			$attachment = array(
				'post_mime_type' => 'image/' . strtolower($file_extension),
				'post_title'     => sanitize_file_name(basename($image_url)),
				'post_content'   => '',
				'post_status'    => 'inherit',
			);
			$attachment_id = ssgsw_wp_insert_attachment($attachment, $image_path);
			if ( is_wp_error($attachment_id) ) {

				return false;
			}
			set_post_thumbnail($product_id, $attachment_id);
			update_post_meta($attachment_id, 'ssgsw_original_image_url', $image_url);

			return true;
		}

		public function get_attachment_id_by_url( $image_url ) {
			$attachment_id = attachment_url_to_postid($image_url);
			return $attachment_id;
		}

		/**
		 * Create a media attachment from a remote image URL (does not set featured image).
		 *
		 * @param string $image_url Image URL.
		 * @return int|false Attachment ID or false on failure.
		 */
		public function create_attachment_from_url( $image_url ) {
			$image_data = ssgsw_safe_remote_get_image( $image_url );
			if ( is_wp_error( $image_data ) || 200 !== wp_remote_retrieve_response_code( $image_data ) ) {
				return false;
			}

			$file_extension = pathinfo( $image_url, PATHINFO_EXTENSION );
			$upload_dir     = wp_upload_dir();
			$image_path     = $upload_dir['path'] . '/' . basename( $image_url );
			$result         = wp_upload_bits( sanitize_file_name( basename( $image_url ) ), null, wp_remote_retrieve_body( $image_data ) );
			if ( $result['error'] ) {
				return false;
			}

			$attachment = array(
				'post_mime_type' => 'image/' . strtolower( $file_extension ),
				'post_title'     => sanitize_file_name( basename( $image_url ) ),
				'post_content'   => '',
				'post_status'    => 'inherit',
			);
			$attachment_id = ssgsw_wp_insert_attachment( $attachment, $image_path );
			if ( is_wp_error( $attachment_id ) ) {
				return false;
			}

			update_post_meta( $attachment_id, 'ssgsw_original_image_url', $image_url );
			return $attachment_id;
		}

		public function get_attachment_by_original_image_url( $original_image_url ) {
			$args = array(
				'post_type'      => 'attachment',
				'posts_per_page' => 1,
				'post_status'    => 'inherit',
				'meta_query'     => array(
					array(
						'key'   => 'ssgsw_original_image_url',
						'value' => $original_image_url,
					),
				),
			);

			$attachments = get_posts($args);
			if ( $attachments ) {
				return $attachments[0]->ID;
			}
			return false;
		}

		public function update_single_column_attribute( $product_id, $key, $value, $variable_product ) {
			$is_global = false;
			$attr_key = $key;
			$is_attribute = false;

			// parsing logic
			if ( strpos($key, 'attribute_') === 0 ) {
				$is_attribute = true;
				$slug = str_replace('attribute_', '', $key);
				if ( taxonomy_exists($slug) ) {
					$attr_key = $slug;
					$is_global = true;
				} else {
					$attr_key = $slug;
				}
			} else {
				if ( taxonomy_exists($key) ) {
					$attr_key = $key;
					$is_global = true;
					$is_attribute = true;
				} elseif ( taxonomy_exists( 'pa_' . $key ) ) {
					$attr_key = 'pa_' . $key;
					$is_global = true;
					$is_attribute = true;
				}
			}

			if ( ! $is_attribute ) {
				return false;
			}

			// An empty cell changes nothing (for products and variations alike). It used to
			// attach an empty attribute to every product, flagged "used for variations" on
			// variable products, which gave variations 3+ attributes so WooCommerce dropped
			// the attribute values from their titles ("Parent - Formal" became "Parent").
			if ( '' === trim( str_replace( '|', '', (string) $value ) ) ) {
				return true;
			}

			// Check if child (variation)
			$parent_id = ssgsw_get_parent_id_by_child($product_id);

			if ( $parent_id ) {
				// Delegate to existing variation update logic
				return $this->update_variation_attribute($product_id, [ $attr_key => $value ], $parent_id);
			} else {
				// Parent or Simple Product: Merge logic
				$product_attributes = get_post_meta($product_id, '_product_attributes', true);
				if ( ! is_array($product_attributes) ) {
					$product_attributes = [];
				}

				$values_array = array_map('trim', explode('|', $value));

				// Keep the product's own settings for an attribute it already has. A new attribute
				// is not "used for variations" until a variation row sets a value for it
				// (see update_variation_attribute()).
				$existing_attr = ( isset( $product_attributes[ $attr_key ] ) && is_array( $product_attributes[ $attr_key ] ) ) ? $product_attributes[ $attr_key ] : null;
				$attr_position = $existing_attr && isset( $existing_attr['position'] ) ? $existing_attr['position'] : count( $product_attributes );
				$attr_visible  = $existing_attr && isset( $existing_attr['is_visible'] ) ? $existing_attr['is_visible'] : 1;
				$attr_variation = $existing_attr && isset( $existing_attr['is_variation'] ) ? $existing_attr['is_variation'] : 0;

				if ( $is_global ) {
					// Global Attribute
					$valid_terms = [];
					foreach ( $values_array as $term_val ) {
						$term_val = trim( $term_val );
						if ( empty( $term_val ) ) {
							continue;
						}

						if ( term_exists( $term_val, $attr_key ) ) {
							$valid_terms[] = $term_val;
						} else {
							// Check if term exists by name
							$term_obj = get_term_by( 'name', $term_val, $attr_key );
							if ( $term_obj && ! is_wp_error( $term_obj ) ) {
								$valid_terms[] = $term_obj->slug;
							} else {
								// Term does not exist, create it (User Request: "jeta nai seta make kora global attribute aita and ai khane assing kora")
								$new_term = wp_insert_term( $term_val, $attr_key );
								if ( ! is_wp_error( $new_term ) ) {
									$term_obj = get_term($new_term['term_id'], $attr_key);
									if ( $term_obj && ! is_wp_error($term_obj) ) {
										$valid_terms[] = $term_obj->slug;
									}
								}
							}
						}
					}

					if ( ! empty($valid_terms) ) {
						wp_set_object_terms($product_id, $valid_terms, $attr_key);
					}

					$product_attributes[ $attr_key ] = array(
						'name'         => $attr_key,
						'value'        => '',
						'position'     => $attr_position,
						'is_visible'   => $attr_visible,
						'is_variation' => $attr_variation,
						'is_taxonomy'  => 1,
					);

				} else {
					// Local Attribute
					$product_attributes[ $attr_key ] = array(
						'name'         => ucwords( str_replace( [ '-', '_' ], [ ' ', ' ' ], $attr_key ) ),
						'value'        => implode( ' | ', $values_array ),
						'position'     => $attr_position,
						'is_visible'   => $attr_visible,
						'is_variation' => $attr_variation,
						'is_taxonomy'  => 0,
					);
					// Also save as separate meta for local attributes
					ssgsw_meta_field_value_save( $product_id, 'attribute_' . $attr_key, $value );
				}

				update_post_meta($product_id, '_product_attributes', $product_attributes);
			}

			return true;
		}

	}
}
