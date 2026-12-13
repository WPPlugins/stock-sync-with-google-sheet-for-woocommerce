import { __, _n, sprintf } from '@wordpress/i18n';
import { Drawer, Loading, ErrorBox, StatusBadge, Card, useReport, EmptyState, rangeKey, rangeParams } from './common';
import { LineChart } from './charts';
import { fetchSku } from './api';
import { money, num, niceDate, rangePhrase, rangeText } from './format';

const TEXT_DOMAIN = 'stock-sync-with-google-sheet-for-woocommerce';

/** Detail drawer for one SKU over the selected range. */
export default function SkuDrawer( { sku, range, currency, symbol, onClose } ) {
	const { data, loading, error, reload } = useReport( () => fetchSku( sku, rangeParams( range ) ), [ sku, rangeKey( range ) ] );
	const row = data && data.sku;
	const daily = ( data && data.daily ) || [];
	const hasSales = daily.some( ( d ) => d.units > 0 || d.revenue > 0 );

	return (
		<Drawer title={ sprintf( __( 'SKU %s', TEXT_DOMAIN ), sku ) } onClose={ onClose }>
			{ loading && ! data && <Loading /> }
			{ error && <ErrorBox message={ error } onRetry={ reload } /> }
			{ data && row && (
				<>
					<p className="ssgsw-drawer__product">{ row.product }{ row.category ? <small>{ row.category }</small> : null }</p>
					<dl className="ssgsw-facts">
						<div><dt>{ __( 'Stock', TEXT_DOMAIN ) }</dt><dd>{ data.stock === null || data.stock === undefined ? '–' : num( data.stock ) } <StatusBadge status={ row.stock_status } /></dd></div>
						<div><dt>{ __( 'Days of cover', TEXT_DOMAIN ) }</dt><dd>{ data.days_of_cover === null || data.days_of_cover === undefined ? '–' : num( data.days_of_cover, 1 ) }</dd></div>
						<div><dt>{ __( 'Units sold', TEXT_DOMAIN ) }</dt><dd>{ num( row.units ) }</dd></div>
						<div><dt>{ __( 'Revenue', TEXT_DOMAIN ) }</dt><dd>{ money( row.revenue, currency, symbol ) }</dd></div>
						<div><dt>{ __( 'Last sale', TEXT_DOMAIN ) }</dt><dd>{ data.last_sale ? niceDate( data.last_sale ) : '–' }</dd></div>
						<div><dt>{ __( 'Best day', TEXT_DOMAIN ) }</dt><dd>{ data.best_day ? sprintf( _n( '%1$s (%2$d unit)', '%1$s (%2$d units)', Number( data.best_day.units ) || 0, TEXT_DOMAIN ), niceDate( data.best_day.date ), data.best_day.units ) : '–' }</dd></div>
					</dl>
					<Card title={ __( 'Units per day', TEXT_DOMAIN ) }>
						{ hasSales ? (
							<LineChart
								labels={ daily.map( ( d ) => niceDate( d.date, false ) ) }
								series={ [ { name: __( 'Units', TEXT_DOMAIN ), values: daily.map( ( d ) => d.units ), area: true } ] }
								height={ 200 }
								format={ ( v ) => num( v ) }
								ariaLabel={ sprintf( __( 'Units per day for %s', TEXT_DOMAIN ), sku ) }
							/>
						) : (
							<EmptyState title={ __( 'No sales for this SKU', TEXT_DOMAIN ) }>
								{ sprintf( __( 'Nothing sold %s.', TEXT_DOMAIN ), rangePhrase( data.from, data.to ) ) }
							</EmptyState>
						) }
					</Card>
				</>
			) }
		</Drawer>
	);
}
