/**
 * Date range helpers shared by common.jsx and DateRangeButton.jsx (no React, no circular imports).
 *
 * Range object: { days, from, to, auto, stay, latest, preset, compare }
 *  - from + to: an exact period (custom range, or a calendar preset such as "This month").
 *  - otherwise `days` ending on `to` (null = today in store time): the rolling presets.
 *  - preset: id from PRESETS, 'custom', or undefined (the built-in default, last 28 days).
 *  - compare: 'previous' (default) | 'last_year' | 'none'.
 *  - auto: the period was moved to end on the latest sale; stay: the user chose, do not auto-shift.
 */
import { __ } from '@wordpress/i18n';

const TEXT_DOMAIN = 'stock-sync-with-google-sheet-for-woocommerce';

/** Longest custom range the server accepts. */
export const MAX_RANGE_DAYS = 366;

export const PRESETS = [
	[ 'today', __( 'Today', TEXT_DOMAIN ) ],
	[ 'yesterday', __( 'Yesterday', TEXT_DOMAIN ) ],
	[ 'last_7', __( 'Last 7 days', TEXT_DOMAIN ) ],
	[ 'last_30', __( 'Last 30 days', TEXT_DOMAIN ) ],
	[ 'last_90', __( 'Last 90 days', TEXT_DOMAIN ) ],
	[ 'this_month', __( 'This month', TEXT_DOMAIN ) ],
	[ 'last_month', __( 'Last month', TEXT_DOMAIN ) ],
	[ 'last_12_months', __( 'Last 12 months', TEXT_DOMAIN ) ],
	[ 'ytd', __( 'Year to date', TEXT_DOMAIN ) ],
];

export const COMPARE_OPTIONS = [
	[ 'previous', __( 'Previous period', TEXT_DOMAIN ) ],
	[ 'last_year', __( 'Same period last year', TEXT_DOMAIN ) ],
	[ 'none', __( 'No comparison', TEXT_DOMAIN ) ],
];

/** Rolling presets: id => number of days ending today. */
const ROLLING = { today: 1, last_7: 7, last_30: 30, last_90: 90, last_12_months: 365 };

const pad = ( n ) => String( n ).padStart( 2, '0' );

/** Today in the browser's calendar, Y-m-d. */
export const todayStr = () => {
	const d = new Date();
	return `${ d.getFullYear() }-${ pad( d.getMonth() + 1 ) }-${ pad( d.getDate() ) }`;
};

/** Y-m-d plus n days (UTC maths, no timezone drift). */
export const addDays = ( ymd, n ) => {
	const [ y, m, d ] = ymd.split( '-' ).map( Number );
	return new Date( Date.UTC( y, m - 1, d + n ) ).toISOString().slice( 0, 10 );
};

/** Whole days between two Y-m-d dates (to - from). */
export const diffDays = ( from, to ) => Math.round( ( Date.parse( to ) - Date.parse( from ) ) / 86400000 );

/** Query params for a range: a custom `from`–`to`, or `days` ending on `to` (null = today in store time). */
export const rangeParams = ( range ) => ( {
	...( range.from && range.to
		? { from: range.from, to: range.to }
		: { days: range.days, ...( range.to ? { to: range.to } : {} ) } ),
	...( range.compare && range.compare !== 'previous' ? { compare: range.compare } : {} ),
} );

/** The from–to dates a range stands for. */
export const rangeDates = ( range ) => {
	if ( range.from && range.to ) {
		return [ range.from, range.to ];
	}
	const to = range.to || todayStr();
	return [ addDays( to, -( ( range.days || 28 ) - 1 ) ), to ];
};

/** Stable key of a range, for hook dependencies. */
export const rangeKey = ( range ) => `${ range.from || '' }|${ range.to || '' }|${ range.days }|${ range.compare || 'previous' }`;

