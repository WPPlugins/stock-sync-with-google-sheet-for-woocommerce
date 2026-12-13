/**
 * "Sync on Google Sheet" / "Get Ultimate" buttons without Alpine (react-conver.md §23.3).
 *
 * Port of the removed src/js/buttons.js and the removed src/js/events.js for the screens that only need these buttons:
 * the admin Products list, plugins.php / the WP Dashboard (licence-change resync and promo links)
 * and the Dokan / WCFM vendor product lists.
 */
import { __, sprintf } from '@wordpress/i18n';
import { ajaxPost } from '../api/ajax';
import { showUpgradePopup } from '../utils/upgrade';
import './product-buttons.scss';

const TEXT_DOMAIN = 'stock-sync-with-google-sheet-for-woocommerce';
const BATCH_SIZE = 1000;
const config = window.ssgsw_script || {};
const isTrue = ( value ) => value === true || value === 1 || value === '1' || value === 'true';

const el = ( tag, props = {}, children = [] ) => {
	const node = document.createElement( tag );
	Object.entries( props ).forEach( ( [ key, value ] ) => {
		if ( key === 'className' ) {
			node.className = value;
		} else if ( key === 'text' ) {
			node.textContent = value;
		} else {
			node.setAttribute( key, value );
		}
	} );
	children.forEach( ( child ) => child && node.append( child ) );
	return node;
};

// --- Notices (replace the legacy Sizzle Vn dialogs and toasts) ---------------------------------

let dialog = null;

const closeDialog = () => {
	if ( dialog ) {
		dialog.remove();
		dialog = null;
	}
};

/**
 * Centred status dialog, replaced on every update (legacy Vn.fire with timeout: false).
 *
 * @param {Object}      args
 * @param {string}      args.title    Heading.
 * @param {string}      args.message  Plain-text body.
 * @param {number|null} args.progress Percentage, or null for an indeterminate spinner.
 * @param {boolean}     args.closable Show a close button.
 */
const showDialog = ( { title, message = '', progress = null, closable = false } ) => {
	closeDialog();
	const body = el( 'div', { className: 'ssgsw-pb-dialog', role: closable ? 'alertdialog' : 'status', 'aria-live': 'polite' } );
	if ( title ) {
		body.append( el( 'h2', { text: title } ) );
	}
	if ( progress !== null ) {
		const bar = el( 'progress', { max: '100', value: String( progress ) } );
		body.append( el( 'div', { className: 'ssgsw-pb-progress' }, [ el( 'span', { className: 'spinner is-active' } ), bar, el( 'strong', { text: `${ progress }%` } ) ] ) );
	} else if ( ! closable ) {
		body.append( el( 'div', { className: 'ssgsw-pb-progress' }, [ el( 'span', { className: 'spinner is-active' } ) ] ) );
	}
	if ( message ) {
		body.append( el( 'p', { text: message } ) );
	}
	if ( closable ) {
		const button = el( 'button', { type: 'button', className: 'button button-primary', text: __( 'OK', TEXT_DOMAIN ) } );
		button.addEventListener( 'click', closeDialog );
		body.append( button );
	}
	dialog = el( 'div', { className: 'ssgsw-pb-backdrop' }, [ body ] );
	document.body.append( dialog );
};

const toast = ( type, message ) => {
	let stack = document.querySelector( '.ssgsw-pb-toasts' );
	if ( ! stack ) {
		stack = el( 'div', { className: 'ssgsw-pb-toasts', 'aria-live': 'polite' } );
		document.body.append( stack );
	}
	const item = el( 'div', { className: `ssgsw-pb-toast ssgsw-pb-toast--${ type }`, role: type === 'error' ? 'alert' : 'status', text: message } );
	stack.append( item );
	window.setTimeout( () => item.remove(), 4000 );
};

const stripTags = ( value ) =>
	typeof value === 'string' ? new window.DOMParser().parseFromString( value, 'text/html' ).body.textContent.trim() : '';

// --- Sync (same requests and batching as the removed buttons.js) --------------------------

