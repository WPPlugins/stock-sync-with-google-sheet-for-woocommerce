import { useEffect, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { useNavigate } from 'react-router-dom';
import { Card, Delta, EmptyState, ErrorBox, NoSalesState, SeverityChip, compareText, rangeKey, rangeParams, reportPath, settingsPath, useReport } from './common';
import Markdown from './Markdown';
import { BarList, LineChart } from './charts';
import { fetchAnalyticsSettings, fetchOverview, fetchSyncStatus } from './api';
import { money, num, pct, niceDate, rangeText } from './format';
import SkuDrawer from './SkuDrawer';
import PageHeader from './ui/PageHeader';
import { SkeletonCard, SkeletonKpis, SkeletonRegion } from './ui/Skeleton';
import { backToToday } from './ui/rangeUtils';

const TEXT_DOMAIN = 'stock-sync-with-google-sheet-for-woocommerce';
const DONE_KEY = 'ssgsw_an_started_done';

const KPIS = [
	[ 'revenue', __( 'Revenue', TEXT_DOMAIN ), 'money', false ],
	[ 'orders', __( 'Orders', TEXT_DOMAIN ), 'num', false ],
	[ 'units', __( 'Units sold', TEXT_DOMAIN ), 'num', false ],
	[ 'aov', __( 'Average order value', TEXT_DOMAIN ), 'money', false ],
	[ 'refunds', __( 'Refunds', TEXT_DOMAIN ), 'money', true ],
	[ 'refund_rate', __( 'Refund rate', TEXT_DOMAIN ), 'pct', true ],
];

const STOCK_TILES = [
	[ 'out_of_stock', __( 'Out of stock', TEXT_DOMAIN ), 'bad' ],
	[ 'low_stock', __( 'Low stock', TEXT_DOMAIN ), 'warn' ],
	[ 'at_risk', __( 'At risk', TEXT_DOMAIN ), 'warn' ],
	[ 'overstock', __( 'Overstock', TEXT_DOMAIN ), 'info' ],
	[ 'dead_stock', __( 'Not selling', TEXT_DOMAIN ), 'muted' ],
];

const Check = ( { done } ) => (
	<span className={ `ssgsw-steps__mark${ done ? ' is-done' : '' }` } aria-hidden="true">
		{ done ? (
			<svg width="12" height="12" viewBox="0 0 12 12" fill="none"><path d="m2.5 6.2 2.2 2.2 4.8-5" stroke="currentColor" strokeWidth="1.8" strokeLinecap="round" strokeLinejoin="round" /></svg>
		) : null }
	</span>
);

/** "Get started" checklist; hides itself when every step is done or the user dismisses it. */
function GetStarted() {
	const navigate = useNavigate();
	const [ state, setState ] = useState( null ); // { enabled, synced, started }
	const [ hidden, setHidden ] = useState( () => {
		try {
			return window.localStorage.getItem( DONE_KEY ) === '1';
		} catch ( e ) {
			return false;
		}
	} );
	const [ opened, setOpened ] = useState( false ); // "Open the sidebar" ticked by the user

	useEffect( () => {
		if ( hidden ) {
			return;
		}
		Promise.all( [ fetchAnalyticsSettings().catch( () => null ), fetchSyncStatus().catch( () => null ) ] ).then( ( [ settings, sync ] ) => {
			const s = sync && sync.sync;
			const last = s && s.last_sync;
			const apps = s && s.apps_script;
			setState( {
				enabled: !! ( settings && settings.settings && settings.settings.enabled ),
				synced: !! ( last && last.status === 'ok' ) || !! ( apps && apps.last_run ),
				started: !! ( s && ( last || apps ) ),
			} );
		} );
	}, [ hidden ] );

	if ( hidden || ! state ) {
		return null;
	}
	const steps = [
		{ key: 'sheet', done: state.started, title: __( 'Connect your Google Sheet', TEXT_DOMAIN ), text: __( 'Your sheet receives the daily sales numbers.', TEXT_DOMAIN ), action: __( 'Open settings', TEXT_DOMAIN ), go: () => navigate( settingsPath() ) },
		{ key: 'on', done: state.enabled, title: __( 'Turn on Sales Analytics', TEXT_DOMAIN ), text: __( 'Tracks daily sales for every product.', TEXT_DOMAIN ), action: __( 'Open settings', TEXT_DOMAIN ), go: () => navigate( settingsPath() ) },
		{ key: 'sync', done: state.synced, title: __( 'Run the first sync', TEXT_DOMAIN ), text: __( 'Fills the sheet with your latest sales.', TEXT_DOMAIN ), action: __( 'Sync now', TEXT_DOMAIN ), go: () => navigate( settingsPath() ) },
		{ key: 'sidebar', done: opened, title: __( 'Open the sidebar in Google Sheets', TEXT_DOMAIN ), text: __( 'In your sheet choose Stock Sync, then Sales Analytics.', TEXT_DOMAIN ), action: __( 'I did this', TEXT_DOMAIN ), go: () => setOpened( true ) },
	];
	const finished = steps.every( ( s ) => s.done );
	const dismiss = () => {
		try {
			window.localStorage.setItem( DONE_KEY, '1' );
		} catch ( e ) {
			// Not remembered; shows again next time.
		}
		setHidden( true );
	};

	return (
		<Card
			className="ssgsw-start"
			title={ __( 'Get started', TEXT_DOMAIN ) }
			actions={ <button type="button" className="ssgsw-link" onClick={ dismiss }>{ finished ? __( 'Done', TEXT_DOMAIN ) : __( 'Hide', TEXT_DOMAIN ) }</button> }
		>
			<ol className="ssgsw-steps">
				{ steps.map( ( s ) => (
					<li key={ s.key } className={ s.done ? 'is-done' : '' }>
						<Check done={ s.done } />
						<div>
							<strong>{ s.title }</strong>
							<span>{ s.text }</span>
						</div>
						{ ! s.done && <button type="button" className="ssgsw-analytics-btn ssgsw-analytics-btn--secondary" onClick={ s.go }>{ s.action }</button> }
						{ s.done && <span className="screen-reader-text">{ __( 'Done', TEXT_DOMAIN ) }</span> }
					</li>
				) ) }
			</ol>
		</Card>
	);
}

export default function Overview( { range, setRange } ) {
	const navigate = useNavigate();
	const [ openSku, setOpenSku ] = useState( '' );
	const { data, loading, error, reload } = useReport( () => fetchOverview( rangeParams( range ) ), [ rangeKey( range ) ] );

	const summary = data && data.summary;
	const kpis = summary && summary.kpis;
	const empty = !! kpis && ! kpis.orders.value && ! kpis.revenue.value && ! kpis.units.value;
	const latest = data && data.latest_sale_date;
	const compare = ( range.compare || 'previous' ) !== 'none';
	const cmpText = compareText( range );

	// Default range: when the recent days are empty, end on the latest day that has sales (once).
	useEffect( () => {
		if ( data && empty && ! range.to && ! range.auto && ! range.stay && latest && summary && latest < summary.from ) {
			setRange( { ...range, to: latest, auto: true } );
		}
	}, [ data ] ); // eslint-disable-line react-hooks/exhaustive-deps

	const fmt = ( type, v ) => ( type === 'money' ? money( v, data.currency, data.currency_symbol ) : type === 'pct' ? pct( v ) : num( v ) );
	const brief = data && data.insights && data.insights.find( ( i ) => i.key === 'ai_brief' );
	const insights = ( data && data.insights ? data.insights : [] ).filter( ( i ) => i.key !== 'ai_brief' );

	return (
		<div className="ssgsw-an-screen">
			<PageHeader
				title={ __( 'Overview', TEXT_DOMAIN ) }
				description={ __( 'How your store is selling and what needs your attention.', TEXT_DOMAIN ) }
				range={ range }
				setRange={ setRange }
				timezone={ data && data.timezone }
				onRefresh={ reload }
				refreshing={ loading && !! data }
			/>

			<GetStarted />

			{ range.auto && range.to && (
				<p className="ssgsw-analytics-note">
					{ sprintf( __( 'The last days have no sales, so this shows the period ending on %s, your latest sale.', TEXT_DOMAIN ), niceDate( range.to ) ) }
					{ ' ' }
					<button type="button" className="ssgsw-link" onClick={ () => setRange( backToToday( range ) ) }>{ __( 'Back to today', TEXT_DOMAIN ) }</button>
				</p>
			) }

			{ loading && ! data && (
				<SkeletonRegion>
					<SkeletonKpis count={ 6 } />
					<SkeletonCard chart height={ 240 } />
					<div className="ssgsw-an-cols ssgsw-an-cols--even"><SkeletonCard /><SkeletonCard /></div>
				</SkeletonRegion>
			) }
			{ error && <ErrorBox message={ error } onRetry={ reload } /> }

			{ data && empty && <NoSalesState from={ data.from } to={ data.to } range={ range } setRange={ setRange } latest={ latest } /> }

			{ data && ! empty && (
				<div className={ loading ? 'is-refreshing' : '' }>
					<div className="ssgsw-kpis ssgsw-kpis--six">
						{ KPIS.map( ( [ key, label, type, invert ] ) => (
							<div key={ key } className="ssgsw-kpi">
								<span className="ssgsw-kpi__label">{ label }</span>
								<strong className="ssgsw-kpi__value">{ fmt( type, kpis[ key ].value ) }</strong>
								{ compare && kpis[ key ].previous !== undefined && (
									<span className="ssgsw-kpi__meta">
										<Delta value={ kpis[ key ].change_pct } invert={ invert } />
										<small>{ cmpText }</small>
									</span>
								) }
							</div>
						) ) }
					</div>

					<Card title={ __( 'Revenue per day', TEXT_DOMAIN ) }>
						<LineChart
							labels={ summary.by_day.map( ( d ) => d.label ) }
							series={ [ { name: __( 'Revenue', TEXT_DOMAIN ), values: summary.by_day.map( ( d ) => d.revenue ), area: true } ] }
							format={ ( v ) => money( v, data.currency, data.currency_symbol ) }
							ariaLabel={ sprintf( __( 'Revenue per day, %s', TEXT_DOMAIN ), rangeText( data.from, data.to ) ) }
						/>
					</Card>

					<div className="ssgsw-an-cols ssgsw-an-cols--even">
						<Card title={ __( 'Stock alerts', TEXT_DOMAIN ) } actions={ <button type="button" className="ssgsw-link" onClick={ () => navigate( reportPath( 'stock-health' ) ) }>{ __( 'Open Stock', TEXT_DOMAIN ) }</button> }>
							{ data.stock && data.stock.counts ? (
								<ul className="ssgsw-alerts">
									{ STOCK_TILES.map( ( [ key, label, tone ] ) => (
										<li key={ key } className={ `ssgsw-alerts__item ssgsw-alerts__item--${ tone }` }>
											<strong>{ num( data.stock.counts[ key ] ) }</strong>
											<span>{ label }</span>
										</li>
									) ) }
								</ul>
							) : (
								<EmptyState title={ __( 'Stock is not available yet', TEXT_DOMAIN ) }>{ __( 'It appears after the first sync.', TEXT_DOMAIN ) }</EmptyState>
							) }
						</Card>

						<Card title={ __( 'Top insights', TEXT_DOMAIN ) } actions={ <button type="button" className="ssgsw-link" onClick={ () => navigate( reportPath( 'insights' ) ) }>{ __( 'All insights', TEXT_DOMAIN ) }</button> }>
							{ insights.length ? (
								<ul className="ssgsw-insight-list ssgsw-insight-list--compact">
									{ insights.map( ( i ) => (
										<li key={ i.key }>
											<SeverityChip severity={ i.severity } />
											<div><strong>{ i.title }</strong><Markdown text={ i.message } /></div>
										</li>
									) ) }
								</ul>
							) : (
								<EmptyState title={ __( 'Nothing to flag', TEXT_DOMAIN ) }>{ __( 'No insights for this period.', TEXT_DOMAIN ) }</EmptyState>
							) }
						</Card>
					</div>

					<Card title={ __( 'Top products', TEXT_DOMAIN ) } actions={ <button type="button" className="ssgsw-link" onClick={ () => navigate( reportPath( 'skus' ) ) }>{ __( 'All products', TEXT_DOMAIN ) }</button> }>
						{ summary.top_skus.length ? (
							<div className="ssgsw-table-wrap">
								<table className="ssgsw-table ssgsw-table--clickable">
									<thead>
										<tr>
											<th>{ __( 'Product', TEXT_DOMAIN ) }</th>
											<th className="is-num">{ __( 'Units', TEXT_DOMAIN ) }</th>
											<th className="is-num">{ __( 'Revenue', TEXT_DOMAIN ) }</th>
											{ compare && <th className="is-num">{ __( 'Change', TEXT_DOMAIN ) }</th> }
										</tr>
									</thead>
									<tbody>
										{ summary.top_skus.slice( 0, 6 ).map( ( s ) => (
											<tr key={ s.sku } onClick={ () => setOpenSku( s.sku ) }>
												<td className="ssgsw-table__product">
													<button type="button" className="ssgsw-link" onClick={ ( e ) => { e.stopPropagation(); setOpenSku( s.sku ); } }>{ s.sku }</button>
													<small title={ s.product }>{ s.product }</small>
												</td>
												<td className="is-num">{ num( s.units ) }</td>
												<td className="is-num">{ money( s.revenue, data.currency, data.currency_symbol ) }</td>
												{ compare && <td className="is-num"><Delta value={ s.change_pct } /></td> }
											</tr>
										) ) }
									</tbody>
								</table>
							</div>
						) : (
							<EmptyState title={ __( 'No products sold', TEXT_DOMAIN ) }>{ __( 'Sales will list here as soon as orders come in.', TEXT_DOMAIN ) }</EmptyState>
						) }
					</Card>

					{ brief && (
						<Card title={ __( 'AI daily brief', TEXT_DOMAIN ) } className="ssgsw-an-brief" actions={ <button type="button" className="ssgsw-link" onClick={ () => navigate( reportPath( 'ask-ai' ) ) }>{ __( 'Ask AI', TEXT_DOMAIN ) }</button> }>
							<Markdown text={ brief.message } />
						</Card>
					) }
				</div>
			) }

			{ data && (
				<p className="ssgsw-an-foot">{ sprintf( __( 'Store time (%1$s). Updated %2$s.', TEXT_DOMAIN ), data.timezone, data.generated_at ) }</p>
			) }

			{ openSku && data && <SkuDrawer sku={ openSku } range={ range } currency={ data.currency } symbol={ data.currency_symbol } onClose={ () => setOpenSku( '' ) } /> }
		</div>
	);
}
