<?php
/**
 * Sheet class for FlexStock.
 *
 * @package StockSyncWithGoogleSheetForWooCommerce
 * @since 1.0.0
 */

// Namespace.
namespace StockSyncWithGoogleSheetForWooCommerce;

// Exit if accessed directly.
defined('ABSPATH') || exit;

// Use Google API.

if ( ! class_exists('\StockSyncWithGoogleSheetForWooCommerce\Sheet') ) {

	/**
	 * Sheet class for FlexStock.
	 *
	 * @package StockSyncWithGoogleSheetForWooCommerce
	 * @since 1.0.0
	 */
	class Sheet extends Base {
		protected $credentials;
		protected $spreadsheet_url;
		protected $spreadsheet_id;
		protected $sheet_id;
		protected $sheet_tab;

		/**
		 * Whether the last get_formula_value() call failed (as opposed to reading an empty sheet).
		 *
		 * @var bool
		 */
		protected $last_read_failed = false;

		/**
		 * Whether the last failed read is likely to succeed later (timeout, 429, 5xx).
		 *
		 * @var bool
		 */
		protected $last_read_temporary = false;

		/**
		 * Reason for the last failed write, as reported by Google or WordPress.
		 *
		 * @var string
		 */
		protected $last_error = '';

		/**
		 * Whether this object targets the saved spreadsheet, tab and tab ID (not ones set by a caller).
		 * Only then may a corrected tab ID be saved back to the settings.
		 *
		 * @var bool
		 */
		protected $uses_saved_target = true;

		/**
		 * Tab ID this object already confirmed against Google's tab list, or null.
		 *
		 * @var int|null
		 */
		protected $confirmed_sheet_id = null;

		/**
		 * Tab lists this object has already fetched, keyed by spreadsheet ID.
		 *
		 * Verification now runs before every row insert and delete, and those happen in
		 * loops over one Sheet object (ssgsw_delete_sheet_rows(), the variation writes),
		 * so one metadata request per row would make the quota problem this release fixes
		 * worse. Deliberately per object, not static: a shared cache would keep serving a
		 * tab list to a Sheet pointed at another tab or spreadsheet, and would not notice a
		 * tab deleted or renamed between two operations. Failures are never cached.
		 *
		 * @var array<string,array>
		 */
		protected $tab_list_cache = [];

		/**
		 * The spreadsheet's tab list, fetched at most once per request.
		 *
		 * @param object $body_info Request body overrides (REST path).
		 * @return array Tab list, or [] when it could not be read.
		 */
		protected function tab_list_cached( $body_info ) {
			$spreadsheet_id = ( isset( $body_info->spreadsheet_id ) && $body_info->spreadsheet_id )
				? $body_info->spreadsheet_id
				: $this->spreadsheet_id;
			$key = (string) $spreadsheet_id;
			if ( '' === $key ) {
				return $this->get_sheet_tab();
			}
			if ( isset( $this->tab_list_cache[ $key ] ) ) {
				return $this->tab_list_cache[ $key ];
			}
			$tabs = $this->get_sheet_tab();
			if ( ! empty( $tabs ) ) {
				$this->tab_list_cache[ $key ] = $tabs;
			}
			return $tabs;
		}

		/**
		 * Forget the cached tab list, after a change that adds or removes a tab.
		 *
		 * @return void
		 */
		protected function forget_tab_list_cache() {
			$this->tab_list_cache = [];
		}

		/**
		 * Whether the last get_formula_value() call failed.
		 *
		 * Both a failed read and an empty sheet return []. Callers that would append a row
		 * when a product is missing must check this first, or a failed read adds a duplicate.
		 *
		 * @return bool
		 */
		public function last_read_failed() {
			return $this->last_read_failed;
		}

		/**
		 * Whether the last failed read is worth retrying later: a timeout, a 429 or a 5xx.
		 * A 403, a missing tab or missing credentials will fail the same way next time.
		 *
		 * @return bool
		 */
		public function last_read_failure_is_temporary() {
			return $this->last_read_failed && $this->last_read_temporary;
		}

		/**
		 * Reason for the last failed write, or '' when there is none.
		 *
		 * @return string
		 */
		public function get_last_error() {
			return $this->last_error;
		}

		/**
		 * Turn a failed Google API response into a message saying what happened and what to do next.
		 *
		 * Keeps Google's status code in the text so support can tell the causes apart.
		 *
		 * @param array|\WP_Error $response Response from wp_remote_*().
		 * @return string
		 */
		protected function describe_failed_response( $response ) {
			if ( is_wp_error( $response ) ) {
				ssgsw_sync_log( 'google_request_failed', [ 'error' => $response->get_error_message() ] );
				return sprintf(
					/* translators: %s: connection error from WordPress, e.g. a timeout. */
					__( 'Could not reach Google Sheets (%s). Check the server connection, then sync again.', 'stock-sync-with-google-sheet-for-woocommerce' ),
					wp_strip_all_tags( $response->get_error_message() )
				);
			}
			$code    = (int) wp_remote_retrieve_response_code( $response );
			$data    = json_decode( wp_remote_retrieve_body( $response ), true );
			$message = isset( $data['error']['message'] ) ? wp_strip_all_tags( (string) $data['error']['message'] ) : '';
			ssgsw_sync_log(
				'google_request_failed',
				[
					'code'  => $code,
					'error' => $message,
				]
			);

			if ( 429 === $code ) {
				return __( 'Google Sheets is limiting requests right now (Google 429). Wait a minute, then sync again.', 'stock-sync-with-google-sheet-for-woocommerce' );
			}
			if ( 403 === $code && ( false !== stripos( $message, 'has not been used' ) || false !== stripos( $message, 'is disabled' ) ) ) {
				return __( 'The Google Sheets API is turned off for this Google Cloud project (Google 403). Enable the Google Sheets API in Google Cloud Console, then sync again.', 'stock-sync-with-google-sheet-for-woocommerce' );
			}
			if ( 403 === $code ) {
				return __( 'Google Sheets refused access (Google 403). Share the sheet with the service account email as Editor, then sync again.', 'stock-sync-with-google-sheet-for-woocommerce' );
			}
			if ( false !== stripos( $message, 'No grid with id' ) || false !== stripos( $message, 'Unable to parse range' ) ) {
				/* translators: %d: HTTP status code from Google. */
				return sprintf( __( 'The sheet tab was not found (Google %d). Run setup again to reconnect the tab.', 'stock-sync-with-google-sheet-for-woocommerce' ), $code );
			}
			if ( '' !== $message ) {
				/* translators: 1: HTTP status code from Google, 2: Google's error message. */
				return sprintf( __( 'Google Sheets error %1$d: %2$s', 'stock-sync-with-google-sheet-for-woocommerce' ), $code, $message );
			}
			/* translators: %d: HTTP status code. */
			return sprintf( __( 'Google Sheets sent an unexpected response (HTTP %d). Wait a minute, then sync again.', 'stock-sync-with-google-sheet-for-woocommerce' ), $code );
		}

		/**
		 * The ID of the tab a sync writes to, looked up by the tab's name.
		 *
		 * Rows are appended by tab name but cleared by tab ID. A saved ID can point at another tab
		 * (3.18.0 saved 0 when setup could not read the tab list). Clearing by it erased that other
		 * tab, while the sync's own tab was never cleared, so every sync added the catalog again.
		 * When the saved ID is wrong it is corrected, and saved if it came from the settings.
		 *
		 * @param mixed  $sheet_id  Tab ID the caller is about to clear.
		 * @param object $body_info Request body overrides (REST path).
		 * @return int|false Tab ID, or false when it cannot be confirmed (reason in last_error).
		 */
		protected function verified_sheet_id( $sheet_id, $body_info ) {
			if ( isset( $body_info->tab_name ) && $body_info->tab_name ) {
				$tab_name = $body_info->tab_name;
			} elseif ( isset( $body_info->sheet_tab ) && $body_info->sheet_tab ) {
				$tab_name = $body_info->sheet_tab;
			} else {
				$tab_name = $this->sheet_tab;
			}
			// A REST request (multi-store child sync) can name another spreadsheet or tab. Its tab ID
			// belongs to that target, never to this site's settings.
			$overridden = false;
			foreach ( [ 'spreadsheet_id', 'tab_name', 'sheet_tab', 'sheet_id' ] as $field ) {
				if ( isset( $body_info->$field ) && '' !== (string) $body_info->$field ) {
					$overridden = true;
				}
			}
			// Setup has just read the tab list and saved this ID; skip a second lookup.
			if ( ! $overridden && null !== $this->confirmed_sheet_id && (string) $this->confirmed_sheet_id === (string) $sheet_id ) {
				return (int) $sheet_id;
			}

			$tabs = $this->tab_list_cached( $body_info );
			if ( empty( $tabs ) ) {
				if ( '' === $this->last_error ) {
					$this->last_error = __( 'Could not load the spreadsheet tab list. Wait a minute, then sync again.', 'stock-sync-with-google-sheet-for-woocommerce' );
				}
				return false;
			}

			$found = null;
			$exact = false;
			foreach ( $tabs as $tab ) {
				if ( isset( $tab['properties']['title'], $tab['properties']['sheetId'] ) && (string) $tab['properties']['title'] === (string) $tab_name ) {
					$found = (int) $tab['properties']['sheetId'];
					$exact = true;
					break;
				}
			}
			if ( null === $found ) {
				// Google tab titles are unique ignoring case, so a case or space difference is the same tab.
				foreach ( $tabs as $tab ) {
					if ( isset( $tab['properties']['title'], $tab['properties']['sheetId'] ) && 0 === strcasecmp( trim( (string) $tab['properties']['title'] ), trim( (string) $tab_name ) ) ) {
						$found = (int) $tab['properties']['sheetId'];
						break;
					}
				}
			}
			if ( null === $found ) {
				ssgsw_sync_log( 'clear_skipped_tab_missing', [ 'tab' => $tab_name ] );
				$this->last_error = __( 'The sheet tab was not found. Run setup again to reconnect the tab.', 'stock-sync-with-google-sheet-for-woocommerce' );
				return false;
			}

			if ( (string) $found !== (string) $sheet_id ) {
				ssgsw_sync_log(
					'sheet_id_corrected',
					[
						'saved'  => $sheet_id,
						'actual' => $found,
						'tab'    => $tab_name,
					]
				);
				// Save only a certain match for this site's own tab.
				if ( $exact && $this->uses_saved_target && ! $overridden ) {
					$this->sheet_id = $found;
					ssgsw_update_option( 'sheet_id', $found );
				}
			}
			if ( $exact && ! $overridden ) {
				$this->confirmed_sheet_id = $found;
			}
			return $found;
		}

		public function __construct( $sheet_id = null, $sheet_tab = null, $user_id = null ) {
			if ( ssgsw()->is_plugin_ready() === false ) {
				throw new \Exception('Plugin is not ready to use.');
			}
			$this->credentials = ssgsw_get_option('credentials', false, $user_id);
			$this->spreadsheet_url = ssgsw_get_option('spreadsheet_url', false, $user_id);

			$this->spreadsheet_id = $sheet_id ?? ssgsw_get_option('spreadsheet_id', false, $user_id);

			if ( ! $this->spreadsheet_id ) {
				// Parse Spreadsheet ID from URL using regex.
				if ( ! empty($this->spreadsheet_url) && is_string($this->spreadsheet_url) ) {
					preg_match('/spreadsheets\/d\/([a-zA-Z0-9-_]+)/', $this->spreadsheet_url, $matches);
					$this->spreadsheet_id = $matches[1] ?? null;
				} else {
					$this->spreadsheet_id = null;
				}
			}
			$this->sheet_tab = $sheet_tab ?? ssgsw_get_option('sheet_tab', false, $user_id);
			$this->sheet_id  = ssgsw_get_option('sheet_id', 0, $user_id );
			$this->uses_saved_target = null === $sheet_id && null === $sheet_tab && null === $user_id;
		}

		public function setID( $spreadsheet_id = null ) {
			if ( $spreadsheet_id ) {
				$this->spreadsheet_id    = $spreadsheet_id;
				$this->uses_saved_target = false;
			}

			return $this;
		}

		public function setTab( $sheet_tab = null ) {
			if ( $sheet_tab ) {
				$this->sheet_tab         = $sheet_tab;
				$this->uses_saved_target = false;
			}

			return $this;
		}

		public function setSheetID( $sheet_id = null ) {
			// 0 is a real tab ID (the first tab of a new spreadsheet). Ignoring it kept the main
			// store's ID, so clears hit the wrong tab. '' / null / false still mean "not set".
			if ( is_numeric( $sheet_id ) ) {
				$this->sheet_id          = (int) $sheet_id;
				$this->uses_saved_target = false;
			}

			return $this;
		}

		protected function generate_access_token() {
			try {
				$credentials = $this->credentials;
				if ( is_array( $credentials ) ) {
					if ( ! array_key_exists( 'client_email', $credentials ) ) {
						return false;
					}
					if ( ! array_key_exists( 'private_key', $credentials ) ) {
						return false;
					}
					$client_email = $credentials['client_email'];
					$private_key = $credentials['private_key'];
					$now = time() - 300;
					$exp = $now + 3600;
					$payload = wp_json_encode(
						[
							'iss' => $client_email,
							'aud' => 'https://oauth2.googleapis.com/token',
							'iat' => $now,
							'exp' => $exp,
							'scope' => 'https://www.googleapis.com/auth/spreadsheets',
						]
					);

					$header = wp_json_encode([
						'alg' => 'RS256',
						'typ' => 'JWT',
					]);

					$base64_url_header = str_replace([ '+', '/', '=' ], [ '-', '_', '' ], base64_encode($header));
					$base64_url_payload = str_replace([ '+', '/', '=' ], [ '-', '_', '' ], base64_encode($payload));

					$signature = '';
					openssl_sign($base64_url_header . '.' . $base64_url_payload, $signature, $private_key, 'SHA256');
					$base64_url_signature = str_replace([ '+', '/', '=' ], [ '-', '_', '' ], base64_encode($signature));

					$jwt = $base64_url_header . '.' . $base64_url_payload . '.' . $base64_url_signature;

					$token_url = 'https://oauth2.googleapis.com/token';
					$body = [
						'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
						'assertion' => $jwt,
					];

					$response = wp_remote_post(
						$token_url, [
							'body' => $body,
						]
					);

					$response_body = wp_remote_retrieve_body($response);
					$token_data = json_decode($response_body, true);
					if ( is_array($token_data) ) {
						if ( array_key_exists( 'access_token', $token_data ) ) {
							$access_token = $token_data['access_token'];
							return $access_token;
						}
					}
					return false;
				} else {
					return false;
				}
			} catch ( \Exception $e ) {
				return false;
			}
		}

		public function get_token() {
			// Performance fix: a Google service-account access token is valid for ~1 hour,
			// but get_token() is called by ~25 sheet operations (some inside per-row loops).
			// Regenerating it (JWT sign + network round-trip to oauth2.googleapis.com) on
			// every call added dozens of blocking HTTP calls per sync request, which pushed
			// the request past max_execution_time (120s) and surfaced in Apps Script as
			// "Something went wrong". Cache the token per service account and reuse it.
			$credentials = $this->credentials;
			$cache_key   = '';
			if ( is_array( $credentials ) && ! empty( $credentials['client_email'] ) ) {
				// Security: key the cache on the FULL credentials (email + private key),
				// not just the email. Keying on email alone let a vendor who saved the
				// admin's service-account email (with any key) read the admin's cached
				// token. Including the private key puts each distinct credential set in
				// its own slot, so one tenant can never read another's cached token.
				$private_key = isset( $credentials['private_key'] ) ? $credentials['private_key'] : '';
				$cache_key   = 'ssgsw_gtoken_' . md5( $credentials['client_email'] . '|' . $private_key );
				$cached    = get_transient( $cache_key );
				if ( ! empty( $cached ) ) {
					return $cached;
				}
			}

			$new_token = $this->generate_access_token();
			if ( ! $new_token ) {
				// One retry for a transient network hiccup.
				$new_token = $this->generate_access_token();
			}

			if ( $new_token && $cache_key ) {
				// Token lives 3600s; cache for 50 min to leave a safety margin.
				set_transient( $cache_key, $new_token, 50 * MINUTE_IN_SECONDS );
			}

			return $new_token;
		}

		/**
		 * Get values from Google Sheet by range using wp_remote_post.
		 *
		 * @param string $range Range.
		 * @param string $dimension Dimension.
		 * @param string $sheet_tab Sheet Tab.
		 * @return array|false An array of values or false if there's an error.
		 */
		public function get_values( $range = null, $dimension = 'ROWS', $sheet_tab = null ) {

			if ( ! $range ) {
				return false;
			}

			if ( ! $sheet_tab ) {
				$sheet_tab = $this->sheet_tab;
			} else {
				$this->sheet_tab = $sheet_tab;
			}

			$url = 'https://sheets.googleapis.com/v4/spreadsheets/' . $this->spreadsheet_id . '/values/' . urlencode($sheet_tab . '!' . $range);
			$args = [
				'method' => 'GET',
				'headers' => [
					'Authorization' => 'Bearer ' . $this->get_token(),
				],
				'timeout' => 300,
			];

			$response = wp_remote_request($url, $args);

			if ( is_wp_error($response) ) {
				return false;
			}
			$response_body = wp_remote_retrieve_body($response);
			$response_data = json_decode($response_body, true);
			if ( isset( $response_data['values'] ) ) {
				return $response_data['values'];
			}
			return false;
		}

		public function get_first_columns() {

			$url = 'https://sheets.googleapis.com/v4/spreadsheets/' . $this->spreadsheet_id . '/values/' . urlencode($this->sheet_tab . '!A:A');
			$args = [
				'method' => 'GET',
				'headers' => [
					'Authorization' => 'Bearer ' . $this->get_token(),
				],
				'timeout' => 300,
			];
			$response = wp_remote_request($url, $args);
			if ( is_wp_error( $response ) ) {
				return [];
			}
			$response_body = wp_remote_retrieve_body($response);
			$response_data = json_decode($response_body, true);
			if ( isset( $response_data['values'] ) ) {
				return $response_data['values'];
			}
			return [];
		}

		public function update_single_row_values( $row_number = null, $values = null, $dimension = null ) {
			if ( ! $row_number || ! $values ) {
				return false;
			}

			$url = 'https://sheets.googleapis.com/v4/spreadsheets/' . $this->spreadsheet_id . '/values/' . urlencode($this->sheet_tab . '!' . $row_number . ':' . $row_number) . '?valueInputOption=USER_ENTERED';
			$args = array(
				'method' => 'PUT',
				'headers' => array(
					'Authorization' => 'Bearer ' . $this->get_token(),
					'Content-Type' => 'application/json',
				),
				'body' => wp_json_encode(array(
					'values' => [ $values ],
				)),
				'timeout' => 300,
			);

			$response = wp_remote_request($url, $args);

			if ( is_wp_error($response) ) {
				return false;
			}

			$response_body = wp_remote_retrieve_body($response);
			$response_data = json_decode($response_body, true);
			if ( isset($response_data['updatedRows']) && $response_data['updatedRows'] > 0 ) {
				return true;
			} else {
				return false;
			}
		}

		public function insert_data_into_google_sheet( $start_index, $data ) {

			// Rows are addressed by tab ID here but appended by tab name elsewhere. A saved ID
			// left wrong by 3.18.0 (0 = the spreadsheet's first tab) would insert into the
			// user's own tab. Confirm the ID against the tab's name first, and write nothing
			// when it cannot be confirmed.
			$body_info = ( defined('DOING_AJAX') && DOING_AJAX ) ? (object) array() : ssgsw_get_body();
			$sheet_id  = $this->verified_sheet_id( $this->sheet_id, $body_info );
			if ( false === $sheet_id ) {
				ssgsw_sync_log( 'insert_skipped_unverified_tab', [ 'row' => $start_index ] );
				return false;
			}

			$insert_url = 'https://sheets.googleapis.com/v4/spreadsheets/' . $this->spreadsheet_id . ':batchUpdate';
			$rows = array();

			foreach ( $data as $row ) {
				$row_data = array();
				foreach ( $row as $cell ) {
					$row_data[] = array( 'userEnteredValue' => array( 'stringValue' => (string) $cell ) );
				}
				$rows[] = array( 'values' => $row_data );
			}

			$body = array(
				'requests' => array(
					array(
						'insertDimension' => array(
							'range' => array(
								'sheetId' => $sheet_id,
								'dimension' => 'ROWS',
								'startIndex' => $start_index - 1,
								'endIndex' => $start_index,
							),
							'inheritFromBefore' => false,
						),
					),
					// Set values for the newly inserted rows.
					array(
						'updateCells' => array(
							'rows' => $rows,
							'range' => array(
								'sheetId' => $sheet_id,
								'startRowIndex' => $start_index - 1,
								'endRowIndex' => $start_index,
							),
							'fields' => 'userEnteredValue',
						),
					),
				),
			);

			// Set up the request to insert the rows and update values
			$insert_args = array(
				'method'  => 'POST',
				'headers' => array(
					'Authorization' => 'Bearer ' . $this->get_token(),
					'Content-Type'  => 'application/json',
				),
				'body'    => wp_json_encode($body),
				'timeout' => 300,
			);
			$insert_response = wp_remote_request($insert_url, $insert_args);
			if ( is_wp_error($insert_response) ) {
				return false;
			} else {
				$response_code = wp_remote_retrieve_response_code($insert_response);
				if ( $response_code === 200 || $response_code === 204 ) {
					return true;
				} else {
					return false;
				}
			}
		}


		public function getColumnLetter( $column_number ) {

			$letters = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ';
			$column_letter = '';

			while ( $column_number > 0 ) {
				$column_number--;
				$column_letter = $letters[ $column_number % 26 ] . $column_letter;
				$column_number = intval($column_number / 26);
			}

			return $column_letter;
		}

		public function delete_batch_rows( $row_numbers ) {

			$body_info = ( defined('DOING_AJAX') && DOING_AJAX ) ? (object) array() : ssgsw_get_body(); // security: honor request-body sheet/token overrides only on the authenticated REST path, never on AJAX (prevents a vendor overriding the target sheet).
			if ( isset($body_info->access_token) && $body_info->access_token ) {
				$access_token = $body_info->access_token;
			} else {
				$access_token = $this->get_token();
			}
			if ( isset($body_info->spreadsheet_id) && $body_info->spreadsheet_id ) {
				$spreadsheet_id = $body_info->spreadsheet_id;

			} else {
				$spreadsheet_id = $this->spreadsheet_id;
			}
			if ( isset($body_info->sheet_id) && $body_info->sheet_id ) {
				$sheet_id = $body_info->sheet_id;

			} else {
				$sheet_id = $this->sheet_id;
			}

			if ( empty($row_numbers) ) {
				return false;  // If no rows are passed, return false.
			}

			// Confirm the tab ID against the tab's name before deleting rows by it. A saved ID
			// left wrong by 3.18.0 (0 = the spreadsheet's first tab) would delete the user's own
			// rows. Delete nothing when the tab cannot be confirmed.
			$verified = $this->verified_sheet_id( $sheet_id, $body_info );
			if ( false === $verified ) {
				ssgsw_sync_log( 'delete_batch_skipped_unverified_tab', [ 'tab_id' => $sheet_id ] );
				return false;
			}
			$sheet_id = $verified;

			// Sort the row numbers in descending order to avoid index shifting issues when deleting
			rsort($row_numbers);

			// Create the requests for each row to delete
			$requests = array();

			foreach ( $row_numbers as $row_number ) {
				if ( ! $row_number ) {
					continue;  // Skip invalid row numbers
				}

				// Create the delete request for the row
				$requests[] = array(
					'deleteDimension' => array(
						'range' => array(
							'sheetId' => $sheet_id,
							'dimension' => 'ROWS',
							'startIndex' => $row_number - 1, // Google Sheets API expects zero-based index
							'endIndex' => $row_number, // For deleting a single row
						),
					),
				);
			}

			// If there are no valid requests, return false
			if ( empty($requests) ) {
				return false;
			}

			// Prepare the API request URL
			$url = 'https://sheets.googleapis.com/v4/spreadsheets/' . $spreadsheet_id . ':batchUpdate';

			// Prepare the API arguments
			$args = array(
				'method' => 'POST',
				'headers' => array(
					'Authorization' => 'Bearer ' . $access_token,
					'Content-Type' => 'application/json',
				),
				'body' => wp_json_encode(array(
					'requests' => $requests,
				)),
				'timeout' => 300,
			);

			// Send the request to the Google Sheets API
			$response = wp_remote_request($url, $args);

			// Check for errors in the request
			if ( is_wp_error($response) ) {
				return false;
			}

			// Get the response code
			$response_code = wp_remote_retrieve_response_code($response);

			// If the response code is 200 (OK), return true, else return false
			if ( 200 === $response_code ) {
				return true;
			} else {
				return false;
			}
		}

		public function update_single_cell( $row_number, $col_number, $value ) {

			if ( ! $row_number || ! $col_number ) {
				return false;
			}

			$col_letter = $this->getColumnLetter( $col_number );
			$cell_ref   = $col_letter . $row_number;
			$range      = urlencode( $this->sheet_tab . '!' . $cell_ref . ':' . $cell_ref );
			$url        = 'https://sheets.googleapis.com/v4/spreadsheets/' . $this->spreadsheet_id . '/values/' . $range . '?valueInputOption=USER_ENTERED';

			$args = [
				'method'  => 'PUT',
				'headers' => [
					'Authorization' => 'Bearer ' . $this->get_token(),
					'Content-Type'  => 'application/json',
				],
				'body'    => wp_json_encode( [
					'values' => [ [ $value ] ],
				] ),
				'timeout' => 30,
			];

			$response = wp_remote_request( $url, $args );
			if ( is_wp_error( $response ) ) {
				return false;
			}
			$response_data = json_decode( wp_remote_retrieve_body( $response ), true );
			return isset( $response_data['updatedCells'] ) && $response_data['updatedCells'] > 0;
		}

		/**
		 * Delete single row value using wp_remote_post.
		 *
		 * @param int $row_number Row number to delete (starting from 1).
		 * @return bool
		 */
		public function delete_single_row( $row_number = 2, $sheet_id_ob = null ) {
			if ( ! $row_number ) {
				return false;
			}

			$body_info = ( defined('DOING_AJAX') && DOING_AJAX ) ? (object) array() : ssgsw_get_body(); // security: honor request-body sheet/token overrides only on the authenticated REST path, never on AJAX (prevents a vendor overriding the target sheet).
			if ( isset($body_info->access_token) && $body_info->access_token ) {
				$access_token = $body_info->access_token;
			} else {
				$access_token = $this->get_token();
			}
			if ( isset($body_info->spreadsheet_id) && $body_info->spreadsheet_id ) {
				$spreadsheet_id = $body_info->spreadsheet_id;

			} else {
				$spreadsheet_id = $this->spreadsheet_id;
			}
			if ( $sheet_id_ob !== null && $sheet_id_ob !== '' ) {
				$sheet_id = $sheet_id_ob;
			} else if ( isset($body_info->sheet_id) && $body_info->sheet_id ) {
				$sheet_id = $body_info->sheet_id;

			} else {
				$sheet_id = $this->sheet_id;
			}

			// Confirm the tab ID against the tab's name before deleting rows by it. A saved ID
			// left wrong by 3.18.0 (0 = the spreadsheet's first tab) would delete the user's own
			// rows. Delete nothing when the tab cannot be confirmed.
			$verified = $this->verified_sheet_id( $sheet_id, $body_info );
			if ( false === $verified ) {
				ssgsw_sync_log( 'delete_row_skipped_unverified_tab', [ 'tab_id' => $sheet_id ] );
				return false;
			}
			$sheet_id = $verified;

			$url = 'https://sheets.googleapis.com/v4/spreadsheets/' . $spreadsheet_id . ':batchUpdate';

			$request = array(
				'deleteDimension' => array(
					'range' => array(
						'sheetId' => $sheet_id,
						'dimension' => 'ROWS',
						'startIndex' => $row_number - 1,
						'endIndex' => $row_number,
					),
				),
			);

			$args = array(
				'method' => 'POST',
				'headers' => array(
					'Authorization' => 'Bearer ' . $access_token,
					'Content-Type' => 'application/json',
				),
				'body' => wp_json_encode(array(
					'requests' => array( $request ),
				)),
				'timeout' => 300,
			);

			$response = wp_remote_request($url, $args);

			if ( is_wp_error($response) ) {
				return false;
			}

			$response_code = wp_remote_retrieve_response_code($response);

			if ( 200 === $response_code ) {
				return true;
			} else {
				return false;
			}
		}
		/**
		 * Delete single row value using wp_remote_post.
		 *
		 * @param int $row_number Row number to delete (starting from 1).
		 * @return bool
		 */
		public function delete_single_row_batch( $row_number, $end_index, $sheet_id_ob = null ) {

			if ( ! $row_number ) {
				return false;
			}
			if ( ! $end_index ) {
				$end_index = $row_number;
			}
			$body_info = ( defined('DOING_AJAX') && DOING_AJAX ) ? (object) array() : ssgsw_get_body(); // security: honor request-body sheet/token overrides only on the authenticated REST path, never on AJAX (prevents a vendor overriding the target sheet).
			if ( isset($body_info->access_token) && $body_info->access_token ) {
				$access_token = $body_info->access_token;
			} else {
				$access_token = $this->get_token();
			}
			if ( isset($body_info->spreadsheet_id) && $body_info->spreadsheet_id ) {
				$spreadsheet_id = $body_info->spreadsheet_id;

			} else {
				$spreadsheet_id = $this->spreadsheet_id;
			}
			if ( $sheet_id_ob !== null && $sheet_id_ob !== '' ) {
				$sheet_id = $sheet_id_ob;
			} else if ( isset($body_info->sheet_id) && $body_info->sheet_id ) {
				$sheet_id = $body_info->sheet_id;

			} else {
				$sheet_id = $this->sheet_id;
			}

			// Confirm the tab ID against the tab's name before deleting rows by it. A saved ID
			// left wrong by 3.18.0 (0 = the spreadsheet's first tab) would delete the user's own
			// rows. Delete nothing when the tab cannot be confirmed.
			$verified = $this->verified_sheet_id( $sheet_id, $body_info );
			if ( false === $verified ) {
				ssgsw_sync_log( 'delete_row_batch_skipped_unverified_tab', [ 'tab_id' => $sheet_id ] );
				return false;
			}
			$sheet_id = $verified;

			$url = 'https://sheets.googleapis.com/v4/spreadsheets/' . $spreadsheet_id . ':batchUpdate';

			$request = array(
				'deleteDimension' => array(
					'range' => array(
						'sheetId' => $sheet_id,
						'dimension' => 'ROWS',
						'startIndex' => $row_number - 1,
						'endIndex' => $end_index,
					),
				),
			);

			$args = array(
				'method' => 'POST',
				'headers' => array(
					'Authorization' => 'Bearer ' . $access_token,
					'Content-Type' => 'application/json',
				),
				'body' => wp_json_encode(array(
					'requests' => array( $request ),
				)),
				'timeout' => 300,
			);

			$response = wp_remote_request($url, $args);

			if ( is_wp_error($response) ) {
				return false;
			}

			$response_code = wp_remote_retrieve_response_code($response);

			if ( 200 === $response_code ) {
				return true;
			} else {
				return false;
			}
		}

		public function append_new_row( $data, $type = 'test' ) {

			if ( ! $data ) {
				return false;
			}
			try {
				$body_info = ( defined('DOING_AJAX') && DOING_AJAX ) ? (object) array() : ssgsw_get_body(); // security: honor request-body sheet/token overrides only on the authenticated REST path, never on AJAX (prevents a vendor overriding the target sheet).
				if ( isset($body_info->access_token) && $body_info->access_token ) {
					$access_token = $body_info->access_token;
				} else {
					$access_token = $this->get_token();
				}
				if ( isset($body_info->spreadsheet_id) && $body_info->spreadsheet_id ) {
					$spreadsheet_id = $body_info->spreadsheet_id;

				} else {
					$spreadsheet_id = $this->spreadsheet_id;
				}
				if ( isset($body_info->tab_name) && $body_info->tab_name ) {
					$sheet_name = $body_info->tab_name;
				} elseif ( isset($body_info->sheet_tab) && $body_info->sheet_tab ) {
					$sheet_name = $body_info->sheet_tab;
				} else {
					$sheet_name = $this->sheet_tab;
				}

				$api_url = "https://sheets.googleapis.com/v4/spreadsheets/{$spreadsheet_id}/values/{$sheet_name}:append?valueInputOption=USER_ENTERED";
				$data = array(
					'values' => [ $data ],
				);
				$request_data = array(
					'majorDimension' => 'ROWS',
					'values' => $data['values'],
				);
				$headers = array(
					'Authorization' => "Bearer {$access_token}",
					'Content-Type' => 'application/json',
				);

				// Make the API request
				$response = wp_remote_post(
					$api_url, array(
						'headers' => $headers,
						'body' => wp_json_encode($request_data),
						'timeout' => 300,
					)
				);
				$response_body = wp_remote_retrieve_body( $response );
				$response_data = json_decode( $response_body, true );
				if ( isset( $response_data['updates']['updatedRows'] ) ) {
					$updated_range = $response_data['updates']['updatedRange'];
					$row_index = ssgsw_extract_row_number($updated_range);
					if ( $row_index ) {
						return $row_index;
					}
					return $row_index;
				}
				return false;
			} catch ( \Throwable $error ) {
				return false;
			}
		}

		public function batch_update_rows( array $updates ) {

			if ( empty( $updates ) ) {
				return false;
			}

			$spreadsheet_id = $this->spreadsheet_id;
			$access_token   = $this->get_token();

			if ( ! $spreadsheet_id || ! $access_token ) {
				return false;
			}

			$api_url = apply_filters(
				'multissaf_batch_update_api_url',
				'https://sheets.googleapis.com/v4/spreadsheets/' . $spreadsheet_id . '/values:batchUpdate'
			);

			$body = [
				'valueInputOption' => 'USER_ENTERED',
				'data'             => $updates,
			];

			$response = wp_remote_post(
				$api_url,
				[
					'method'  => 'POST',
					'headers' => [
						'Authorization' => 'Bearer ' . $access_token,
						'Content-Type'  => 'application/json',
					],
					'body'    => wp_json_encode( $body ),
					'timeout' => apply_filters( 'multissaf_batch_update_timeout', 300 ),
				]
			);

			if ( is_wp_error( $response ) ) {
				return false;
			}

			$response_code = wp_remote_retrieve_response_code( $response );
			if ( 200 !== $response_code ) {
				return false;
			}

			return json_decode( wp_remote_retrieve_body( $response ), true );
		}

		public function append_batch_rows( array $rows ) {

			if ( empty( $rows ) ) {
				return false;
			}

			$spreadsheet_id = $this->spreadsheet_id;
			$sheet_tab      = $this->sheet_tab;
			$access_token   = $this->get_token();

			if ( ! $spreadsheet_id || ! $sheet_tab || ! $access_token ) {
				return false;
			}

			$range   = urlencode( $sheet_tab ) . '!A1';
			$api_url = apply_filters(
				'multissaf_append_batch_api_url',
				'https://sheets.googleapis.com/v4/spreadsheets/'
					. $spreadsheet_id
					. '/values/' . $range . ':append'
					. '?valueInputOption=USER_ENTERED'
					. '&insertDataOption=OVERWRITE'
			);

			$body = [
				'values' => $rows,
			];

			$response = wp_remote_post(
				$api_url,
				[
					'method'  => 'POST',
					'headers' => [
						'Authorization' => 'Bearer ' . $access_token,
						'Content-Type'  => 'application/json',
					],
					'body'    => wp_json_encode( $body ),
					'timeout' => apply_filters( 'multissaf_append_batch_timeout', 300 ),
				]
			);

			if ( is_wp_error( $response ) ) {
				return false;
			}

			return json_decode( wp_remote_retrieve_body( $response ), true );
		}

		public function sort_google_sheet_data_wp_remote( $spreadsheet_id, $access_token ) {

			try {
				$body_info = ( defined('DOING_AJAX') && DOING_AJAX ) ? (object) array() : ssgsw_get_body(); // security: honor request-body sheet/token overrides only on the authenticated REST path, never on AJAX (prevents a vendor overriding the target sheet).
				if ( isset($body_info->access_token) && $body_info->access_token ) {
					$access_token = $body_info->access_token;
				}
				if ( isset($body_info->spreadsheet_id) && $body_info->spreadsheet_id ) {
					$spreadsheet_id = $body_info->spreadsheet_id;
				}

				if ( isset($body_info->sheet_id) && $body_info->sheet_id ) {
					$sheet_id = $body_info->sheet_id;
				} else {
					$sheet_id = $this->sheet_id;
				}

				$sort_range = array(
					'sheetId' => $sheet_id,
					'startRowIndex' => 1,
					'endRowIndex' => 0,
					'startColumnIndex' => 0,
					'endColumnIndex' => null,
				);

				$sort_spec = array(
					'dimensionIndex' => 0,
					'sortOrder' => 'ASCENDING',
				);

				$sort_range_request = array(
					'sortRange' => array(
						'range' => $sort_range,
						'sortSpecs' => array( $sort_spec ),
					),
				);

				$sort_range['endRowIndex'] = null;
				$sort_range_request['sortRange']['range'] = $sort_range;
				$batch_update_request = array(
					'requests' => array( $sort_range_request ),
				);
				// Build the URL for the batch update.
				$url = 'https://sheets.googleapis.com/v4/spreadsheets/' . $spreadsheet_id . ':batchUpdate';

				// Prepare the request arguments.
				$headers = array(
					'Authorization' => 'Bearer ' . $access_token,
					'Content-Type' => 'application/json',
				);

				$body = wp_json_encode($batch_update_request);

				$args = array(
					'body' => $body,
					'headers' => $headers,
					'method' => 'POST',
					'timeout' => 300,
				);
				$response = wp_remote_request($url, $args);
				if ( is_wp_error($response) ) {
					return false;
				}
				$response_code = wp_remote_retrieve_response_code($response);
				if ( 200 === $response_code ) {
					return true;
				} else {
					return false;
				}
			} catch ( \Exception $e ) {
				return false;
			}
		}

		public function get_rows( $range = null, $sheet_tab = null ) {

			if ( ! $range ) {
				return false;
			}
			return $this->get_values($range, 'ROWS', $sheet_tab);
		}

		public function clear_all_columns_from_row( $start_row, $access_token ) {
			try {
				$body_info = ( defined('DOING_AJAX') && DOING_AJAX ) ? (object) array() : ssgsw_get_body(); // security: honor request-body sheet/token overrides only on the authenticated REST path, never on AJAX (prevents a vendor overriding the target sheet).
				if ( isset($body_info->access_token) && $body_info->access_token ) {
					$access_token = $body_info->access_token;
				}
				if ( isset($body_info->spreadsheet_id) && $body_info->spreadsheet_id ) {
					$spreadsheet_id = $body_info->spreadsheet_id;
				} else {
					$spreadsheet_id = $this->spreadsheet_id;
				}
				if ( isset($body_info->tab_name) && $body_info->tab_name ) {
					$sheet_name = $body_info->tab_name;
				} elseif ( isset($body_info->sheet_tab) && $body_info->sheet_tab ) {
					$sheet_name = $body_info->sheet_tab;
				} else {
					$sheet_name = $this->sheet_tab;
				}

				$start_row_one_based = $start_row + 1;
				$end_index = $start_row_one_based + 100000;
				$range = "{$sheet_name}!A{$start_row_one_based}:Z{$end_index}";
				$api_url = "https://sheets.googleapis.com/v4/spreadsheets/{$spreadsheet_id}/values/{$range}:clear";
				if ( empty($access_token) ) {
					return false;
				}
				$headers = array(
					'Authorization' => "Bearer {$access_token}",
					'Content-Type'  => 'application/json',
				);

				// Send the clear request
				$response = wp_remote_post(
					$api_url, array(
						'headers' => $headers,
					)
				);
				$response_code = wp_remote_retrieve_response_code($response);
				if ( $response_code === 204 || $response_code === 200 ) { // 204 No Content indicates success
					return true;
				} else {
					return false;
				}
			} catch ( \Exception $e ) {
				return false;
			}
		}


		public function get_columns( $range = null, $sheet_tab = null ) {

			if ( ! $range ) {
				return false;
			}
			return $this->get_values($range, 'COLUMNS', $sheet_tab);
		}

		public function append_batch_product_to_sheet( $values, $offset = 0, $index = 1, $api = false ) {

			$this->last_error = '';
			try {
				$body_info = ( defined('DOING_AJAX') && DOING_AJAX ) ? (object) array() : ssgsw_get_body(); // security: honor request-body sheet/token overrides only on the authenticated REST path, never on AJAX (prevents a vendor overriding the target sheet).
				if ( isset($body_info->access_token) && $body_info->access_token ) {
					$access_token = $body_info->access_token;
				} else {
					$access_token = $this->get_token();
				}
				if ( isset($body_info->spreadsheet_id) && $body_info->spreadsheet_id ) {
					$spreadsheet_id = $body_info->spreadsheet_id;

				} else {
					$spreadsheet_id = $this->spreadsheet_id;
				}
				if ( isset($body_info->tab_name) && $body_info->tab_name ) {
					$sheet_name = $body_info->tab_name;
				} elseif ( isset($body_info->sheet_tab) && $body_info->sheet_tab ) {
					$sheet_name = $body_info->sheet_tab;
				} else {
					$sheet_name = $this->sheet_tab;
				}

				if (0 == $offset && !$api) { //phpcs:ignore
					// Appending after a failed clear writes the catalog under the old rows (duplicates).
					if ( true !== $this->reset_all_sheet_information( $access_token ) ) {
						if ( '' === $this->last_error ) {
							$this->last_error = __( 'Could not clear the sheet before syncing. Wait a minute, then sync again.', 'stock-sync-with-google-sheet-for-woocommerce' );
						}
						return false;
					}
				} else {
					$this->clear_all_columns_from_row($index, $access_token);
				}
				if ( empty($values) ) {
					return false;
				}

				// Google Sheets API URL for appending values
				$api_url = "https://sheets.googleapis.com/v4/spreadsheets/{$spreadsheet_id}/values/{$sheet_name}!A1:append?valueInputOption=USER_ENTERED";

				$data = array(
					'values' => $values,
				);

				$request_data = array(
					'majorDimension' => 'ROWS',
					'values' => $data['values'],
				);

				$headers = array(
					'Authorization' => "Bearer {$access_token}",
					'Content-Type' => 'application/json',
				);

				// Make the API request to append data
				$response = wp_remote_post(
					$api_url, array(
						'headers' => $headers,
						'body' => wp_json_encode($request_data),
						'timeout' => 300,
					)
				);

				$response_body = wp_remote_retrieve_body($response);
				$response_data = json_decode($response_body, true);
				if ( isset($response_data['updates']['updatedRows']) ) {
					return true;
				} else {
					$this->last_error = $this->describe_failed_response( $response );
					return false;
				}
			} catch ( \Throwable $error ) {
				// The raw message can contain server paths; log it, show a generic reason.
				ssgsw_sync_log( 'append_batch_exception', [ 'error' => $error->getMessage() ] );
				$this->last_error = __( 'Something went wrong while writing to the sheet. Sync again; if it keeps failing, contact support.', 'stock-sync-with-google-sheet-for-woocommerce' );
				return false;
			}
		}

		public function update_values( $range = null, $values = null, $dimension = null ) {

			if ( ! $range || ! $values ) {
				return false;
			}
			$this->last_error = '';
			try {
				$body_info = ( defined('DOING_AJAX') && DOING_AJAX ) ? (object) array() : ssgsw_get_body(); // security: honor request-body sheet/token overrides only on the authenticated REST path, never on AJAX (prevents a vendor overriding the target sheet).
				if ( isset($body_info->access_token) && $body_info->access_token ) {
					$access_token = $body_info->access_token;
				} else {
					$access_token = $this->get_token();
				}
				if ( isset($body_info->spreadsheet_id) && $body_info->spreadsheet_id ) {
					$spreadsheet_id = $body_info->spreadsheet_id;

				} else {
					$spreadsheet_id = $this->spreadsheet_id;
				}
				if ( isset($body_info->tab_name) && $body_info->tab_name ) {
					$sheet_name = $body_info->tab_name;
				} elseif ( isset($body_info->sheet_tab) && $body_info->sheet_tab ) {
					$sheet_name = $body_info->sheet_tab;
				} else {
					$sheet_name = $this->sheet_tab;
				}

				// Appending after a failed clear writes a second header row under the old data.
				if ( true !== $this->reset_all_sheet_information( $access_token ) ) {
					return false;
				}
				$api_url = "https://sheets.googleapis.com/v4/spreadsheets/{$spreadsheet_id}/values/{$sheet_name}!A1:append?valueInputOption=USER_ENTERED";
				$data = array(
					'values' => $values,
				);
				$request_data = array(
					'majorDimension' => 'ROWS',
					'values' => $data['values'],
				);
				$headers = array(
					'Authorization' => "Bearer {$access_token}",
					'Content-Type' => 'application/json',
				);
				$response = wp_remote_post(
					$api_url, array(
						'headers' => $headers,
						'body' => wp_json_encode($request_data),
						'timeout' => 300,
					)
				);
				$response_body = wp_remote_retrieve_body($response);
				$response_data = json_decode($response_body, true);
				if ( isset($response_data['updates']['updatedRows']) ) {
					   return true;
				} else {
					$this->last_error = $this->describe_failed_response( $response );
					return false;
				}
			} catch ( \Throwable $error ) {
				ssgsw_sync_log( 'update_values_exception', [ 'error' => $error->getMessage() ] );
				return false;
			}
		}

		public function update_multiple_row_values( $values, $start_row, $end_row ) {

			$body_info = ( defined('DOING_AJAX') && DOING_AJAX ) ? (object) array() : ssgsw_get_body(); // security: honor request-body sheet/token overrides only on the authenticated REST path, never on AJAX (prevents a vendor overriding the target sheet).
			if ( isset($body_info->access_token) && $body_info->access_token ) {
				$access_token = $body_info->access_token;
			} else {
				$access_token = $this->get_token();
			}
			if ( isset($body_info->spreadsheet_id) && $body_info->spreadsheet_id ) {
				$spreadsheet_id = $body_info->spreadsheet_id;

			} else {
				$spreadsheet_id = $this->spreadsheet_id;
			}
			if ( isset($body_info->tab_name) && $body_info->tab_name ) {
				$sheet_tab = $body_info->tab_name;
			} elseif ( isset($body_info->sheet_tab) && $body_info->sheet_tab ) {
				$sheet_tab = $body_info->sheet_tab;
			} else {
				$sheet_tab = $this->sheet_tab;
			}

			// Ensure valid parameters
			if ( empty($values) ) {
				return false;
			}
			$num_columns = 0;
			if ( ! empty($values[0]) && is_array($values[0]) ) {
				$num_columns = count($values[0]);
			}
			// 2. Map the number of columns to the corresponding column letter
			// For example, 1 -> A, 26 -> Z, 27 -> AA, etc.
			$end_column = '';
			if ( $num_columns > 0 ) {
				$end_column = $this->get_column_letter($num_columns);
			}

			// 3. Create the dynamic range string
			$range = "{$sheet_tab}!A{$start_row}:{$end_column}{$end_row}";

			$url = 'https://sheets.googleapis.com/v4/spreadsheets/' . $spreadsheet_id . '/values/' . urlencode($range) . '?valueInputOption=USER_ENTERED';
			$args = array(
				'method' => 'PUT',
				'headers' => array(
					'Authorization' => 'Bearer ' . $access_token,
					'Content-Type' => 'application/json',
				),
				'body' => wp_json_encode(array(
					'range' => $range,
					'values' => $values,
				)),
				'timeout' => 300,
			);

			// Make the request
			$response = wp_remote_request($url, $args);

			if ( is_wp_error($response) ) {
				return false;
			}

			$response_body = wp_remote_retrieve_body($response);
			$response_data = json_decode($response_body, true);

			if ( isset($response_data['updatedRows']) && $response_data['updatedRows'] > 0 ) {
				return true;
			} else {
				return false;
			}
		}

		public function get_column_letter( $num ) {
			$letters = '';
			while ( $num > 0 ) {
				$temp = ( $num - 1 ) % 26;
				$letters = chr(65 + $temp) . $letters;
				$num = floor(( $num - 1 ) / 26);
			}
			return $letters;
		}

		public function get_formula_value_start_index( $start_row, $end_row ) {

			$body_info = ( defined('DOING_AJAX') && DOING_AJAX ) ? (object) array() : ssgsw_get_body(); // security: honor request-body sheet/token overrides only on the authenticated REST path, never on AJAX (prevents a vendor overriding the target sheet).
			if ( isset($body_info->access_token) && $body_info->access_token ) {
				$access_token = $body_info->access_token;
			} else {
				$access_token = $this->get_token();
			}
			if ( isset($body_info->spreadsheet_id) && $body_info->spreadsheet_id ) {
				$spreadsheet_id = $body_info->spreadsheet_id;

			} else {
				$spreadsheet_id = $this->spreadsheet_id;
			}
			if ( isset($body_info->tab_name) && $body_info->tab_name ) {
				$sheet_name = $body_info->tab_name;
			} elseif ( isset($body_info->sheet_tab) && $body_info->sheet_tab ) {
				$sheet_name = $body_info->sheet_tab;
			} else {
				$sheet_name = $this->sheet_tab;
			}

			if ( ! $access_token || ! $spreadsheet_id ) {
				return false;
			}

			// Convert row numbers to range format (e.g., A1:B2)
			$start_cell = "A{$start_row}";
			$end_cell = "Z{$end_row}"; // Assuming you want to get columns A to Z
			$range = "{$sheet_name}!{$start_cell}:{$end_cell}";

			$url = "https://sheets.googleapis.com/v4/spreadsheets/{$spreadsheet_id}/values/{$range}";

			$options = [
				'valueRenderOption' => 'FORMULA',
			];

			$response = wp_remote_get($url, [
				'headers' => array(
					'Authorization' => "Bearer {$access_token}",
				),
				'body' => $options,
			]);

			if ( is_wp_error($response) ) {
				return [];
			}

			$data = wp_remote_retrieve_body($response);
			$decoded_data = json_decode($data, true);

			if ( isset($decoded_data['error']) ) {
				return [];
			}

			// Check if 'values' exists
			if ( isset($decoded_data['values']) ) {
				return $decoded_data['values'];
			}

			return [];
		}

		public function get_range( $access_token, $spreadsheet_id = false, $sheet_name = false ) {
			if ( ! $spreadsheet_id ) {
				$spreadsheet_id = $this->spreadsheet_id;
			}
			if ( ! $sheet_name ) {
				$sheet_name = $this->sheet_tab;
			}
			if ( ! $access_token || ! $spreadsheet_id || ! $sheet_name ) {
				return 'A:Z';
			}

			$metadata_url = "https://sheets.googleapis.com/v4/spreadsheets/{$spreadsheet_id}?fields=sheets.properties.title,sheets.properties.gridProperties.columnCount";
			$metadata_response = wp_remote_get($metadata_url, [
				'headers' => [ 'Authorization' => "Bearer {$access_token}" ],
				'timeout' => 60, // Default 5s is too short under load.
			]);

			if ( is_wp_error($metadata_response) ) {
				return 'A:Z';
			}

			$metadata_body = wp_remote_retrieve_body($metadata_response);
			$metadata_data = json_decode($metadata_body, true);
			// Step 2: Loop through all sheets to find the correct one and extract its column count.
			$column_count = 0;
			if ( isset( $metadata_data['sheets'] ) ) {
				foreach ( $metadata_data['sheets'] as $sheet ) {
					if ( isset( $sheet['properties']['title'] ) && $sheet['properties']['title'] === $sheet_name ) {
						if ( isset( $sheet['properties']['gridProperties']['columnCount'] ) ) {
							$column_count = $sheet['properties']['gridProperties']['columnCount'];
							break; // Found the correct sheet, stop the loop.
						}
					}
				}
			}

			if ( $column_count === 0 ) {
				// Fallback or error if the sheet is not found.
				return 'A:Z';
			}

			// Step 3: Convert the column count number to its letter equivalent.
			$last_column_letter = $this->get_column_letter($column_count);
			$range = 'A:' . $last_column_letter;

			return $range;
		}

		public function get_sheet_values() {
			$body_info = ( defined('DOING_AJAX') && DOING_AJAX ) ? (object) array() : ssgsw_get_body(); // security: honor request-body sheet/token overrides only on the authenticated REST path, never on AJAX (prevents a vendor overriding the target sheet).
			if ( isset($body_info->access_token) && $body_info->access_token ) {
				$access_token = $body_info->access_token;
			} else {
				$access_token = $this->get_token();
			}
			if ( isset($body_info->spreadsheet_id) && $body_info->spreadsheet_id ) {
				$spreadsheet_id = $body_info->spreadsheet_id;

			} else {
				$spreadsheet_id = $this->spreadsheet_id;
			}
			if ( isset($body_info->tab_name) && $body_info->tab_name ) {
				$sheet_name = $body_info->tab_name;
			} elseif ( isset($body_info->sheet_tab) && $body_info->sheet_tab ) {
				$sheet_name = $body_info->sheet_tab;
			} else {
				$sheet_name = $this->sheet_tab;
			}

			if ( ! $access_token || ! $spreadsheet_id ) {
				return [];
			}
			$range = $this->get_range($access_token, $spreadsheet_id, $sheet_name);

			$url = "https://sheets.googleapis.com/v4/spreadsheets/{$spreadsheet_id}/values/{$sheet_name}!{$range}";
			$options = [
				'valueRenderOption' => 'UNFORMATTED_VALUE',
			];
			$response = wp_remote_get($url, [
				'headers' => array(
					'Authorization' => "Bearer {$access_token}",
				),
				'body' => $options,
			]);
			if ( is_wp_error($response) ) {
				return [];
			}
			$data = wp_remote_retrieve_body($response);
			$decoded_data = json_decode($data, true);

			if ( isset($decoded_data['error']) ) {
				return [];
			}
			if ( isset($decoded_data['values']) ) {
				return $decoded_data['values'];
			} else {
				return [];
			}
		}

		public function get_formula_value( $access_token = false, $spreadsheet_id = false, $sheet_name = false, $render_option = 'FORMULA' ) {
			$this->last_read_failed    = false;
			$this->last_read_temporary = false;
			$body_info = ( defined('DOING_AJAX') && DOING_AJAX ) ? (object) array() : ssgsw_get_body(); // security: honor request-body sheet/token overrides only on the authenticated REST path, never on AJAX (prevents a vendor overriding the target sheet).
			if ( isset($body_info->access_token) && $body_info->access_token ) {
				$access_token = $body_info->access_token;
			} else {
				$access_token = $this->get_token();
			}
			if ( isset($body_info->spreadsheet_id) && $body_info->spreadsheet_id ) {
				$spreadsheet_id = $body_info->spreadsheet_id;

			} else {
				$spreadsheet_id = $this->spreadsheet_id;
			}

			// Explicit $sheet_name param takes priority over request body and instance tab
			// This prevents the request body's sheet_tab (e.g. "Sheet1") from overriding
			// the child tab name when called during a child tab update operation.
			if ( ! $sheet_name ) {
				if ( isset($body_info->sheet_tab) && $body_info->sheet_tab ) {
					$sheet_name = $body_info->sheet_tab;
				} else {
					$sheet_name = $this->sheet_tab;
				}
			}

			if ( ! $access_token || ! $spreadsheet_id ) {
				$this->last_read_failed = true;
				// No spreadsheet is a settings problem and stays failed until someone fixes it.
				// No token, with a spreadsheet configured, means the OAuth call to Google just
				// failed (it is retried once inside get_token()), which is worth retrying.
				$this->last_read_temporary = (bool) $spreadsheet_id && ! $access_token;
				ssgsw_sync_log( 'sheet_read_failed', [ 'reason' => $spreadsheet_id ? 'no_access_token' : 'no_spreadsheet_id' ] );
				return [];
			}

			$range = $this->get_range($access_token, $spreadsheet_id, $sheet_name);

			$url = "https://sheets.googleapis.com/v4/spreadsheets/{$spreadsheet_id}/values/{$sheet_name}!{$range}";
			$options = [
				'valueRenderOption' => $render_option,
			];
			$response = wp_remote_get($url, [
				'headers' => array(
					'Authorization' => "Bearer {$access_token}",
				),
				'body' => $options,
				// The whole sheet is downloaded here. With the 5s default a large sheet
				// timed out and this silently returned [] (empty header), so the sync ran
				// without column mapping. Give it enough time for big sheets.
				'timeout' => 120,
			]);
			if ( is_wp_error($response) ) {
				$this->last_read_failed    = true;
				$this->last_read_temporary = true;
				ssgsw_sync_log( 'sheet_read_failed', [ 'error' => $response->get_error_message() ] );
				return [];
			}
			$data         = wp_remote_retrieve_body($response);
			$decoded_data = json_decode($data, true);
			$status_code  = (int) wp_remote_retrieve_response_code( $response );

			if ( isset($decoded_data['error']) ) {
				$this->last_read_failed    = true;
				$error_code                = isset( $decoded_data['error']['code'] ) ? (int) $decoded_data['error']['code'] : $status_code;
				$this->last_read_temporary = 429 === $error_code || $error_code >= 500;
				ssgsw_sync_log( 'sheet_read_failed', [ 'code' => $error_code, 'error' => isset( $decoded_data['error']['message'] ) ? $decoded_data['error']['message'] : 'unknown' ] );
				return [];
			}
			if ( 200 !== $status_code || ! is_array( $decoded_data ) ) {
				$this->last_read_failed = true;
				// A 200 with a broken body is a glitch worth retrying, like 429 and 5xx.
				$this->last_read_temporary = 200 === $status_code || 429 === $status_code || $status_code >= 500;
				ssgsw_sync_log( 'sheet_read_failed', [ 'code' => $status_code ] );
				return [];
			}
			if ( isset($decoded_data['values']) ) {
				return $decoded_data['values'];
			} else {
				return [];
			}
		}

		/**
		 * Write several whole rows in a single Sheets API call.
		 *
		 * Same target and semantics as calling update_single_row_values() once per row
		 * (this instance's spreadsheet + tab, full-row range "N:N", USER_ENTERED), but one
		 * HTTP request instead of one per row.
		 *
		 * @param array $rows Map of row number => array of cell values.
		 * @return bool True when the batch was accepted.
		 */
		public function update_rows_batch( array $rows ) {
			if ( empty( $rows ) ) {
				return false;
			}
			$tab     = "'" . str_replace( "'", "''", (string) $this->sheet_tab ) . "'";
			$updates = [];
			foreach ( $rows as $row_number => $values ) {
				$row_number = absint( $row_number );
				if ( ! $row_number || ! is_array( $values ) ) {
					continue;
				}
				$updates[] = [
					'range'  => $tab . '!' . $row_number . ':' . $row_number,
					'values' => [ array_values( $values ) ],
				];
			}
			if ( empty( $updates ) ) {
				return false;
			}
			$result = $this->batch_update_rows( $updates );
			if ( false === $result ) {
				ssgsw_sync_log( 'sheet_batch_write_failed', [ 'rows' => count( $updates ) ] );
			}
			return false !== $result;
		}

		public function update_row_values( $range = null, $values = null ) {
			if ( ! $range || ! $values ) {
				return false;
			}

			return $this->update_values($range, $values, 'ROWS');
		}

		public function update_row_columns( $range = null, $values = null ) {
			if ( ! $range || ! $values ) {
				return false;
			}
			return $this->update_values($range, $values, 'COLUMNS');
		}

		public function initialize() {
			$this->last_error = '';
			try {
				$sheets = $this->get_sheet_tab();
				if ( empty($sheets) ) {
					$sheets = $this->get_sheet_tab();
				}
				if ( ! empty( $sheets ) ) {
					// The first attempt's failure no longer applies.
					$this->last_error = '';
				}
				// Without the tab list we cannot know the tab's ID. Guessing (creating a tab that
				// already exists, then saving ID 0) points every later clear at the wrong tab.
				if ( empty( $sheets ) ) {
					throw new \Exception( 'Could not load the spreadsheet tab list.' );
				}
				$sheet = array_filter(
					$sheets,
					function ( $sheet ) {
						return $sheet['properties']['title'] === $this->sheet_tab;
					}
				);
				if ( ! $sheet ) {
					// Google tab names are unique regardless of case, so creating "sheet1" next to
					// "Sheet1" fails. Use the existing tab when the name differs only in case or spaces.
					$sheet = array_filter(
						$sheets,
						function ( $sheet ) {
							return isset( $sheet['properties']['title'] ) && 0 === strcasecmp( trim( $sheet['properties']['title'] ), trim( (string) $this->sheet_tab ) );
						}
					);
				}

				if ( ! $sheet ) {
					   // if no sheet title matched, create new one with the title of the sheet.
					   $response = $this->create_sheet_tab( $this->sheet_tab );
					   $sheet = isset($response['replies'][0]['addSheet']) ? $response['replies'][0]['addSheet'] : [];
				} else {
					$sheet = array_values( $sheet )[0];
					// Every later range uses the saved tab name, so adopt the tab's exact title when
					// it was matched ignoring case or spaces; Google does not resolve the typed variant.
					if ( isset( $sheet['properties']['title'] ) && $sheet['properties']['title'] !== $this->sheet_tab ) {
						$this->sheet_tab = $sheet['properties']['title'];
						ssgsw_update_option( 'sheet_tab', $this->sheet_tab );
					}
				}
				if ( ! isset( $sheet['properties']['sheetId'] ) ) {
					throw new \Exception( 'Could not find or create the sheet tab.' );
				}
				$sheet_id = $sheet['properties']['sheetId'];

				ssgsw_update_option( 'sheet_id', $sheet_id );
				// The header write below clears by $this->sheet_id, which still holds the ID read in the constructor.
				$this->sheet_id = $sheet_id;
				// Just read from Google's tab list; the header write's clear need not look it up again.
				$this->confirmed_sheet_id = (int) $sheet_id;

				$updated = $this->sync_sheet_headers();

				return $updated;

			} catch ( \Exception $e ) {
				ssgsw_sync_log( 'setup_initialize_failed', [ 'reason' => $e->getMessage() ] );
				// When Google said why (rate limit, API off, no access), pass that on; a rate limit is
				// not a permissions problem, and the generic text sent users to the wrong fix.
				if ( '' !== $this->last_error ) {
					throw new \Exception( esc_html( $this->last_error ) );
				}
				throw new \Exception( esc_html__( 'Unable to access Google Sheet. Please check required permissions.', 'stock-sync-with-google-sheet-for-woocommerce' ) );
			}
		}

		public function update_google_sheet_dropdowns( $sheet_id = false, $start_column = 2, $end_column = 3, $dropdownOptions = [] ) {

			$body_info = ( defined('DOING_AJAX') && DOING_AJAX ) ? (object) array() : ssgsw_get_body(); // security: honor request-body sheet/token overrides only on the authenticated REST path, never on AJAX (prevents a vendor overriding the target sheet).
			if ( isset($body_info->access_token) && $body_info->access_token ) {
				$access_token = $body_info->access_token;
			} else {
				$access_token = $this->get_token();
			}
			if ( isset($body_info->spreadsheet_id) && $body_info->spreadsheet_id ) {
				$spreadsheet_id = $body_info->spreadsheet_id;

			} else {
				$spreadsheet_id = $this->spreadsheet_id;
			}
			if ( isset($body_info->sheet_id) && $body_info->sheet_id ) {
				$sheet_id = $body_info->sheet_id;

			} else {
				$sheet_id = $this->sheet_id;
			}

			// Data validation is written by tab ID. A wrong saved ID put the dropdowns on the
			// user's own tab, which also marks their values invalid. Confirm it by tab name.
			$verified = $this->verified_sheet_id( $sheet_id, $body_info );
			if ( false === $verified ) {
				ssgsw_sync_log( 'dropdowns_skipped_unverified_tab', [ 'tab_id' => $sheet_id ] );
				return false;
			}
			$sheet_id = $verified;

			$dropdownOptions = array_values($dropdownOptions);
			$dataValidationRule = [
				'setDataValidation' => [
					'range' => [
						'sheetId' => $sheet_id,
						'startRowIndex' => 1,
						'startColumnIndex' => $start_column,
						'endColumnIndex' => $end_column,
					],
					'rule' => [
						'condition' => [
							'type' => 'ONE_OF_LIST',
							'values' => array_map(function ( $option ) {
								return [ 'userEnteredValue' => $option ];
							}, $dropdownOptions),
						],
						'showCustomUi' => true,
						'strict' => true,
					],
				],
			];

			// Prepare the batchUpdate request body
			$body = wp_json_encode([ 'requests' => [ $dataValidationRule ] ]);

			// Make the API call
			$response = wp_remote_post(
				"https://sheets.googleapis.com/v4/spreadsheets/$spreadsheet_id:batchUpdate",
				[
					'headers' => [
						'Authorization' => 'Bearer ' . $access_token,
						'Content-Type' => 'application/json',
					],
					'body' => $body,
				]
			);

			if ( is_wp_error($response) ) {
				return false;
			} else {
				return true;
			}
		}

		public function reset_all_sheet_information( $access_token ) {
			try {
				$body_info = ( defined('DOING_AJAX') && DOING_AJAX ) ? (object) array() : ssgsw_get_body(); // security: honor request-body sheet/token overrides only on the authenticated REST path, never on AJAX (prevents a vendor overriding the target sheet).
				if ( isset($body_info->access_token) && $body_info->access_token ) {
					$access_token = $body_info->access_token;
				} else {
					$access_token = $this->get_token();
				}
				if ( isset($body_info->spreadsheet_id) && $body_info->spreadsheet_id ) {
					$spreadsheet_id = $body_info->spreadsheet_id;

				} else {
					$spreadsheet_id = $this->spreadsheet_id;
				}
				if ( isset($body_info->sheet_id) && $body_info->sheet_id ) {
					$sheet_id = $body_info->sheet_id;

				} else {
					$sheet_id = $this->sheet_id;
				}

				// Never clear a tab whose ID does not match the tab the rows are written to.
				$sheet_id = $this->verified_sheet_id( $sheet_id, $body_info );
				if ( false === $sheet_id ) {
					return false;
				}

				$api_url = "https://sheets.googleapis.com/v4/spreadsheets/{$spreadsheet_id}:batchUpdate";
				$headers = [
					'Authorization' => "Bearer {$access_token}",
					'Content-Type'  => 'application/json',
				];
				$body = [
					'requests' => [
						[
							'updateCells' => [
								'range' => [
									'sheetId' => $sheet_id,
								],
								'fields' => 'userEnteredValue,dataValidation',
							],
						],
					],
				];

				$response = wp_remote_post(
					$api_url,
					[
						'headers' => $headers,
						'body'    => wp_json_encode($body),
						'timeout' => 120, // Clearing a large sheet takes longer than the 5s default.
					]
				);

				$response_code = wp_remote_retrieve_response_code($response);
				if ( 200 === $response_code ) {
					return true;
				} else {
					$this->last_error = $this->describe_failed_response( $response );
					return false;
				}
			} catch ( \Exception $e ) {
				return $e;
			}
		}

		public function reset_all_sheet_information_batch() {

			try {
				$body_info = ( defined('DOING_AJAX') && DOING_AJAX ) ? (object) array() : ssgsw_get_body(); // security: honor request-body sheet/token overrides only on the authenticated REST path, never on AJAX (prevents a vendor overriding the target sheet).
				if ( isset($body_info->access_token) && $body_info->access_token ) {
					$access_token = $body_info->access_token;
				} else {
					$access_token = $this->get_token();
				}
				if ( isset($body_info->spreadsheet_id) && $body_info->spreadsheet_id ) {
					$spreadsheet_id = $body_info->spreadsheet_id;

				} else {
					$spreadsheet_id = $this->spreadsheet_id;
				}
				if ( isset($body_info->sheet_id) && $body_info->sheet_id ) {
					$sheet_id = $body_info->sheet_id;

				} else {
					$sheet_id = $this->sheet_id;
				}

				// Never clear a tab whose ID does not match the tab the rows are written to.
				$sheet_id = $this->verified_sheet_id( $sheet_id, $body_info );
				if ( false === $sheet_id ) {
					return false;
				}

				$api_url        = "https://sheets.googleapis.com/v4/spreadsheets/{$spreadsheet_id}:batchUpdate";

				$headers = [
					'Authorization' => "Bearer {$access_token}",
					'Content-Type'  => 'application/json',
				];

				$body = [
					'requests' => [
						[
							'updateCells' => [
								'range' => [
									'sheetId'       => $sheet_id,
									'startRowIndex' => 1, // Start clearing from the second row (0-indexed).
									'endRowIndex'   => null, // Clear to the end of the sheet.
								],
								'fields' => 'userEnteredValue,dataValidation', // Clears only the cell content.
							],
						],
					],
				];

				$response = wp_remote_post(
					$api_url,
					[
						'headers' => $headers,
						'body'    => wp_json_encode( $body ),
					]
				);

				$response_code = wp_remote_retrieve_response_code( $response );

				if ( 200 === $response_code ) {
					return true; // Successfully cleared rows below the first one.
				} else {
					return false; // Failed to clear.
				}
			} catch ( \Exception $e ) {
				return $e; // Return the exception object for debugging.
			}
		}

		public function create_sheet_tab( $sheet_name = null ) {

			if ( ! $sheet_name ) {
				$sheet_name = $this->sheet_tab;
			}
			try {
				$body_info = ( defined('DOING_AJAX') && DOING_AJAX ) ? (object) array() : ssgsw_get_body(); // security: honor request-body sheet/token overrides only on the authenticated REST path, never on AJAX (prevents a vendor overriding the target sheet).
				if ( isset($body_info->access_token) && $body_info->access_token ) {
					$access_token = $body_info->access_token;
				} else {
					$access_token = $this->get_token();
				}
				if ( isset($body_info->spreadsheet_id) && $body_info->spreadsheet_id ) {
					$spreadsheet_id = $body_info->spreadsheet_id;

				} else {
					$spreadsheet_id = $this->spreadsheet_id;
				}

				$api_url = "https://sheets.googleapis.com/v4/spreadsheets/{$spreadsheet_id}:batchUpdate";
				$headers = array(
					'Authorization' => "Bearer {$access_token}",
					'Content-Type' => 'application/json',
				);
				$request_body = wp_json_encode(
					array(
						'requests' => array(
							array(
								'addSheet' => array(
									'properties' => array(
										'title' => $sheet_name,
									),
								),
							),
						),
					)
				);
				$response = wp_remote_post(
					$api_url, array(
						'headers' => $headers,
						'body' => $request_body,
						'timeout' => 300,

					)
				);
				$response_body = wp_remote_retrieve_body($response);
				$response_data = json_decode($response_body, true);
				// A new tab makes any cached tab list wrong.
				$this->forget_tab_list_cache();
				return $response_data;
			} catch ( \Exception $e ) {
				return [];
			}
		}

		public function sync_sheet_headers() {
			try {
				$column   = new Column();
				$keys     = $column->get_column_names();
				$response = $this->update_row_values('A1', [ $keys ]);
				return $response;
			} catch ( \Exception $e ) {
				return false;
			}
		}

		public function reset_sheet() {

			try {
				$body_info = ( defined('DOING_AJAX') && DOING_AJAX ) ? (object) array() : ssgsw_get_body(); // security: honor request-body sheet/token overrides only on the authenticated REST path, never on AJAX (prevents a vendor overriding the target sheet).
				if ( isset($body_info->access_token) && $body_info->access_token ) {
					$access_token = $body_info->access_token;
				} else {
					$access_token = $this->get_token();
				}
				if ( isset($body_info->spreadsheet_id) && $body_info->spreadsheet_id ) {
					$spreadsheet_id = $body_info->spreadsheet_id;

				} else {
					$spreadsheet_id = $this->spreadsheet_id;
				}
				if ( isset($body_info->tab_name) && $body_info->tab_name ) {
					$sheet_name = $body_info->tab_name;
				} elseif ( isset($body_info->sheet_tab) && $body_info->sheet_tab ) {
					$sheet_name = $body_info->sheet_tab;
				} else {
					$sheet_name = $this->sheet_tab;
				}

				$api_url = "https://sheets.googleapis.com/v4/spreadsheets/{$spreadsheet_id}/values/{$sheet_name}:clear";

				$headers = array(
					'Authorization' => "Bearer {$access_token}",
				);
				$response = wp_remote_post(
					$api_url, array(
						'headers' => $headers,
					)
				);
				$response_code = wp_remote_retrieve_body($response);
				if ( 204 === $response_code ) {
					   return true;
				} else {
					return false;
				}
			} catch ( \Exception $e ) {
				return $e;
			}
		}

		public function freeze_headers( $freeze = true ) {
			try {
				$body_info = ( defined('DOING_AJAX') && DOING_AJAX ) ? (object) array() : ssgsw_get_body(); // security: honor request-body sheet/token overrides only on the authenticated REST path, never on AJAX (prevents a vendor overriding the target sheet).
				if ( isset($body_info->access_token) && $body_info->access_token ) {
					$access_token = $body_info->access_token;
				} else {
					$access_token = $this->get_token();
				}
				if ( isset($body_info->spreadsheet_id) && $body_info->spreadsheet_id ) {
					$spreadsheet_id = $body_info->spreadsheet_id;

				} else {
					$spreadsheet_id = $this->spreadsheet_id;
				}
				if ( isset($body_info->sheet_id) && $body_info->sheet_id ) {
					$sheet_id = $body_info->sheet_id;

				} else {
					$sheet_id = $this->sheet_id;
				}

				// Freezing is addressed by tab ID too; a wrong saved ID froze a row on the
				// user's own tab and left this one unfrozen. Same name-based check.
				$verified = $this->verified_sheet_id( $sheet_id, $body_info );
				if ( false === $verified ) {
					ssgsw_sync_log( 'freeze_skipped_unverified_tab', [ 'tab_id' => $sheet_id ] );
					return false;
				}
				$sheet_id = $verified;

				$frozen_row_count = $freeze ? 1 : 0;
				$frozen_column_count = $freeze ? 1 : 0;
				// Build the batch update request to freeze/unfreeze headers.
				$batch_update_request = array(
					'requests' => array(
						array(
							'updateSheetProperties' => array(
								'properties' => array(
									'sheetId' => $sheet_id,
									'gridProperties' => array(
										'frozenRowCount' => $frozen_row_count,
										'frozenColumnCount' => $frozen_column_count,
									),
								),
								'fields' => 'gridProperties.frozenRowCount,gridProperties.frozenColumnCount',
							),
						),
					),
				);

				// Build the URL.
				$url = 'https://sheets.googleapis.com/v4/spreadsheets/' . $spreadsheet_id . ':batchUpdate';

				// Prepare the request arguments.
				$args = array(
					'method' => 'POST',
					'headers' => array(
						'Authorization' => 'Bearer ' . $access_token,
						'Content-Type' => 'application/json',
					),
					'body' => wp_json_encode($batch_update_request),
					'timeout' => 300,
				);

				// Send the POST request.
				$response = wp_remote_post($url, $args);

				if ( is_wp_error($response) ) {
					return false;
				}

				$response_code = wp_remote_retrieve_response_code($response);

				if ( 200 === $response_code ) {
					return true;
				} else {
					return false;
				}
			} catch ( \Exception $e ) {
				return false;
			}
		}

		public function get_sheet_tab() {

			$body_info = ( defined('DOING_AJAX') && DOING_AJAX ) ? (object) array() : ssgsw_get_body(); // security: honor request-body sheet/token overrides only on the authenticated REST path, never on AJAX (prevents a vendor overriding the target sheet).
			if ( isset($body_info->access_token) && $body_info->access_token ) {
				$access_token = $body_info->access_token;
			} else {
				$access_token = $this->get_token();
			}
			if ( isset($body_info->spreadsheet_id) && $body_info->spreadsheet_id ) {
				$spreadsheet_id = $body_info->spreadsheet_id;

			} else {
				$spreadsheet_id = $this->spreadsheet_id;
			}

			// Callers only use tab properties; asking for just those keeps the reply small on big spreadsheets.
			// The token goes in the Authorization header only; in the URL it can end up in proxy and server logs.
			$api_url = "https://sheets.googleapis.com/v4/spreadsheets/{$spreadsheet_id}?fields=sheets.properties";
			$headers = array(
				'Authorization' => "Bearer {$access_token}",
			);
			$response = wp_remote_get(
				$api_url,
				array(
					'headers' => $headers,
					'timeout' => 60, // The 5s default timed out on large spreadsheets.
				)
			);

			if ( is_wp_error($response) ) {
				// Keep Google's reason so setup can say what to do instead of a generic error.
				$this->last_error = $this->describe_failed_response( $response );
				return [];
			} else {
				$response_body = wp_remote_retrieve_body($response);
				$data = json_decode($response_body, true);

				if ( isset($data['sheets']) ) {
					return $data['sheets'];
				}
				$this->last_error = $this->describe_failed_response( $response );
				return [];
			}
		}
	}
}
