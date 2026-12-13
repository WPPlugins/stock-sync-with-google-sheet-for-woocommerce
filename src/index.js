import { createRoot } from '@wordpress/element';
import { HashRouter } from 'react-router-dom';
import App from './App';
import Addons from './pages/Addons';
import Logs from './pages/Logs';
import AnalyticsApp from './pages/Analytics/ui/AnalyticsApp';
import { isVendorPage } from './Helpers';
import './scss/react/index.scss';

/**
 * Translate legacy entry points into router paths before the router reads the URL:
 * - the "Settings" submenu (admin.php?page=ssgsw-admin&tab=settings), which used a server redirect;
 * - links and redirects that still point to the old #settings hash.
 *
 * @param {string} page Initial screen chosen by PHP ('dashboard' or 'setup').
 */
const normalizeLegacyLocation = ( page ) => {
	const url = new URL( window.location.href );

	// Sales Analytics has its own admin page; old links keep their hash path.
	if ( ! isVendorPage() && ( url.searchParams.get( 'tab' ) === 'analytics' || /^#\/analytics(\/|$)/.test( url.hash ) ) ) {
		const target = new URL( url.href );
		target.searchParams.delete( 'tab' );
		target.searchParams.set( 'page', 'ssgsw-analytics' );
		target.hash = url.hash.replace( /^#\/analytics\/settings(\/|$)/, '#/settings/general' ) || '';
		window.location.replace( target.href );
		return;
	}

	if ( url.searchParams.get( 'tab' ) === 'settings' ) {
		url.searchParams.delete( 'tab' );
		url.hash = '#/settings';
	} else if ( url.hash === '#settings' ) {
		url.hash = '#/settings';
	} else if ( page === 'setup' && ( url.hash === '' || url.hash === '#' ) ) {
		url.hash = '#/setup';
	}

	if ( url.href !== window.location.href ) {
		window.history.replaceState( null, '', url.href );
	}
};

const mount = () => {
	const root = document.getElementById( 'ssgsw_dashboard' );

	if ( ! root ) {
		return;
	}

	const page = root.dataset.page;
	let content = null;

	if ( page === 'analytics' ) {
		content = <AnalyticsApp />;
	} else if ( page === 'addons' ) {
		content = <Addons />;
	} else if ( page === 'logs' ) {
		content = <Logs />;
	} else {
		normalizeLegacyLocation( page );
	}

	createRoot( root ).render(
		<HashRouter>
			<App>{ content }</App>
		</HashRouter>
	);
};

if ( document.readyState === 'loading' ) {
	document.addEventListener( 'DOMContentLoaded', mount );
} else {
	mount();
}
