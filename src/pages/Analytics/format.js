import { __, sprintf } from '@wordpress/i18n';

const TEXT_DOMAIN = 'stock-sync-with-google-sheet-for-woocommerce';

/**
 * Small formatting helpers shared by the analytics screens.
 */

const DEFAULT_MONEY_FORMAT = { code: '', symbol: '$', position: 'left', thousand_sep: ',', decimal_sep: '.', decimals: 2 };
const POSITIONS = [ 'left', 'right', 'left_space', 'right_space' ];
const KNOWN_SYMBOLS = { USD: '$', EUR: '€', GBP: '£', JPY: '¥', INR: '₹', BDT: '৳', CAD: '$', AUD: '$' };

let moneyFormat = { ...DEFAULT_MONEY_FORMAT };

/**
 * Sets the WooCommerce currency format (the `money_format` object every analytics response carries:
 * code, symbol, position, thousand_sep, decimal_sep, decimals). Called centrally when a response arrives.
 *
 * @param {Object} fmt Format from the server.
 */
export const setMoneyFormat = ( fmt ) => {
	if ( ! fmt || typeof fmt !== 'object' ) {
		return;
	}
	const decimals = Number( fmt.decimals );
	moneyFormat = {
		code: String( fmt.code || '' ),
		symbol: fmt.symbol === undefined || fmt.symbol === null ? DEFAULT_MONEY_FORMAT.symbol : String( fmt.symbol ),
		position: POSITIONS.includes( fmt.position ) ? fmt.position : 'left',
		thousand_sep: fmt.thousand_sep === undefined || fmt.thousand_sep === null ? ',' : String( fmt.thousand_sep ),
		decimal_sep: fmt.decimal_sep === undefined || fmt.decimal_sep === null || fmt.decimal_sep === '' ? '.' : String( fmt.decimal_sep ),
		decimals: Number.isFinite( decimals ) ? Math.min( 8, Math.max( 0, Math.round( decimals ) ) ) : 2,
	};
};

export const getMoneyFormat = () => moneyFormat;

const roundTo = ( n, d ) => {
	const r = Number( `${ Math.round( Number( `${ n }e${ d }` ) ) }e-${ d }` );
	return Number.isFinite( r ) ? r : n;
};

/**
 * THE money formatter for every client-formatted amount in the Analytics screens, settings previews and tiles.
 * It reproduces WooCommerce's wc_price(): the absolute value with the store's number of decimals, thousand and
 * decimal separators, then the currency symbol placed by the store's position (left "৳107.36", left_space
 * "৳ 107.36", right "107.36৳", right_space "107.36 ৳"), with a "-" before the whole string for negatives.
 * No Intl and no locale, so every browser shows the same text. Large amounts keep their decimals.
 * The format comes from setMoneyFormat(). `currency` / `symbol` only matter for an amount in a currency other
 * than the store's (multi-store) or while no WooCommerce format has arrived yet (locked preview sample).
 */
const formatMoney = ( value, currency = '', symbol = '' ) => {
	const f = moneyFormat;
	const raw = Number( value );
	const n = Number.isFinite( raw ) ? raw : 0;
	let sign = '';
	if ( n < 0 ) {
		sign = '-';
	}
	const fixed = roundTo( Math.abs( n ), f.decimals ).toFixed( f.decimals );
	const [ whole, frac ] = fixed.split( '.' );
	const grouped = whole.replace( /\B(?=(\d{3})+(?!\d))/g, f.thousand_sep );
	const amount = frac ? `${ grouped }${ f.decimal_sep }${ frac }` : grouped;
	let sym = f.symbol;
	if ( currency && f.code && currency !== f.code ) {
		sym = KNOWN_SYMBOLS[ currency ] || currency;
	} else if ( ! f.code ) {
		sym = symbol || ( currency ? KNOWN_SYMBOLS[ currency ] || currency : f.symbol );
	}
	switch ( f.position ) {
		case 'right':
			return `${ sign }${ amount }${ sym }`;
		case 'left_space':
			return `${ sign }${ sym } ${ amount }`;
		case 'right_space':
			return `${ sign }${ amount } ${ sym }`;
		default:
			return `${ sign }${ sym }${ amount }`;
	}
};

