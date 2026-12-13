import { createContext, useCallback, useContext, useEffect, useMemo, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { useNotices } from '../../../contexts/NoticesContext';
import { fetchAnalyticsSettings, saveAnalyticsSettings } from '../api';

const TEXT_DOMAIN = 'stock-sync-with-google-sheet-for-woocommerce';

const clone = ( value ) => JSON.parse( JSON.stringify( value ) );

/** Set a nested value by path, e.g. setIn( obj, 'sync.frequency', 'daily' ). */
export const setIn = ( object, path, value ) => {
	const next = clone( object );
	const parts = path.split( '.' );
	let node = next;
	parts.slice( 0, -1 ).forEach( ( part ) => {
		node[ part ] = node[ part ] && typeof node[ part ] === 'object' ? node[ part ] : {};
		node = node[ part ];
	} );
	node[ parts[ parts.length - 1 ] ] = value;
	return next;
};

export const getIn = ( object, path ) => path.split( '.' ).reduce( ( node, part ) => ( node ? node[ part ] : undefined ), object );

const Ctx = createContext( null );

/**
 * ONE settings store for every Settings page and the live Google Sheet preview.
 * The draft survives page switches; saving, discarding and the leave-page warning live here.
 */
export const SettingsStoreProvider = ( { children } ) => {
	const notices = useNotices();
	const [ loading, setLoading ] = useState( true );
	const [ loadError, setLoadError ] = useState( '' );
	const [ saved, setSaved ] = useState( null );
	const [ draft, setDraft ] = useState( null );
	const [ meta, setMeta ] = useState( null );
	const [ saving, setSaving ] = useState( false );
	// Which report tab the preview shows (Sheet report tabs page).
	const [ focusTab, setFocusTab ] = useState( 'daily' );

	const load = useCallback( () => {
		setLoading( true );
		setLoadError( '' );
		return fetchAnalyticsSettings()
			.then( ( data ) => {
				setSaved( data.settings );
				setDraft( data.settings );
				setMeta( data.meta );
			} )
			.catch( ( error ) => setLoadError( error.message ) )
			.finally( () => setLoading( false ) );
	}, [] );

	useEffect( () => {
		load();
	}, [ load ] );

	const dirty = useMemo( () => !! ( draft && saved && JSON.stringify( draft ) !== JSON.stringify( saved ) ), [ draft, saved ] );

	// Warn before leaving with unsaved changes.
	useEffect( () => {
		const onBeforeUnload = ( event ) => {
			if ( dirty ) {
				event.preventDefault();
				event.returnValue = '';
			}
		};
		window.addEventListener( 'beforeunload', onBeforeUnload );
		return () => window.removeEventListener( 'beforeunload', onBeforeUnload );
	}, [ dirty ] );

	const set = useCallback( ( path ) => ( value ) => setDraft( ( previous ) => setIn( previous, path, value ) ), [] );
	const v = useCallback( ( path ) => getIn( draft, path ), [ draft ] );

	const save = async () => {
		setSaving( true );
		try {
			const data = await saveAnalyticsSettings( draft );
			setSaved( data.settings );
			setDraft( data.settings );
			setMeta( data.meta );
			notices.success( __( 'Settings saved', TEXT_DOMAIN ) );
			window.dispatchEvent( new Event( 'ssgsw-analytics-saved' ) );
		} catch ( error ) {
			notices.error( __( 'Settings were not saved', TEXT_DOMAIN ), error.message );
		} finally {
			setSaving( false );
		}
	};

	const discard = () => setDraft( saved );

	const value = {
		loading, loadError, saved, draft, meta, setMeta, saving, dirty, load, save, discard,
		set, v, notices, focusTab, setFocusTab, setDraftRaw: setDraft,
	};
	return <Ctx.Provider value={ value }>{ children }</Ctx.Provider>;
};

export const useAnalyticsSettings = () => useContext( Ctx );
