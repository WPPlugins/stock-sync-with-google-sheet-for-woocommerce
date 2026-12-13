import { useCallback, useEffect, useRef, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { Link } from 'react-router-dom';
import { useNotices } from '../../contexts/NoticesContext';
import { rangeParams, settingsPath } from './common';
import PageHeader from './ui/PageHeader';
import { Skeleton, SkeletonCard, SkeletonRegion } from './ui/Skeleton';
import Markdown, { markdownToText } from './Markdown';
import { askAi, fetchAiUsage } from './api_ai';
import { num } from './format';

const TEXT_DOMAIN = 'stock-sync-with-google-sheet-for-woocommerce';

const PROMPTS = [
	{ label: __( 'Which SKUs will run out in the next 7 days?', TEXT_DOMAIN ), mode: 'ask' },
	{ label: __( 'What are my best sellers and are they in stock?', TEXT_DOMAIN ), mode: 'ask' },
	{ label: __( 'Why did revenue change compared to the previous period?', TEXT_DOMAIN ), mode: 'explain' },
	{ label: __( 'Which products should I stop reordering?', TEXT_DOMAIN ), mode: 'ask' },
];

const ACTIONS = [
	{ label: __( 'Daily briefing', TEXT_DOMAIN ), mode: 'brief', question: '' },
	{ label: __( 'Reorder plan', TEXT_DOMAIN ), mode: 'reorder', question: '' },
	{ label: __( 'Weekly report', TEXT_DOMAIN ), mode: 'report', question: '' },
];

// Human names for the metric keys the server reports as "used".
const METRIC_LABELS = {
	'summary.kpis': __( 'KPIs', TEXT_DOMAIN ),
	'summary.by_day': __( 'Daily totals', TEXT_DOMAIN ),
	'summary.categories': __( 'Categories', TEXT_DOMAIN ),
	'skus.top': __( 'Top SKUs', TEXT_DOMAIN ),
	'skus.bottom': __( 'Slowest SKUs', TEXT_DOMAIN ),
	'stock_health.counts': __( 'Stock counts', TEXT_DOMAIN ),
	'stock_health.lists': __( 'Stock lists', TEXT_DOMAIN ),
	'stock_health.reorder': __( 'Reorder list', TEXT_DOMAIN ),
	insights: __( 'Insights', TEXT_DOMAIN ),
	'trends.movers': __( 'Movers', TEXT_DOMAIN ),
};

let nextId = 1;

/** Why the ask box is off, or '' when it can be used. */
const blockReason = ( status ) => {
	if ( ! status ) {
		return '';
	}
	if ( ! status.configured ) {
		return 'not_configured';
	}
	if ( status.paused ) {
		return 'paused';
	}
	if ( ! status.limits || Number( status.limits.daily ) <= 0 || Number( status.used_today ) >= Number( status.limits.daily ) ) {
		return 'daily_limit';
	}
	if ( Number( status.limits.monthly_budget ) > 0 && Number( status.month_cost ) >= Number( status.limits.monthly_budget ) ) {
		return 'budget';
	}
	return '';
};

const BLOCK_TEXT = {
	not_configured: __( 'AI is not set up yet. Choose a provider and save your API key in Settings.', TEXT_DOMAIN ),
	paused: __( 'AI is paused. Turn off “Pause AI” in Settings to use it again.', TEXT_DOMAIN ),
	daily_limit: __( 'The daily AI request limit is reached. It resets tomorrow, or raise the limit in Settings.', TEXT_DOMAIN ),
	budget: __( 'The monthly AI budget is used up. It resets next month, or raise the budget in Settings.', TEXT_DOMAIN ),
};

/** Errors that are fixed in Settings get a link there. */
const SETTINGS_CODES = [ 'ai_not_configured', 'ai_no_key', 'ai_no_provider', 'ai_no_model', 'ai_no_endpoint', 'ai_auth', 'ai_model', 'ai_paused', 'ai_daily_limit', 'ai_budget' ];

export default function AskAi( { range, setRange } ) {
	const notices = useNotices();
	const [ status, setStatus ] = useState( null );
	const [ usage, setUsage ] = useState( null );
	const [ loadError, setLoadError ] = useState( '' );
	const [ question, setQuestion ] = useState( '' );
	const [ messages, setMessages ] = useState( [] );
	const [ busy, setBusy ] = useState( false );
	const threadRef = useRef( null );

	const loadStatus = useCallback( () => {
		return fetchAiUsage()
			.then( ( data ) => {
				setStatus( data.status );
				setUsage( data.usage );
				setLoadError( '' );
			} )
			.catch( ( error ) => setLoadError( error.message ) );
	}, [] );

	useEffect( () => {
		loadStatus();
	}, [ loadStatus ] );

	useEffect( () => {
		if ( threadRef.current ) {
			threadRef.current.scrollTop = threadRef.current.scrollHeight;
		}
	}, [ messages, busy ] );

	const reason = blockReason( status );
	const disabled = busy || ! status || !! reason;

	const send = async ( text, mode = 'ask' ) => {
		const asked = ( text || '' ).trim();
		if ( disabled || ( ! asked && ( mode === 'ask' || mode === 'explain' ) ) ) {
			return;
		}
		const label = asked || ACTIONS.find( ( a ) => a.mode === mode )?.label || mode;
		setMessages( ( list ) => [ ...list, { id: nextId++, role: 'user', text: label } ] );
		setQuestion( '' );
		setBusy( true );
		try {
			const data = await askAi( { question: asked, mode, ...rangeParams( range ) } );
			setMessages( ( list ) => [
				...list,
				{ id: nextId++, role: 'ai', text: data.answer, metrics: data.used_metrics || [], tokens: data.tokens, cached: !! data.cached },
			] );
			if ( data.usage ) {
				setUsage( data.usage );
				setStatus( ( s ) => ( s ? { ...s, used_today: data.usage.used_today, used_month: data.usage.used_month, month_cost: data.usage.month_cost } : s ) );
			}
		} catch ( error ) {
			setMessages( ( list ) => [ ...list, { id: nextId++, role: 'error', text: error.message, code: error.code || '' } ] );
			loadStatus();
		} finally {
			setBusy( false );
		}
	};

	const copy = async ( text ) => {
		try {
			await navigator.clipboard.writeText( text );
			notices.success( __( 'Copied', TEXT_DOMAIN ) );
		} catch ( error ) {
			notices.error( __( 'Could not copy', TEXT_DOMAIN ), __( 'Select the text and copy it by hand.', TEXT_DOMAIN ) );
		}
	};

	const onSubmit = ( event ) => {
		event.preventDefault();
		send( question, 'ask' );
	};

	const onKeyDown = ( event ) => {
		if ( event.key === 'Enter' && ! event.shiftKey ) {
			event.preventDefault();
			send( question, 'ask' );
		}
	};

	const used = usage ? Number( usage.used_today ) || 0 : 0;
	const limit = usage ? Number( usage.daily_limit ) || 0 : 0;
	const meterPct = limit ? Math.min( 100, Math.round( ( used / limit ) * 100 ) ) : 0;

	return (
		<div className="ssgsw-an-screen">
			<PageHeader
				title={ __( 'Ask AI', TEXT_DOMAIN ) }
				description={ __( 'Ask questions about your sales and stock in plain words.', TEXT_DOMAIN ) }
				range={ range }
				setRange={ setRange }
				showCompare={ false }
			/>

			{ ! status && ! loadError && (
				<SkeletonRegion><SkeletonCard lines={ 3 } /><SkeletonCard chart height={ 120 } /></SkeletonRegion>
			) }
			{ loadError && (
				<div className="ssgsw-ai__banner is-error" role="alert">
					<span>{ loadError }</span>
					<button type="button" className="ssgsw-analytics-btn ssgsw-analytics-btn--secondary" onClick={ loadStatus }>{ __( 'Try again', TEXT_DOMAIN ) }</button>
				</div>
			) }

			{ status && (
				<div className="ssgsw-ai ssgsw-ai--chat">
					{ reason && (
						<div className="ssgsw-ai__banner" role="status">
							<span>{ BLOCK_TEXT[ reason ] }</span>
							<Link to={ settingsPath() }>{ __( 'Open AI settings', TEXT_DOMAIN ) }</Link>
						</div>
					) }

					<div className="ssgsw-chat">
						<div className="ssgsw-chat__thread ssgsw-ai__thread" ref={ threadRef } aria-live="polite">
							{ ! messages.length && (
								<div className="ssgsw-chat__welcome">
									<h3>{ __( 'What would you like to know?', TEXT_DOMAIN ) }</h3>
									<p>{ __( 'Pick a question to start, or type your own below.', TEXT_DOMAIN ) }</p>
									<div className="ssgsw-askcards">
										{ PROMPTS.map( ( p ) => (
											<button key={ p.label } type="button" className="ssgsw-askcard" disabled={ disabled } onClick={ () => send( p.label, p.mode ) }>{ p.label }</button>
										) ) }
									</div>
									<div className="ssgsw-askcards ssgsw-askcards--small">
										{ ACTIONS.map( ( a ) => (
											<button key={ a.mode } type="button" className="ssgsw-askcard" disabled={ disabled } onClick={ () => send( a.question, a.mode ) }>{ a.label }</button>
										) ) }
									</div>
								</div>
							) }
							{ messages.map( ( m ) => (
								<div key={ m.id } className={ `ssgsw-ai__msg is-${ m.role }` }>
									{ m.role === 'ai' ? <Markdown text={ m.text } className="ssgsw-ai__text ssgsw-ai__text--md" /> : <p className="ssgsw-ai__text">{ m.text }</p> }
									{ m.role === 'error' && SETTINGS_CODES.includes( m.code ) && (
										<div className="ssgsw-ai__meta"><Link to={ settingsPath() }>{ __( 'Open AI settings', TEXT_DOMAIN ) }</Link></div>
									) }
									{ m.role === 'ai' && (
										<div className="ssgsw-ai__meta">
											{ m.metrics.length > 0 && (
												<span className="ssgsw-ai__metrics" title={ __( 'Data the answer was based on', TEXT_DOMAIN ) }>
													{ m.metrics.map( ( k ) => <span key={ k } className="ssgsw-ai__metric">{ METRIC_LABELS[ k ] || k }</span> ) }
												</span>
											) }
											{ m.cached && <span>{ __( 'Saved answer (no new request)', TEXT_DOMAIN ) }</span> }
											<button type="button" className="ssgsw-link" onClick={ () => copy( markdownToText( m.text ) ) }>{ __( 'Copy', TEXT_DOMAIN ) }</button>
										</div>
									) }
								</div>
							) ) }
							{ busy && (
								<div className="ssgsw-ai__msg is-ai" role="status">
									<Skeleton width="70%" height={ 12 } />
									<Skeleton width="50%" height={ 12 } style={ { marginTop: 8 } } />
									<span className="screen-reader-text">{ __( 'Thinking…', TEXT_DOMAIN ) }</span>
								</div>
							) }
						</div>

						<form className="ssgsw-chat__composer ssgsw-ai__form" onSubmit={ onSubmit }>
							<textarea
								aria-label={ __( 'Your question', TEXT_DOMAIN ) }
								placeholder={ __( 'Ask about sales, stock or reorders…', TEXT_DOMAIN ) }
								value={ question }
								maxLength={ 600 }
								rows={ 2 }
								disabled={ disabled }
								onChange={ ( event ) => setQuestion( event.target.value ) }
								onKeyDown={ onKeyDown }
							/>
							<button type="submit" className="ssgsw-analytics-btn ssgsw-analytics-btn--primary" disabled={ disabled || ! question.trim() }>
								{ busy ? __( 'Thinking…', TEXT_DOMAIN ) : __( 'Ask', TEXT_DOMAIN ) }
							</button>
							{ messages.length > 0 && (
								<button type="button" className="ssgsw-analytics-btn ssgsw-analytics-btn--secondary" disabled={ busy } onClick={ () => setMessages( [] ) }>
									{ __( 'New chat', TEXT_DOMAIN ) }
								</button>
							) }
						</form>

						<div className="ssgsw-chat__foot">
							{ usage && (
								<span className="ssgsw-meter" title={ sprintf( __( '%1$s of %2$s requests used today', TEXT_DOMAIN ), num( used ), num( limit ) ) }>
									<span className="ssgsw-meter__bar" role="progressbar" aria-valuemin={ 0 } aria-valuemax={ 100 } aria-valuenow={ meterPct } aria-label={ __( 'AI requests used today', TEXT_DOMAIN ) }>
										<span style={ { width: `${ meterPct }%` } }></span>
									</span>
									{ sprintf( __( '%1$s of %2$s requests used today', TEXT_DOMAIN ), num( used ), num( limit ) ) }
								</span>
							) }
							<span>{ [ status.provider, status.model ].filter( Boolean ).join( ' · ' ) }</span>
							<span>{ __( 'Only totals and SKUs are sent, never customer data.', TEXT_DOMAIN ) }</span>
						</div>
					</div>
				</div>
			) }
		</div>
	);
}