/** What a preset id stands for, as range fields. `today` is injectable for tests. */
export const presetRange = ( id, today = todayStr() ) => {
	const base = { preset: id, auto: false, stay: true };
	if ( ROLLING[ id ] ) {
		return { ...base, days: ROLLING[ id ], from: null, to: null };
	}
	const [ y, m ] = today.split( '-' ).map( Number );
	let from = today;
	let to = today;
	if ( id === 'yesterday' ) {
		from = addDays( today, -1 );
		to = from;
	} else if ( id === 'this_month' ) {
		from = `${ y }-${ pad( m ) }-01`;
	} else if ( id === 'last_month' ) {
		const first = new Date( Date.UTC( y, m - 2, 1 ) );
		from = first.toISOString().slice( 0, 10 );
		to = addDays( `${ y }-${ pad( m ) }-01`, -1 );
	} else if ( id === 'ytd' ) {
		from = `${ y }-01-01`;
	}
	return { ...base, from, to, days: diffDays( from, to ) + 1 };
};

/** The range moved to end on the latest sale (same length). */
export const shiftToLatest = ( range ) => {
	const to = range.latest;
	if ( ! to ) {
		return range;
	}
	if ( range.from && range.to ) {
		const len = diffDays( range.from, range.to ) + 1;
		return { ...range, from: addDays( to, -( len - 1 ) ), to, auto: true, stay: false };
	}
	return { ...range, from: null, to, auto: true, stay: false };
};

/** The range back on today: the same preset again, or the same length ending today. */
export const backToToday = ( range ) => {
	if ( range.preset && range.preset !== 'custom' && PRESETS.some( ( p ) => p[ 0 ] === range.preset ) ) {
		return { ...range, ...presetRange( range.preset ) };
	}
	const [ f, t ] = rangeDates( range );
	const len = Math.min( MAX_RANGE_DAYS, diffDays( f, t ) + 1 );
	return { ...range, from: null, to: null, days: len, preset: undefined, auto: false, stay: true };
};

/** Name of the preset a range stands for ('' when it is a plain custom or shifted period). */
export const presetLabel = ( range ) => {
	if ( range.preset && range.preset !== 'custom' ) {
		const hit = PRESETS.find( ( p ) => p[ 0 ] === range.preset );
		return hit ? hit[ 1 ] : '';
	}
	if ( ! range.preset && ! range.from && ! range.to && range.days ) {
		const hit = PRESETS.find( ( p ) => ROLLING[ p[ 0 ] ] === range.days );
		/* translators: %d: number of days */
		return hit ? hit[ 1 ] : '';
	}
	return '';
};

const STORE_KEY = 'ssgsw_an_range_v1';

/** Remember the user's choice (never throws). */
export const saveRange = ( range ) => {
	try {
		window.localStorage.setItem( STORE_KEY, JSON.stringify( {
			preset: range.preset || null,
			days: range.days || 28,
			compare: range.compare || 'previous',
			from: range.preset === 'custom' ? range.from : null,
			to: range.preset === 'custom' ? range.to : null,
		} ) );
	} catch ( e ) {
		// Storage blocked: nothing to remember.
	}
};

/** The remembered choice as range fields, or null. */
export const loadRange = () => {
	try {
		const raw = window.localStorage.getItem( STORE_KEY );
		const s = raw ? JSON.parse( raw ) : null;
		if ( ! s || typeof s !== 'object' ) {
			return null;
		}
		const compare = [ 'previous', 'last_year', 'none' ].includes( s.compare ) ? s.compare : 'previous';
		if ( s.preset === 'custom' && /^\d{4}-\d{2}-\d{2}$/.test( s.from || '' ) && /^\d{4}-\d{2}-\d{2}$/.test( s.to || '' ) ) {
			return { preset: 'custom', from: s.from, to: s.to, days: diffDays( s.from, s.to ) + 1, auto: false, stay: true, compare };
		}
		if ( PRESETS.some( ( p ) => p[ 0 ] === s.preset ) ) {
			return { ...presetRange( s.preset ), compare };
		}
		return { compare, ...( Number.isInteger( s.days ) && s.days >= 1 && s.days <= MAX_RANGE_DAYS ? { days: s.days } : {} ) };
	} catch ( e ) {
		return null;
	}
};
