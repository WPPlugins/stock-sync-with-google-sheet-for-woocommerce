import { useEffect, useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import { Card, Delta, EmptyState, ErrorBox, NoSalesState, Pager, StatusBadge, rangeParams, useReport, rangeKey } from './common';
import PageHeader from './ui/PageHeader';
import { SkeletonRegion, SkeletonTable } from './ui/Skeleton';
import { Sparkline } from './charts';
import { fetchSkus } from './api';
import { money, num, rangePhrase, rangeText } from './format';
import SkuDrawer from './SkuDrawer';

const TEXT_DOMAIN = 'stock-sync-with-google-sheet-for-woocommerce';
const LIMIT = 25;

const SORTS = [
	[ 'revenue', __( 'Revenue', TEXT_DOMAIN ) ],
	[ 'units', __( 'Units sold', TEXT_DOMAIN ) ],
	[ 'change', __( 'Change', TEXT_DOMAIN ) ],
];
const STATUSES = [
	[ '', __( 'All stock statuses', TEXT_DOMAIN ) ],
	[ 'instock', __( 'In stock', TEXT_DOMAIN ) ],
	[ 'lowstock', __( 'Low stock', TEXT_DOMAIN ) ],
	[ 'outofstock', __( 'Out of stock', TEXT_DOMAIN ) ],
	[ 'onbackorder', __( 'Backorder', TEXT_DOMAIN ) ],
	[ 'unmanaged', __( 'Not tracked', TEXT_DOMAIN ) ],
];

/** Debounce a changing value. */
function useDebounced( value, ms = 350 ) {
	const [ v, setV ] = useState( value );
	useEffect( () => {
		const t = setTimeout( () => setV( value ), ms );
		return () => clearTimeout( t );
	}, [ value, ms ] );
	return v;
}

export default function Skus( { range, setRange } ) {
	const [ search, setSearch ] = useState( '' );
	const [ category, setCategory ] = useState( '' );
	const [ status, setStatus ] = useState( '' );
	const [ sort, setSort ] = useState( 'revenue' );
	const [ page, setPage ] = useState( 1 );
	const [ openSku, setOpenSku ] = useState( '' );
	const q = useDebounced( search );
	const cat = useDebounced( category );

	useEffect( () => setPage( 1 ), [ q, cat, status, sort, rangeKey( range ) ] );
	// "Change" needs a comparison: fall back to revenue when it is switched off.
	useEffect( () => {
		if ( range.compare === 'none' && sort === 'change' ) {
			setSort( 'revenue' );
		}
	}, [ range.compare ] ); // eslint-disable-line react-hooks/exhaustive-deps

	const { data, loading, error, reload } = useReport(
		() => fetchSkus( { ...rangeParams( range ), search: q, category: cat, stock_status: status, sort, limit: LIMIT, page } ),
		[ rangeKey( range ), q, cat, status, sort, page ]
	);

	const filtered = !! ( q || cat || status );
	const compare = ( range.compare || 'previous' ) !== 'none';
	const clearFilters = () => {
		setSearch( '' );
		setCategory( '' );
		setStatus( '' );
	};
	const skus = ( data && data.skus ) || [];

	return (
		<div className="ssgsw-an-screen">
			<PageHeader
				title={ __( 'Products', TEXT_DOMAIN ) }
				description={ __( 'Sales and stock for every product, with a trend for the last 7 days.', TEXT_DOMAIN ) }
				range={ range }
				setRange={ setRange }
				timezone={ data && data.timezone }
				onRefresh={ reload }
				refreshing={ loading && !! data }
			/>

			<div className="ssgsw-toolbar" role="search">
				<input type="search" className="ssgsw-analytics-input ssgsw-toolbar__search" placeholder={ __( 'Search by SKU or product', TEXT_DOMAIN ) } aria-label={ __( 'Search by SKU or product', TEXT_DOMAIN ) } value={ search } onChange={ ( e ) => setSearch( e.target.value ) } />
				<input type="text" className="ssgsw-analytics-input" placeholder={ __( 'Category', TEXT_DOMAIN ) } aria-label={ __( 'Category', TEXT_DOMAIN ) } value={ category } onChange={ ( e ) => setCategory( e.target.value ) } />
				<select className="ssgsw-analytics-input" aria-label={ __( 'Stock status', TEXT_DOMAIN ) } value={ status } onChange={ ( e ) => setStatus( e.target.value ) }>
					{ STATUSES.map( ( [ v, l ] ) => <option key={ v } value={ v }>{ l }</option> ) }
				</select>
				<select className="ssgsw-analytics-input" aria-label={ __( 'Sort by', TEXT_DOMAIN ) } value={ sort } onChange={ ( e ) => setSort( e.target.value ) }>
					{ SORTS.filter( ( [ v ] ) => compare || v !== 'change' ).map( ( [ v, l ] ) => <option key={ v } value={ v }>{ sprintf( __( 'Sort by %s', TEXT_DOMAIN ), l.toLowerCase() ) }</option> ) }
				</select>
				{ filtered && <button type="button" className="ssgsw-link" onClick={ clearFilters }>{ __( 'Clear filters', TEXT_DOMAIN ) }</button> }
			</div>

			{ loading && ! data && <SkeletonRegion><SkeletonTable rows={ 10 } cols={ 7 } /></SkeletonRegion> }
			{ error && <ErrorBox message={ error } onRetry={ reload } /> }

			{ data && ! skus.length && ( filtered ? (
				<EmptyState
					title={ __( 'No products match your filters', TEXT_DOMAIN ) }
					action={ <button type="button" className="ssgsw-analytics-btn ssgsw-analytics-btn--secondary" onClick={ clearFilters }>{ __( 'Clear filters', TEXT_DOMAIN ) }</button> }
				>
					{ sprintf( __( 'Nothing found %s.', TEXT_DOMAIN ), rangePhrase( data.from, data.to ) ) }
				</EmptyState>
			) : (
				<NoSalesState from={ data.from } to={ data.to } range={ range } setRange={ setRange } latest={ data.latest_sale_date } />
			) ) }

			{ data && skus.length > 0 && (
				<Card className={ `ssgsw-an-card--flush${ loading ? ' is-refreshing' : '' }` }>
					<div className="ssgsw-table-wrap ssgsw-table-wrap--sticky">
						<table className="ssgsw-table">
							<thead>
								<tr>
									<th>{ __( 'SKU', TEXT_DOMAIN ) }</th>
									<th>{ __( 'Product', TEXT_DOMAIN ) }</th>
									<th className="is-num">{ __( 'Units', TEXT_DOMAIN ) }</th>
									<th className="is-num">{ __( 'Revenue', TEXT_DOMAIN ) }</th>
									{ compare && <th className="is-num">{ __( 'Change', TEXT_DOMAIN ) }</th> }
									<th>{ __( 'Last 7 days', TEXT_DOMAIN ) }</th>
									<th className="is-num">{ __( 'Stock', TEXT_DOMAIN ) }</th>
									<th className="is-num">{ __( 'Days of stock', TEXT_DOMAIN ) }</th>
									<th>{ __( 'Status', TEXT_DOMAIN ) }</th>
								</tr>
							</thead>
							<tbody>
								{ skus.map( ( s ) => (
									<tr key={ s.sku } onClick={ () => setOpenSku( s.sku ) }>
										<td><button type="button" className="ssgsw-link" onClick={ ( e ) => { e.stopPropagation(); setOpenSku( s.sku ); } }>{ s.sku }</button></td>
										<td className="ssgsw-table__product"><span title={ s.product }>{ s.product }</span>{ s.category ? <small>{ s.category }</small> : null }</td>
										<td className="is-num">{ num( s.units ) }</td>
										<td className="is-num">{ money( s.revenue, data.currency, data.currency_symbol ) }</td>
										{ compare && <td className="is-num"><Delta value={ s.change_pct } /></td> }
										<td><Sparkline values={ s.spark } ariaLabel={ sprintf( __( '%1$s units per day, last 7 days: %2$s', TEXT_DOMAIN ), s.sku, ( s.spark || [] ).join( ', ' ) ) } /></td>
										<td className="is-num">{ s.stock === null || s.stock === undefined ? '–' : num( s.stock ) }</td>
										<td className="is-num">{ s.days_of_cover === null || s.days_of_cover === undefined ? '–' : num( s.days_of_cover, 1 ) }</td>
										<td><StatusBadge status={ s.stock_status } /></td>
									</tr>
								) ) }
							</tbody>
						</table>
					</div>
					<div className="ssgsw-table-foot">
						<span>{ sprintf( _n( '%d product', '%d products', Number( data.total ) || 0, TEXT_DOMAIN ), data.total ) }</span>
						<Pager total={ data.total } limit={ LIMIT } page={ page } onPage={ setPage } />
					</div>
				</Card>
			) }

			{ openSku && data && <SkuDrawer sku={ openSku } range={ range } currency={ data.currency } symbol={ data.currency_symbol } onClose={ () => setOpenSku( '' ) } /> }
		</div>
	);
}
