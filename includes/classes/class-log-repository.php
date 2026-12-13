<?php
/**
 * Read-only access to the product change logs shown on the All Logs page.
 *
 * Same query, ordering and formatting as the removed templates/dashboard/log.php (SSGSW_Logs) and
 * the removed Ssgsw_Log_List list table.
 *
 * @package StockSyncWithGoogleSheetForWooCommerce
 */

namespace StockSyncWithGoogleSheetForWooCommerce;

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( __NAMESPACE__ . '\Log_Repository' ) ) {

	/**
	 * Class Log_Repository
	 */
	class Log_Repository {

		/**
		 * One page of logs.
		 *
		 * @param string $search  Product ID search term (LIKE match, as before).
		 * @param string $order   ASC or DESC; ordering is by product_id only.
		 * @param int    $paged   1-based page number.
		 * @return array { items, total_items, total_pages, per_page, paged }
		 */
		public function get_page( $search = '', $order = 'ASC', $paged = 1 ) {
			global $wpdb;

			$per_page = max( 1, (int) get_option( 'ssgsw_per_page', 20 ) );
			$paged    = max( 1, (int) $paged );
			$order    = 'DESC' === strtoupper( (string) $order ) ? 'DESC' : 'ASC';
			$table    = $wpdb->prefix . 'ssgsw_products';

			if ( '' !== $search ) {
				$like  = '%' . $wpdb->esc_like( $search ) . '%';
				$total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE product_id LIKE %s", $like ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
				$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE product_id LIKE %s ORDER BY product_id {$order} LIMIT %d, %d", $like, ( $paged - 1 ) * $per_page, $per_page ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
			} else {
				$total = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
				$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} ORDER BY product_id {$order} LIMIT %d, %d", ( $paged - 1 ) * $per_page, $per_page ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
			}

			$items = [];
			foreach ( (array) $rows as $row ) {
				$items[] = [
					'id'           => isset( $row['id'] ) ? (int) $row['id'] : 0,
					'product_id'   => isset( $row['product_id'] ) ? (int) $row['product_id'] : 0,
					'product_name' => html_entity_decode( get_the_title( $row['product_id'] ?? 0 ), ENT_QUOTES, 'UTF-8' ),
					'current_log'  => $this->format_snapshot( $row['product_current_info'] ?? '', $row['current_tag'] ?? '' ),
					'previous_log' => $this->format_snapshot( $row['product_info_previous'] ?? '', $row['previous_tag'] ?? '' ),
					'earlier_log'  => $this->format_snapshot( $row['product_info_previous_2'] ?? '', $row['previous_tag_2'] ?? '' ),
					'date'         => (string) ( $row['date'] ?? '' ),
				];
			}

			return [
				'items'       => $items,
				'total_items' => $total,
				'total_pages' => (int) ceil( $total / $per_page ),
				'per_page'    => $per_page,
				'paged'       => $paged,
			];
		}

		/**
		 * Turn one stored snapshot into label/value pairs, or plain text when it is not serialized.
		 *
		 * @param mixed  $raw       Stored value.
		 * @param string $reference Tag saved next to the snapshot.
		 * @return array { fields: [ {key, value} ] } or { text }
		 */
		private function format_snapshot( $raw, $reference ) {
			if ( ! is_serialized( $raw ) ) {
				return [ 'text' => is_scalar( $raw ) ? (string) $raw : '' ];
			}

			// Snapshots only hold scalars; never instantiate objects from the database.
			$data = unserialize( $raw, [ 'allowed_classes' => false ] ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize
			if ( ! is_array( $data ) ) {
				return [ 'text' => '' ];
			}

			$data   = [ 'reference' => $reference ] + $data;
			$fields = [];
			foreach ( $data as $key => $value ) {
				if ( 'index_number' === $key ) {
					continue;
				}
				$fields[] = [
					'key'   => ucfirst( (string) $key ),
					'value' => is_scalar( $value ) ? (string) $value : '',
				];
			}

			return [ 'fields' => $fields ];
		}
	}
}
