import { money as formatMoney } from '../../format';
import { useEffect, useState } from '@wordpress/element';
import { fetchOverview } from '../../api';

/** Clearly fake sample data, used until (or instead of) the store's own numbers. */
export const FAKE = {
	real: false,
	symbol: '$',
	products: [
		{ sku: 'HOODIE-BLK', name: 'Cotton Hoodie Black', cat: 'Clothing', units: 42, revenue: 1512, stock: 18 },
		{ sku: 'MUG-STEEL', name: 'Travel Mug Steel', cat: 'Kitchen', units: 38, revenue: 570, stock: 57 },
		{ sku: 'LAMP-DESK', name: 'Classic Desk Lamp', cat: 'Home', units: 31, revenue: 1209, stock: 8 },
		{ sku: 'MAT-YOGA', name: 'Yoga Mat Plus', cat: 'Sports', units: 27, revenue: 864, stock: 31 },
		{ sku: 'MOUSE-SLM', name: 'Wireless Mouse Slim', cat: 'Tech', units: 22, revenue: 550, stock: 13 },
		{ sku: 'POT-CERA', name: 'Ceramic Plant Pot', cat: 'Home', units: 19, revenue: 266, stock: 66 },
		{ sku: 'LANT-SOL', name: 'Solar Lantern Mini', cat: 'Outdoor', units: 14, revenue: 266, stock: 4 },
		{ sku: 'TEE-WHT', name: 'Basic Tee White', cat: 'Clothing', units: 11, revenue: 209, stock: 120 },
	],
	revenue: [ 320, 410, 380, 460, 430, 520, 610, 390, 420, 470, 450, 540, 580, 640, 410, 450, 500, 470, 560, 620, 690, 440, 480, 530, 510, 600, 650, 720 ],
};

let cache = null;
let inflight = null;

const fromOverview = ( data ) => {
	const top = data && data.summary && data.summary.top_skus;
	if ( ! top || ! top.length ) {
		return null;
	}
	const cats = [ 'Clothing', 'Kitchen', 'Home', 'Sports', 'Tech', 'Outdoor' ];
	const products = top.slice( 0, 8 ).map( ( s, i ) => ( {
		sku: String( s.sku || `SKU-${ i + 1 }` ),
		name: String( s.product || s.sku || `Product ${ i + 1 }` ),
		cat: cats[ i % cats.length ],
		units: Number( s.units || s.qty || Math.max( 5, 40 - i * 4 ) ),
		revenue: Number( s.revenue || 0 ),
		stock: FAKE.products[ i % FAKE.products.length ].stock,
	} ) );
	// A small store may have only a few SKUs: fill up with clearly fake ones so the preview has rows.
	FAKE.products.forEach( ( fake ) => {
		if ( products.length < 8 ) {
			products.push( fake );
		}
	} );
	const byDay = data.summary.by_day || [];
	return {
		real: true,
		symbol: data.currency_symbol || '$',
		currency: data.currency || '',
		products,
		revenue: byDay.length ? byDay.map( ( d ) => Number( d.revenue || 0 ) ) : FAKE.revenue,
	};
};

/** The store's own numbers when cheap to get (one overview request, once), else the fake sample. */
export const useSample = () => {
	const [ sample, setSample ] = useState( cache || FAKE );
	useEffect( () => {
		if ( cache ) {
			return undefined;
		}
		let alive = true;
		inflight = inflight || fetchOverview( { days: 28 } ).then( fromOverview ).catch( () => null );
		inflight.then( ( result ) => {
			cache = result || FAKE;
			if ( alive ) {
				setSample( cache );
			}
		} );
		return () => {
			alive = false;
		};
	}, [] );
	return sample;
};

const MONTHS = [ 'Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec' ];

/** "Nov 23" for today + offset days. */
export const dayLabel = ( offset = 0 ) => {
	const d = new Date();
	d.setDate( d.getDate() + offset );
	return `${ MONTHS[ d.getMonth() ] } ${ d.getDate() }`;
};

/** Money with the sample's symbol. */
export const money = ( symbol, n ) => formatMoney( n, cache && cache.currency ? cache.currency : '', symbol );