const syncOnGoogleSheet = async ( event ) => {
	const button = document.getElementById( 'syncOnGoogleSheet' );
	if ( event ) {
		event.preventDefault();
		event.stopPropagation();
	}
	if ( button && event ) {
		button.classList.add( 'disabled' );
		button.setAttribute( 'aria-busy', 'true' );
		button.textContent = __( 'Syncing...', TEXT_DOMAIN );
	}

	try {
		const syncResponse = await ajaxPost( 'ssgsw_sync_sheet' );

		if ( ! syncResponse.success ) {
			showDialog( { title: '', message: stripTags( syncResponse.message ), closable: true } );
			return;
		}

		const sites = Array.isArray( syncResponse.data ) ? syncResponse.data : [];
		const total = sites.reduce( ( sum, site ) => sum + parseInt( site.product, 10 ), 0 );
		let synced = 0;
		let indexNumber = 1;

		for ( const site of sites ) {
			const totalItems = parseInt( site.product, 10 );
			let offset = 0;
			while ( offset < totalItems ) {
				const batch = await ajaxPost( 'ssgsw_sync_batch_to_sheet', {
					offset,
					batchSize: BATCH_SIZE,
					index_number: indexNumber,
					site_url: site.url,
					site_token: site.token,
				} );
				if ( ! batch.success ) {
					toast(
						'error',
						/* translators: 1: site URL, 2: error message. */
						sprintf( __( 'Error syncing batch from %s: %s', TEXT_DOMAIN ), site.url, stripTags( batch.message ) )
					);
					break;
				}
				synced += batch.data.count;
				indexNumber += batch.data.count;
				const progress = Math.min( 100, Number( ( ( synced / total ) * 100 ).toFixed( 2 ) ) );
				showDialog( { title: __( 'Syncing Products to Google Sheet', TEXT_DOMAIN ), message: __( 'Please wait...', TEXT_DOMAIN ), progress } );
				offset += BATCH_SIZE;
			}
		}

		closeDialog();
		if ( synced > 0 ) {
			toast( 'success', __( 'Synced all products from all sites to Google Sheet!', TEXT_DOMAIN ) );
		} else {
			toast( 'error', __( 'Error: No products were synced from any site.', TEXT_DOMAIN ) );
		}
	} catch ( error ) {
		closeDialog();
		toast( 'error', __( 'Unexpected error occurred!', TEXT_DOMAIN ) );
	} finally {
		if ( button ) {
			button.classList.remove( 'disabled' );
			button.removeAttribute( 'aria-busy' );
			button.textContent = __( 'Sync on Google Sheet', TEXT_DOMAIN );
			if ( button.getAttribute( 'data_attr' ) === 'vendor_sync' ) {
				window.location.reload();
			}
		}
	}
};

// --- Buttons ------------------------------------------------------------------------------------

const syncButton = ( className ) => {
	const button = el( 'a', { href: '#', id: 'syncOnGoogleSheet', className, role: 'button' } );
	if ( className.includes( 'dokan-btn' ) || className.includes( 'wcfm' ) ) {
		button.append( el( 'span', { className: 'dashicons dashicons-update', 'aria-hidden': 'true' } ) );
	}
	button.append( document.createTextNode( __( 'Sync on Google Sheet', TEXT_DOMAIN ) ) );
	button.addEventListener( 'click', syncOnGoogleSheet );
	return button;
};

const initAdminProductButtons = () => {
	const headerEnd = document.querySelector( '.wp-header-end' );
	if ( ! headerEnd ) {
		return;
	}
	headerEnd.before( syncButton( 'page-title-action flex-button ssgs-btn-outside' ) );
	if ( ! isTrue( config.is_license_valid ) ) {
		headerEnd.before( el( 'button', { type: 'button', className: 'page-title-action ssgsw-promo ssgsw-ultimate-button', text: __( 'Get Ultimate', TEXT_DOMAIN ) } ) );
	}
};

const initVendorButtons = () => {
	if ( ! isTrue( config.another_license ) ) {
		return;
	}
	const wcfm = document.querySelector( '#add_new_product_dashboard' );
	if ( wcfm ) {
		wcfm.after( syncButton( 'add_new_wcfm_ele_dashboard page-title-action flex-button ssgs-btn-outside ssgsw-pb-vendor' ) );
	}
	const dokan = document.querySelector( '.dokan-add-product-link' );
	if ( dokan ) {
		dokan.append( syncButton( 'dokan-btn dokan-btn-theme ssgs-btn-outside ssgsw-pb-vendor' ) );
	}
};

// "New" pill on the WCFM menu item.
const initVendorNewTag = () => {
	const item = document.querySelector( '.wcfm_menu_flexstock .wcfm_menu_item' );
	if ( item ) {
		item.append( el( 'span', { className: 'ssgsw-pb-new', text: __( 'New', TEXT_DOMAIN ) } ) );
	}
};

const init = () => {
	const screen = config.currentScreen || {};

	if ( screen.post_type === 'product' ) {
		initAdminProductButtons();
	} else if ( isTrue( config.vendor_page ) ) {
		initVendorButtons();
		initVendorNewTag();
	}

	// Promo links anywhere on the screen (plugin row "Get Ultimate", Products list button).
	document.addEventListener( 'click', ( event ) => {
		const promo = event.target.closest( '.ssgsw-promo' );
		if ( promo ) {
			event.preventDefault();
			showUpgradePopup();
		}
	} );

	// Licence change: re-sync the sheet so its columns match the edition (as the removed buttons.js did).
	if ( ! isTrue( config.vendor_page ) && isTrue( config.ssgsw_license_trigger ) ) {
		showDialog( { title: __( 'Product sync to sheet', TEXT_DOMAIN ), message: __( 'Syncing data to the sheet.', TEXT_DOMAIN ) } );
		syncOnGoogleSheet();
	}
};

if ( document.readyState === 'loading' ) {
	document.addEventListener( 'DOMContentLoaded', init );
} else {
	init();
}
