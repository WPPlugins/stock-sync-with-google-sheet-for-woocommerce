import { useCallback, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { ajaxPost } from '../api/ajax';
import { useNotices } from '../contexts/NoticesContext';

const TEXT_DOMAIN = 'stock-sync-with-google-sheet-for-woocommerce';
const BATCH_SIZE = 1000;

// The two legacy flows differ in wording and in how they react to errors:
// removed setup.js syncGoogleSheet() skips a failed batch, dashboard.js save_checkbox_settings() stops that site
// and resets the sheet when ssgsw_sync_sheet fails.
const VARIANTS = {
	setup: {
		title: __( 'FlexStock: Syncing Products to Google Sheet', TEXT_DOMAIN ),
		stopSiteOnBatchError: false,
	},
	settings: {
		title: __( 'Syncing Products to Google Sheet', TEXT_DOMAIN ),
		stopSiteOnBatchError: true,
	},
};

const stripTags = ( value ) => {
	if ( typeof value !== 'string' ) {
		return '';
	}
	// DOMParser documents are inert: no scripts run and no images load.
	return new window.DOMParser().parseFromString( value, 'text/html' ).body.textContent.trim();
};

/**
 * Full WooCommerce → Sheet sync: ssgsw_sync_sheet returns one entry per site ({ url, token, product }),
 * then each site is pushed in batches of 1000 through ssgsw_sync_batch_to_sheet with a running index_number.
 *
 * @param {'setup'|'settings'} variant Which legacy flow to reproduce.
 * @return {{ syncing: boolean, progress: number|null, title: string, runSync: Function }} Sync state and trigger.
 */
const useSheetSync = ( variant = 'setup' ) => {
	const notices = useNotices();
	const [ syncing, setSyncing ] = useState( false );
	const [ progress, setProgress ] = useState( null );
	const config = VARIANTS[ variant ];

	const reportInitialFailure = useCallback(
		async ( response ) => {
			if ( variant === 'settings' ) {
				await ajaxPost( 'ssgsw_reset_sheet_setting' ).catch( () => {} );
				notices.warning( __( 'Your settings have been saved successfully, but no products were found to sync at this time.', TEXT_DOMAIN ) );
				return;
			}
			notices.alert(
				'error',
				__( 'FlexStock: Ops!', TEXT_DOMAIN ),
				sprintf(
					/* translators: %s: error message. */
					__( 'FlexStock: %s', TEXT_DOMAIN ),
					stripTags( response.message ) || __( 'Something went wrong during the initial sync request.', TEXT_DOMAIN )
				)
			);
		},
		[ notices, variant ]
	);

	const runSync = useCallback( async () => {
		setSyncing( true );
		setProgress( null );

		try {
			const syncResponse = await ajaxPost( 'ssgsw_sync_sheet' );

			if ( ! syncResponse.success ) {
				await reportInitialFailure( syncResponse );
				return false;
			}

			const sites = Array.isArray( syncResponse.data ) ? syncResponse.data : [];
			const totalProducts = sites.reduce( ( sum, site ) => sum + parseInt( site.product, 10 ), 0 );
			let syncedProducts = 0;
			let indexNumber = 1;

			setProgress( 0 );

			for ( const site of sites ) {
				const siteTotal = parseInt( site.product, 10 );

				for ( let offset = 0; offset < siteTotal; offset += BATCH_SIZE ) {
					const batchResponse = await ajaxPost( 'ssgsw_sync_batch_to_sheet', {
						offset,
						batchSize: BATCH_SIZE,
						index_number: indexNumber,
						site_url: site.url,
						site_token: site.token,
					} );

					if ( batchResponse.success ) {
						syncedProducts += batchResponse.data.count;
						indexNumber += batchResponse.data.count;
						setProgress( Math.min( 100, Number( ( ( syncedProducts / totalProducts ) * 100 ).toFixed( 2 ) ) ) );
						continue;
					}

					notices.error(
						variant === 'settings'
							? sprintf(
								/* translators: 1: site URL, 2: error message. */
								__( 'Error syncing batch from %s: %s', TEXT_DOMAIN ),
								site.url,
								stripTags( batchResponse.message )
							)
							: sprintf(
								/* translators: 1: site URL, 2: error message. */
								__( 'FlexStock: Error syncing batch from %1$s: %2$s', TEXT_DOMAIN ),
								site.url,
								stripTags( batchResponse.message )
							)
					);

					if ( config.stopSiteOnBatchError ) {
						break;
					}
				}
			}

			if ( syncedProducts > 0 ) {
				notices.success(
					variant === 'settings'
						? __( 'Great, your settings are saved!', TEXT_DOMAIN )
						: __( 'FlexStock: Synced on Google Sheet!', TEXT_DOMAIN )
				);
				return true;
			}

			if ( variant === 'settings' ) {
				notices.error( __( 'Error: No products were synced from any site.', TEXT_DOMAIN ) );
			} else {
				notices.alert(
					'error',
					__( 'FlexStock: Ops!', TEXT_DOMAIN ),
					__( 'FlexStock: No products were synced or an unknown error occurred.', TEXT_DOMAIN )
				);
			}
			return false;
		} catch ( error ) {
			if ( variant === 'settings' ) {
				notices.error( __( 'Unexpected error occurred!', TEXT_DOMAIN ) );
			} else {
				notices.alert( 'error', __( 'FlexStock: Ops!', TEXT_DOMAIN ), __( 'FlexStock: An unexpected error occurred', TEXT_DOMAIN ) );
			}
			return false;
		} finally {
			setSyncing( false );
			setProgress( null );
		}
	}, [ notices, variant, config, reportInitialFailure ] );

	return { syncing, progress, title: config.title, runSync };
};

export default useSheetSync;
