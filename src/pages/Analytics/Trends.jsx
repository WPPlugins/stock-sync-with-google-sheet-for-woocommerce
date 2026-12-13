import { useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { BarList, Heatmap, LineChart, COLOR_PREV } from './charts';
import { Card, Delta, ErrorBox, NoSalesState, rangeParams, useReport, rangeKey } from './common';
import PageHeader from './ui/PageHeader';
import { SkeletonCard, SkeletonRegion } from './ui/Skeleton';
import { fetchTrends } from './api';
import { money, num, pct, rangeText } from './format';

const TEXT_DOMAIN = 'stock-sync-with-google-sheet-for-woocommerce';

const METRICS = [
	[ 'revenue', __( 'Revenue', TEXT_DOMAIN ) ],
	[ 'orders', __( 'Orders', TEXT_DOMAIN ) ],
	[ 'units', __( 'Units', TEXT_DOMAIN ) ],
];
const INTERVALS = [
	[ 'day', __( 'Daily', TEXT_DOMAIN ) ],
	[ 'week', __( 'Weekly', TEXT_DOMAIN ) ],
	[ 'month', __( 'Monthly', TEXT_DOMAIN ) ],
];

function Movers( { rows } ) {
	return (
		<div className="ssgsw-movers">
			{ rows && rows.length ? (
				<ul>
					{ rows.map( ( r ) => (
						<li key={ r.sku }>
							<span title={ r.product }><strong>{ r.sku }</strong><small>{ r.product }</small></span>
							<Delta value={ r.change_pct } />
						</li>
					) ) }
				</ul>
			) : (
				<p className="ssgsw-analytics-muted">{ __( 'None in this period.', TEXT_DOMAIN ) }</p>
			) }
		</div>
	);
}

export default function Trends( { range, setRange } ) {
	const [ metric, setMetric ] = useState( 'revenue' );
	const [ interval, setIntervalValue ] = useState( 'day' );
	const compare = ( range.compare || 'previous' ) !== 'none';
	const lastYear = range.compare === 'last_year';
	const { data, loading, error, reload } = useReport(
		() => fetchTrends( { ...rangeParams( range ), metric, interval } ),
		[ rangeKey( range ), metric, interval ]
	);

	const series = ( data && data.series ) || [];
	const hasData = series.some( ( p ) => Number( p.value ) > 0 );
	const fmt = ( v ) => ( metric === 'revenue' ? money( v, data.currency, data.currency_symbol ) : num( v ) );
	const hasPrev = series.some( ( p ) => p.previous !== null && p.previous !== undefined );

	return (
		<div className="ssgsw-an-screen">
			<PageHeader
				title={ __( 'Trends', TEXT_DOMAIN ) }
				description={ __( 'How sales move over time, when customers order and which products are rising or falling.', TEXT_DOMAIN ) }
				range={ range }
				setRange={ setRange }
				timezone={ data && data.timezone }
				onRefresh={ reload }
				refreshing={ loading && !! data }
			/>

			{ loading && ! data && <SkeletonRegion><SkeletonCard chart height={ 260 } /><div className="ssgsw-an-cols"><SkeletonCard chart height={ 160 } /><SkeletonCard /></div></SkeletonRegion> }
			{ error && <ErrorBox message={ error } onRetry={ reload } /> }

			{ data && ! hasData && <NoSalesState from={ data.from } to={ data.to } range={ range } setRange={ setRange } latest={ data.latest_sale_date } /> }

			{ data && hasData && (
				<div className={ loading ? 'is-refreshing' : '' }>
					<Card
						title={ sprintf( __( '%s over time', TEXT_DOMAIN ), ( METRICS.find( ( m ) => m[ 0 ] === metric ) || [ '', '' ] )[ 1 ] ) }
						actions={ (
							<div className="ssgsw-card-tools">
								<select className="ssgsw-analytics-input ssgsw-an-select" aria-label={ __( 'Show', TEXT_DOMAIN ) } value={ metric } onChange={ ( e ) => setMetric( e.target.value ) }>
									{ METRICS.map( ( [ v, l ] ) => <option key={ v } value={ v }>{ l }</option> ) }
								</select>
								<select className="ssgsw-analytics-input ssgsw-an-select" aria-label={ __( 'Group by', TEXT_DOMAIN ) } value={ interval } onChange={ ( e ) => setIntervalValue( e.target.value ) }>
									{ INTERVALS.map( ( [ v, l ] ) => <option key={ v } value={ v }>{ l }</option> ) }
								</select>
							</div>
						) }
					>
						<LineChart
							labels={ series.map( ( p ) => p.label ) }
							series={ [
								...( compare && hasPrev ? [ { name: lastYear ? __( 'Same period last year', TEXT_DOMAIN ) : __( 'Previous period', TEXT_DOMAIN ), values: series.map( ( p ) => p.previous ), color: COLOR_PREV, dashed: true } ] : [] ),
								{ name: __( 'This period', TEXT_DOMAIN ), values: series.map( ( p ) => p.value ), area: true },
							] }
							format={ fmt }
							ariaLabel={ sprintf( __( '%1$s, %2$s', TEXT_DOMAIN ), metric, rangeText( data.from, data.to ) ) }
						/>
					</Card>

					<div className="ssgsw-an-cols">
						<Card title={ __( 'When customers order', TEXT_DOMAIN ) } className="ssgsw-an-cols__wide" subtitle={ __( 'Darker means more orders', TEXT_DOMAIN ) }>
							{ data.heatmap && data.heatmap.matrix ? (
								<Heatmap weekdays={ data.heatmap.weekdays } hours={ data.heatmap.hours } matrix={ data.heatmap.matrix } />
							) : (
								<p className="ssgsw-analytics-muted">{ __( 'No order times available.', TEXT_DOMAIN ) }</p>
							) }
						</Card>
						<Card title={ __( 'Category share', TEXT_DOMAIN ) }>
							{ data.category_share && data.category_share.length ? (
								<BarList
									ariaLabel={ __( 'Revenue share by category', TEXT_DOMAIN ) }
									rows={ data.category_share.slice( 0, 8 ).map( ( c ) => ( { label: c.name, value: c.share_pct, sub: money( c.revenue, data.currency, data.currency_symbol ) } ) ) }
									format={ ( v ) => pct( v ) }
								/>
							) : (
								<p className="ssgsw-analytics-muted">{ __( 'No category data.', TEXT_DOMAIN ) }</p>
							) }
						</Card>
					</div>

					{ compare && (
						<div className="ssgsw-an-cols ssgsw-an-cols--even">
							<Card title={ lastYear ? __( 'Rising products (units vs last year)', TEXT_DOMAIN ) : __( 'Rising products (units vs previous period)', TEXT_DOMAIN ) }>
								<Movers rows={ data.movers && data.movers.rising } />
							</Card>
							<Card title={ lastYear ? __( 'Falling products (units vs last year)', TEXT_DOMAIN ) : __( 'Falling products (units vs previous period)', TEXT_DOMAIN ) }>
								<Movers rows={ data.movers && data.movers.falling } />
							</Card>
						</div>
					) }

					{ data.refunds_by_sku && data.refunds_by_sku.length > 0 && (
						<Card title={ __( 'Refunds by SKU', TEXT_DOMAIN ) }>
							<BarList
								ariaLabel={ __( 'Refunds by SKU', TEXT_DOMAIN ) }
								rows={ data.refunds_by_sku.slice( 0, 8 ).map( ( r ) => ( { label: r.sku, sub: r.product, value: r.amount } ) ) }
								format={ ( v ) => money( v, data.currency, data.currency_symbol ) }
								color="#d63031"
							/>
						</Card>
					) }
				</div>
			) }
		</div>
	);
}
