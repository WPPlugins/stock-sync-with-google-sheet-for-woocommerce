import { useEffect } from '@wordpress/element';

const DASHBOARD_HREF = 'admin.php?page=ssgsw-admin';
const SETTINGS_HREF = 'admin.php?page=ssgsw-admin&tab=settings';

/**
 * Keep the WordPress admin submenu ("Dashboard" / "Settings") in step with the current route,
 * and switch routes in place when those submenu links are clicked on this page.
 *
 * @param {string}   pathname Current router path.
 * @param {Function} navigate Router navigate function.
 */
const useAdminMenuSync = ( pathname, navigate ) => {
	useEffect( () => {
		const menu = document.getElementById( 'toplevel_page_ssgsw-admin' );
		if ( ! menu ) {
			return undefined;
		}

		const links = {
			'/': menu.querySelector( `.wp-submenu a[href="${ DASHBOARD_HREF }"]` ),
			'/settings': menu.querySelector( `.wp-submenu a[href="${ SETTINGS_HREF }"]` ),
		};

		Object.entries( links ).forEach( ( [ path, link ] ) => {
			if ( ! link ) {
				return;
			}
			const isCurrent = path === pathname;
			link.closest( 'li' ).classList.toggle( 'current', isCurrent );
			link.classList.toggle( 'current', isCurrent );
			if ( isCurrent ) {
				link.setAttribute( 'aria-current', 'page' );
			} else {
				link.removeAttribute( 'aria-current' );
			}
		} );

		const handleClick = ( event ) => {
			const link = event.target.closest( 'a' );
			const path = Object.keys( links ).find( ( key ) => links[ key ] === link );
			if ( path && ! event.metaKey && ! event.ctrlKey && ! event.shiftKey ) {
				event.preventDefault();
				navigate( path );
			}
		};

		menu.addEventListener( 'click', handleClick );
		return () => menu.removeEventListener( 'click', handleClick );
	}, [ pathname, navigate ] );
};

export default useAdminMenuSync;
