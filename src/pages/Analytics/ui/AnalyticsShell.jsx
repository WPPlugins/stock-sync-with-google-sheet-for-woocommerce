import { useCallback, useEffect, useRef, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { Navigate, useLocation, useNavigate } from 'react-router-dom';
import { getConfig, isTrue } from '../../../Helpers';
import { UltimateBadge } from '../../../components/SettingRow';
import LockedPreview from '../LockedPreview';
import { EmptyState } from '../common';
import { useAnalyticsSettings } from './SettingsStore';
import SideMenu, { menuLabel } from './SideMenu';
import SaveBar from './SaveBar';
import { Icon } from './icons';
import { GUIDE_URL } from './controls';
import { ANALYTICS_GROUPS, ANALYTICS_PAGES } from './pages';
import { SETTINGS_GROUPS, SETTINGS_INDEX, SETTINGS_PAGES } from './settingsPages';

const TEXT_DOMAIN = 'stock-sync-with-google-sheet-for-woocommerce';
const STORE_KEY = 'ssgswAnMenuCollapsed';

/** Breakpoints from the plan: full menu >= 1280, icon rail 960-1279, drawer below 960. */
const modeFor = ( width ) => ( width >= 1280 ? 'full' : width >= 960 ? 'rail' : 'drawer' );
const useViewportMode = () => {
	const [ mode, setMode ] = useState( modeFor( window.innerWidth ) );
	useEffect( () => {
		const onResize = () => setMode( modeFor( window.innerWidth ) );
		window.addEventListener( 'resize', onResize );
		return () => window.removeEventListener( 'resize', onResize );
	}, [] );
	return mode;
};

const readPref = () => {
	try {
		const raw = window.localStorage.getItem( STORE_KEY );
		return raw === '1' ? true : raw === '0' ? false : null;
	} catch ( e ) {
		return null;
	}
};
const writePref = ( value ) => {
	try {
		window.localStorage.setItem( STORE_KEY, value ? '1' : '0' );
	} catch ( e ) {
		// Remembering is a convenience only.
	}
};

/** #/settings/<page> or #/analytics/<page> */
const parseRoute = ( pathname ) => {
	const m = /^\/(settings|analytics)(?:\/([^/]+))?/.exec( pathname );
	return m ? { tab: m[ 1 ], page: m[ 2 ] || '' } : { tab: '', page: '' };
};

const SettingsSkeleton = () => (
	<div className="ssgsw-ui-skel" aria-busy="true" aria-live="polite">
		<span className="screen-reader-text">{ __( 'Loading settings…', TEXT_DOMAIN ) }</span>
		<div className="ssgsw-ui-skel__bar ssgsw-ui-skel__bar--title"></div>
		<div className="ssgsw-ui-skel__bar"></div>
		<div className="ssgsw-ui-skel__card"></div>
		<div className="ssgsw-ui-skel__card"></div>
	</div>
);

export default function AnalyticsShell( { licensed } ) {
	const store = useAnalyticsSettings();
	const location = useLocation();
	const navigate = useNavigate();
	const viewport = useViewportMode();
	const [ pref, setPref ] = useState( readPref );
	const [ drawer, setDrawer ] = useState( false );
	const [ jump, setJump ] = useState( null );
	// Range shared by the report pages: `days` ending on `to` (null = today). Track B replaces the range UI.
	const [ range, setRange ] = useState( { days: 28, to: null, auto: false } );
	const config = getConfig();

	const { tab, page } = parseRoute( location.pathname );
	const saved = store ? store.saved : null;
	const meta = store ? store.meta : null;
	const reportsOn = licensed ? !! ( saved && saved.enabled && saved.show_in_wp ) : true;
	const ctx = {
		vendors: licensed ? !! ( meta && meta.multivendor_active ) : isTrue( config.vendor_active ),
		stores: licensed ? !! ( meta && meta.multistore_main ) : isTrue( config.is_multistore_activate ),
	};
	const settingsPages = SETTINGS_PAGES.filter( ( p ) => ! p.condition || p.condition( ctx ) );
	const analyticsPages = ANALYTICS_PAGES.filter( ( p ) => ! p.condition || p.condition( ctx ) );

	// The latest day with a sale feeds the report pages' "show my latest sale" actions.
	useEffect( () => {
		const latest = meta ? meta.latest_sale_date || null : null;
		setRange( ( r ) => ( r.latest === latest ? r : { ...r, latest } ) );
	}, [ meta ] );

	// What's new widget (the same Headway one the FlexStock header uses). It binds to the trigger button when
	// it starts, so it must start after the top bar is in the DOM (the first render can be only a redirect)
	// and after widget.js has loaded (it is enqueued in the footer).
	const headerShown = !! tab;
	useEffect( () => {
		if ( ! headerShown || window.__ssgswHeadwayReady ) {
			return undefined;
		}
		let tries = 0;
		let timer = 0;
		const start = () => {
			if ( window.Headway && document.querySelector( '.ssgsw_changelogs_trigger' ) ) {
				window.Headway.init( { selector: '#ssgsw_changelogs', account: '7g2gGx', trigger: '.ssgsw_changelogs_trigger' } );
				window.__ssgswHeadwayReady = true;
			} else if ( tries++ < 50 ) {
				timer = window.setTimeout( start, 100 );
			}
		};
		start();
		return () => window.clearTimeout( timer );
	}, [ headerShown ] );

	// The Headway popup has no outside-click handling: close it on a click elsewhere or Escape.
	useEffect( () => {
		const open = () => document.querySelector( '#HW_frame_cont.HW_visible' );
		const close = () => {
			if ( window.Headway && typeof window.Headway.hide === 'function' ) {
				window.Headway.hide();
			} else {
				const f = document.getElementById( 'HW_frame_cont' );
				f && f.classList.remove( 'HW_visible' );
			}
		};
		const onDown = ( e ) => {
			if ( ! open() || e.target.closest( '#HW_frame_cont, #HW_badge_cont, .ssgsw_changelogs_trigger' ) ) {
				return;
			}
			close();
		};
		const onKey = ( e ) => e.key === 'Escape' && open() && close();
		document.addEventListener( 'mousedown', onDown, true );
		document.addEventListener( 'keydown', onKey );
		return () => {
			document.removeEventListener( 'mousedown', onDown, true );
			document.removeEventListener( 'keydown', onKey );
		};
	}, [] );

	// Close the drawer on route change and on Escape.
	useEffect( () => setDrawer( false ), [ location.pathname ] );
	useEffect( () => {
		if ( ! drawer ) {
			return undefined;
		}
		const onKey = ( e ) => e.key === 'Escape' && setDrawer( false );
		document.addEventListener( 'keydown', onKey );
		return () => document.removeEventListener( 'keydown', onKey );
	}, [ drawer ] );

	// "Find a setting": scroll to and highlight the row once its page is shown.
	const pending = useRef( null );
	useEffect( () => {
		if ( ! jump ) {
			return undefined;
		}
		pending.current = jump;
		// Only a picked search result highlights something, and only its own row (never the page header).
		let tries = 0;
		let timer = 0;
		const show = () => {
			const el = document.getElementById( `ssgsw-row-${ jump.id }` );
			if ( el ) {
				el.scrollIntoView( { behavior: window.matchMedia && window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches ? 'auto' : 'smooth', block: 'center' } );
				el.classList.add( 'is-found' );
				window.setTimeout( () => el.classList.remove( 'is-found' ), 2600 );
			} else if ( tries++ < 6 ) {
				timer = window.setTimeout( show, 150 );
			}
		};
		timer = window.setTimeout( show, 220 );
		return () => window.clearTimeout( timer );
	}, [ jump, location.pathname ] );

	const toggleRail = useCallback( () => {
		const currentlyRail = pref === null ? viewport === 'rail' : pref;
		setPref( ! currentlyRail );
		writePref( ! currentlyRail );
	}, [ pref, viewport ] );

	const menuMode = viewport === 'drawer' ? 'drawer' : ( pref === null ? viewport === 'rail' : pref ) ? 'rail' : 'full';
	const rail = menuMode === 'rail';

	// ---- Routing -------------------------------------------------------------------------------
	if ( ! tab ) {
		return <Navigate to={ reportsOn && licensed ? '/analytics/overview' : '/settings/general' } replace />;
	}
	if ( tab === 'analytics' && page === 'settings' ) {
		return <Navigate to="/settings/general" replace />;
	}
	if ( ! page ) {
		return <Navigate to={ tab === 'settings' ? '/settings/general' : '/analytics/overview' } replace />;
	}

	const pages = tab === 'settings' ? settingsPages : analyticsPages;
	const groups = tab === 'settings' ? SETTINGS_GROUPS : ANALYTICS_GROUPS;
	const current = pages.find( ( p ) => p.id === page );
	if ( ! current && ! ( licensed && store.loading ) ) {
		return <Navigate to={ `/${ tab }/${ pages[ 0 ].id }` } replace />;
	}

	const hrefFor = ( p ) => `#/${ tab }/${ p.id }`;
	const find = tab === 'settings' && licensed ? {
		index: SETTINGS_INDEX.filter( ( r ) => ! r.condition || r.condition( ctx ) ),
		pages: settingsPages,
		onPage: ( p ) => navigate( `/settings/${ p.id }` ),
		onPick: ( r ) => {
			navigate( `/settings/${ r.page }` );
			setJump( { id: r.id, n: Date.now() } );
		},
	} : null;

	const menu = (
		<SideMenu
			label={ menuLabel( tab === 'settings' ? __( 'Settings', TEXT_DOMAIN ) : __( 'Analytics', TEXT_DOMAIN ) ) }
			groups={ groups }
			pages={ pages }
			activeId={ page }
			hrefFor={ hrefFor }
			mode={ menuMode }
			locked={ ! licensed }
			onNavigate={ () => setDrawer( false ) }
			find={ find }
			rail={ rail }
			onToggleRail={ toggleRail }
		/>
	);

	// ---- Content ---------------------------------------------------------------------------------
	let content;
	if ( ! licensed ) {
		content = <LockedPreview tab={ tab === 'settings' ? 'settings' : page } label={ current ? current.label : '' } />;
	} else if ( store.loading && ! store.saved ) {
		content = <SettingsSkeleton />;
	} else if ( store.loadError || ! store.draft || ! store.meta ) {
		content = (
			<div className="ssgsw-ui-card ssgsw-ui-card--pad">
				<p className="ssgsw-ui-notice ssgsw-ui-notice--danger" role="alert">{ store.loadError || __( 'Analytics settings could not be loaded.', TEXT_DOMAIN ) }</p>
				<p className="ssgsw-ui-muted">{ __( 'Sales Analytics needs FlexStock Ultimate to be active.', TEXT_DOMAIN ) }</p>
				<button type="button" className="ssgsw-ui-btn ssgsw-ui-btn--secondary" onClick={ store.load }>{ __( 'Try again', TEXT_DOMAIN ) }</button>
			</div>
		);
	} else if ( tab === 'settings' ) {
		const Page = current.component;
		content = <Page key={ current.id } />;
	} else if ( ! reportsOn ) {
		content = (
			<EmptyState
				title={ __( 'Analytics reports are hidden', TEXT_DOMAIN ) }
				action={ <a className="ssgsw-ui-btn ssgsw-ui-btn--primary" href="#/settings/general">{ __( 'Open General settings', TEXT_DOMAIN ) }</a> }
			>
				{ __( 'Turn on Sales Analytics and “Show analytics in WordPress” in the settings to see your reports here.', TEXT_DOMAIN ) }
			</EmptyState>
		);
	} else {
		const Page = current.component;
		content = (
			<div className="ssgs-admin ssgsw-settings ssgsw-analytics ssgsw-an-reportwrap">
				<Page key={ current.id } range={ range } setRange={ setRange } onRange={ setRange } />
			</div>
		);
	}

	const showAnalyticsTab = ! licensed || reportsOn;
	const unsaved = licensed && store.dirty;

	return (
		<div className={ `ssgsw-ui-shell is-${ menuMode }` }>
			<header className="ssgsw-ui-topbar">
				<div className="ssgsw-ui-topbar__brand">
					{ viewport === 'drawer' && (
						<button type="button" className="ssgsw-ui-iconbtn" onClick={ () => setDrawer( ! drawer ) } aria-expanded={ drawer } aria-label={ __( 'Menu', TEXT_DOMAIN ) }>
							<Icon name="menu" size={ 20 } />
						</button>
					) }
					<img className="ssgsw-ui-topbar__logo" src={ `${ config.public_url || '' }images/logo.svg` } alt="" width="26" height="26" />
					<h1 className="ssgsw-ui-topbar__title">{ __( 'Sales Analytics', TEXT_DOMAIN ) }{ ! licensed && <> <UltimateBadge /></> }</h1>
				</div>
				<nav className="ssgsw-ui-tabs" aria-label={ __( 'Sales Analytics sections', TEXT_DOMAIN ) }>
					<a href="#/settings/general" className={ `ssgsw-ui-tab${ tab === 'settings' ? ' is-active' : '' }` } aria-current={ tab === 'settings' ? 'page' : undefined }>
						{ __( 'Settings', TEXT_DOMAIN ) }
						{ unsaved && <span className="ssgsw-ui-tab__dot" title={ __( 'Unsaved changes', TEXT_DOMAIN ) }><span className="screen-reader-text">{ __( 'Unsaved changes', TEXT_DOMAIN ) }</span></span> }
						{ ! licensed && <Icon name="lock" size={ 13 } /> }
					</a>
					{ showAnalyticsTab && (
						<a href="#/analytics/overview" className={ `ssgsw-ui-tab${ tab === 'analytics' ? ' is-active' : '' }` } aria-current={ tab === 'analytics' ? 'page' : undefined }>
							{ __( 'Analytics', TEXT_DOMAIN ) }
							{ ! licensed && <Icon name="lock" size={ 13 } /> }
						</a>
					) }
				</nav>
				<div className="ssgsw-ui-topbar__links">
					<a href={ GUIDE_URL } target="_blank" rel="noreferrer"><Icon name="help" size={ 16 } /><span>{ __( 'Help and guide', TEXT_DOMAIN ) }</span></a>
					<span className="ssgsw-ui-whatsnew">
						<button type="button" className="ssgsw_changelogs_trigger ssgsw-ui-linkbtn" aria-haspopup="dialog"><Icon name="sparkle" size={ 16 } /><span>{ __( 'What’s new', TEXT_DOMAIN ) }</span></button>
						<span id="ssgsw_changelogs"></span>
					</span>
				</div>
			</header>

			<div className="ssgsw-ui-body">
				{ menuMode !== 'drawer' && <aside className="ssgsw-ui-aside">{ menu }</aside> }
				{ menuMode === 'drawer' && drawer && (
					<>
						<div className="ssgsw-ui-scrim" onClick={ () => setDrawer( false ) } role="presentation"></div>
						<aside className="ssgsw-ui-drawer" role="dialog" aria-modal="true" aria-label={ __( 'Menu', TEXT_DOMAIN ) }>
							<button type="button" className="ssgsw-ui-iconbtn ssgsw-ui-drawer__close" onClick={ () => setDrawer( false ) } aria-label={ __( 'Close menu', TEXT_DOMAIN ) }><Icon name="close" size={ 18 } /></button>
							{ menu }
						</aside>
					</>
				) }
				<main className="ssgsw-ui-main" id="ssgsw-an-main">
					{ content }
					{ licensed && tab === 'settings' && store.draft && <SaveBar /> }
				</main>
			</div>
		</div>
	);
}
