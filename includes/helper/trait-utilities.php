<?php //phpcs:ignore
/**
 * Utilities trait.
 *
 * @package StockSyncWithGoogleSheetForWooCommerce
 * @since 1.2.2
 */

// Namespace.
namespace StockSyncWithGoogleSheetForWooCommerce;

// Exit if accessed directly.
defined('ABSPATH') || exit;


if ( ! trait_exists('\StockSyncWithGoogleSheetForWooCommerce\Utilities') ) {

	trait Utilities {
		public function is_development_mode() { //phpcs:ignore
			return defined('WP_DEBUG') && WP_DEBUG;
		}

		public function send_json( $success, $data = null ) { //phpcs:ignore
			$response = [
				'success' => $success,
			];

			if ( $data ) {
				if ( is_array($data) || is_object($data) ) {
					$response['data'] = $data;
				} else {
					$response['message'] = $data;
				}
			}

			wp_send_json($response, 200);
			wp_die();
		}

		public function sanitize( $array ) { //phpcs:ignore
			foreach ( $array as $key => $value ) {
				if ( is_array($value) ) {
					$array[ $key ] = $this->sanitize($value);
				} else {
					$array[ $key ] = sanitize_text_field($value);
				}
			}

			return $array;
		}

		public function get_body() { //phpcs:ignore
			$inputs = json_decode(file_get_contents('php://input'), true);

			if ( is_array($inputs) ) {
				return (object) $this->sanitize($inputs);
			}

			return (object) [];
		}

		public function load_template( $template, $data = [] ) { // phpcs:ignore
			if ( function_exists( 'ssgsw_maybe_render_vendor_react_root' ) && ssgsw_maybe_render_vendor_react_root( $template ) ) {
				return;
			}
			if ( ! is_array($data) ) {
				$data = [];
			}
			if ( file_exists( SSGSW_TEMPLATES . $template . '.php' ) ) {
				include SSGSW_TEMPLATES . $template . '.php';
			}
		}
	}
}//phpcs:ignore