import { useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { Card, EmptyState, ErrorBox, SeverityChip, rangeParams, useReport, rangeKey } from './common';
import PageHeader from './ui/PageHeader';
import { SkeletonCard, SkeletonRegion } from './ui/Skeleton';
import Markdown from './Markdown';
import { fetchInsights } from './api';
import { rangePhrase, rangeText } from './format';
import SkuDrawer from './SkuDrawer';

const TEXT_DOMAIN = 'stock-sync-with-google-sheet-for-woocommerce';

const FILTERS = [
	[ '', __( 'All', TEXT_DOMAIN ) ],
	[ 'critical', __( 'Critical', TEXT_DOMAIN ) ],
	[ 'warning', __( 'Warning', TEXT_DOMAIN ) ],
	[ 'info', __( 'Info', TEXT_DOMAIN ) ],
];
const TYPES = {
	stock: __( 'Stock', TEXT_DOMAIN ),
	sales: __( 'Sales', TEXT_DOMAIN ),
	business: __( 'Business', TEXT_DOMAIN ),
};

export default function Insights( { range, setRange } ) {
	const [ severity, setSeverity ] = useState( '' );
	const [ openSku, setOpenSku ] = useState( '' );
	const { data, loading, error, reload } = useReport( () => fetchInsights( rangeParams( range ) ), [ rangeKey( range ) ] );

	const rows = ( data && data.insights ) || [];
	// The stored AI daily brief comes back as one insight (key ai_brief): shown as its own card at the top.
	const brief = rows.find( ( i ) => i.key === 'ai_brief' );
	const all = rows.filter( ( i ) => i.key !== 'ai_brief' );
	const list = all.filter( ( i ) => ! severity || i.severity === severity );

	return (
		<div className="ssgsw-an-screen">
			<PageHeader
				title={ __( 'Insights', TEXT_DOMAIN ) }
				description={ __( 'Things worth your attention, found automatically in your sales and stock.', TEXT_DOMAIN ) }
				range={ range }
				setRange={ setRange }
				timezone={ data && data.timezone }
				onRefresh={ reload }
				refreshing={ loading && !! data }
			/>

			{ loading && ! data && <SkeletonRegion><SkeletonCard lines={ 3 } /><SkeletonCard lines={ 6 } /></SkeletonRegion> }
			{ error && <ErrorBox message={ error } onRetry={ reload } /> }

			{ data && brief && (
				<Card title={ __( 'AI daily brief', TEXT_DOMAIN ) } className={ `ssgsw-an-brief${ loading ? ' is-refreshing' : '' }` }>
					<Markdown text={ brief.message } />
					<small className="ssgsw-muted">{ brief.title }{ brief.generated_at ? ` · ${ sprintf( __( 'generated %s', TEXT_DOMAIN ), brief.generated_at ) }` : '' }</small>
				</Card>
			) }

			{ data && all.length > 0 && (
				<div className="ssgsw-chips" role="group" aria-label={ __( 'Filter by importance', TEXT_DOMAIN ) }>
					{ FILTERS.map( ( [ v, l ] ) => (
						<button key={ v } type="button" aria-pressed={ severity === v } className={ 'ssgsw-chip' + ( severity === v ? ' is-active' : '' ) } onClick={ () => setSeverity( v ) }>
							{ l }
							<span className="ssgsw-chip__count">{ v ? all.filter( ( i ) => i.severity === v ).length : all.length }</span>
						</button>
					) ) }
				</div>
			) }

			{ data && ! list.length && ( all.length ? (
				<EmptyState
					title={ __( 'No insights with this importance', TEXT_DOMAIN ) }
					action={ <button type="button" className="ssgsw-analytics-btn ssgsw-analytics-btn--secondary" onClick={ () => setSeverity( '' ) }>{ __( 'Show all insights', TEXT_DOMAIN ) }</button> }
				/>
			) : (
				<EmptyState title={ __( 'Nothing to flag', TEXT_DOMAIN ) }>
					{ sprintf( __( 'FlexStock found nothing worth your attention %s.', TEXT_DOMAIN ), rangePhrase( data.from, data.to ) ) }
				</EmptyState>
			) ) }

			{ data && list.length > 0 && (
				<Card className={ loading ? 'is-refreshing' : '' }>
					<ul className="ssgsw-insight-list">
						{ list.map( ( i ) => (
							<li key={ i.key }>
								<SeverityChip severity={ i.severity } />
								<div>
									<strong>{ i.title }</strong>
									<p>{ i.message }</p>
									<small>
										{ TYPES[ i.type ] || i.type }
										{ i.sku ? <> · <button type="button" className="ssgsw-link" onClick={ () => setOpenSku( i.sku ) }>{ i.sku }</button></> : null }
									</small>
								</div>
							</li>
						) ) }
					</ul>
				</Card>
			) }

			{ openSku && data && <SkuDrawer sku={ openSku } range={ range } currency={ data.currency } symbol={ data.currency_symbol } onClose={ () => setOpenSku( '' ) } /> }
		</div>
	);
}