export const money = ( value, currency = '', symbol = '' ) => formatMoney( value, currency, symbol ).trim();

/** The one plain name for a forecast method, used by Settings, the Forecast page, the preview and the sidebar. */
export const forecastStyleName = ( method ) => ( method === 'holt' ? __( 'Growing or shrinking sales', TEXT_DOMAIN ) : __( 'Steady sales', TEXT_DOMAIN ) );

export const num = ( value, digits = 0 ) => ( Number( value ) || 0 ).toLocaleString( undefined, { maximumFractionDigits: digits } );

export const pct = ( value, digits = 1 ) => `${ ( Number( value ) || 0 ).toLocaleString( undefined, { maximumFractionDigits: digits } ) }%`;

/** "2026-04-22" -> "Apr 22, 2026" without timezone drift. */
export const niceDate = ( ymd, withYear = true ) => {
	if ( ! ymd ) {
		return '';
	}
	const [ y, m, d ] = String( ymd ).split( '-' ).map( Number );
	if ( ! y || ! m || ! d ) {
		return String( ymd );
	}
	return new Date( Date.UTC( y, m - 1, d ) ).toLocaleDateString( undefined, {
		timeZone: 'UTC',
		month: 'short',
		day: 'numeric',
		...( withYear ? { year: 'numeric' } : {} ),
	} );
};

export const rangeText = ( from, to ) => `${ niceDate( from, false ) } – ${ niceDate( to ) }`;

/** For sentences: "on Nov 25, 2026" for one day, "between Mar 1 and Apr 22, 2026" for a range. */
export const rangePhrase = ( from, to ) => {
	if ( ! from || ! to || from === to ) {
		return sprintf( __( 'on %s', TEXT_DOMAIN ), niceDate( to || from ) );
	}
	return sprintf( __( 'between %1$s and %2$s', TEXT_DOMAIN ), niceDate( from, false ), niceDate( to ) );
};

/** Compact number for chart AXIS tick labels only (1.2k, 3.4M); real amounts always go through money(). */
export const compact = ( value ) => {
	const n = Number( value ) || 0;
	const abs = Math.abs( n );
	if ( abs >= 1e6 ) {
		return `${ ( n / 1e6 ).toFixed( abs >= 1e7 ? 0 : 1 ) }M`;
	}
	if ( abs >= 1e3 ) {
		return `${ ( n / 1e3 ).toFixed( abs >= 1e4 ? 0 : 1 ) }k`;
	}
	return String( Math.round( n * 10 ) / 10 );
};

/** Download rows as a CSV file. */
export const downloadCsv = ( filename, header, rows ) => {
	const esc = ( v ) => {
		const s = v === null || v === undefined ? '' : String( v );
		// Neutralise spreadsheet formula injection (also tab / carriage-return led cells).
		const safe = /^[=+\-@\t\r]/.test( s ) && isNaN( Number( s ) ) ? `'${ s }` : s;
		return /[",\n\r]/.test( safe ) ? `"${ safe.replace( /"/g, '""' ) }"` : safe;
	};
	const csv = [ header, ...rows ].map( ( r ) => r.map( esc ).join( ',' ) ).join( '\n' );
	const blob = new window.Blob( [ '﻿' + csv ], { type: 'text/csv;charset=utf-8' } );
	const url = window.URL.createObjectURL( blob );
	const a = document.createElement( 'a' );
	a.href = url;
	a.download = filename;
	document.body.appendChild( a );
	a.click();
	document.body.removeChild( a );
	window.URL.revokeObjectURL( url );
};
