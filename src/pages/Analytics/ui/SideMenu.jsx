import { useEffect, useMemo, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { Icon, NavIcon } from './icons';

const TEXT_DOMAIN = 'stock-sync-with-google-sheet-for-woocommerce';

/** "Find a setting": filters the menu and the settings by plain words, then jumps to the row. */
const FindSetting = ( { index, pages, onPick, onPage } ) => {
	const [ q, setQ ] = useState( '' );
	const query = q.trim().toLowerCase();
	const results = useMemo( () => {
		if ( ! query ) {
			return null;
		}
		const words = query.split( /\s+/ );
		const hit = ( text ) => words.every( ( w ) => text.includes( w ) );
		const pageHits = pages.filter( ( p ) => hit( p.label.toLowerCase() ) );
		const rowHits = index.filter( ( r ) => hit( `${ r.label } ${ r.words || '' }`.toLowerCase() ) );
		return { pageHits, rowHits: rowHits.slice( 0, 8 ) };
	}, [ query, index, pages ] );

	const [ active, setActive ] = useState( -1 );
	useEffect( () => setActive( -1 ), [ query ] );
	const count = results ? results.pageHits.length + results.rowHits.length : 0;
	const run = ( i ) => {
		if ( i < results.pageHits.length ) {
			pick( () => onPage( results.pageHits[ i ] ) );
		} else {
			const r = results.rowHits[ i - results.pageHits.length ];
			pick( () => onPick( r ) );
		}
	};

	const pick = ( fn ) => {
		fn();
		setQ( '' );
	};

	return (
		<div className="ssgsw-ui-find">
			<div className="ssgsw-ui-find__box">
				<Icon name="search" size={ 15 } />
				<input
					type="search"
					value={ q }
					placeholder={ __( 'Find a setting', TEXT_DOMAIN ) }
					aria-label={ __( 'Find a setting', TEXT_DOMAIN ) }
					onChange={ ( e ) => setQ( e.target.value ) }
					onKeyDown={ ( e ) => {
						if ( e.key === 'Escape' ) {
							setQ( '' );
						}
						if ( ( e.key === 'ArrowDown' || e.key === 'ArrowUp' ) && count ) {
							e.preventDefault();
							setActive( ( a ) => ( e.key === 'ArrowDown' ? ( a + 1 ) % count : ( a <= 0 ? count - 1 : a - 1 ) ) );
							return;
						}
						if ( e.key === 'Enter' && results && active >= 0 && active < count ) {
							run( active );
							return;
						}
						if ( e.key === 'Enter' && results ) {
							const first = results.rowHits[ 0 ];
							if ( first ) {
								pick( () => onPick( first ) );
							} else if ( results.pageHits[ 0 ] ) {
								pick( () => onPage( results.pageHits[ 0 ] ) );
							}
						}
					} }
				/>
			</div>
			{ results && (
				<div className="ssgsw-ui-find__results" role="region" aria-live="polite" aria-label={ __( 'Search results', TEXT_DOMAIN ) }>
					{ results.pageHits.length === 0 && results.rowHits.length === 0 && <p className="ssgsw-ui-find__none">{ __( 'No settings found. Try another word.', TEXT_DOMAIN ) }</p> }
					{ results.pageHits.map( ( p, pi ) => (
						<button key={ p.id } type="button" className={ active === pi ? 'is-active' : undefined } onClick={ () => pick( () => onPage( p ) ) }>
							<NavIcon icon={ p.icon } />
							<span>{ p.label }</span>
							<small>{ __( 'Page', TEXT_DOMAIN ) }</small>
						</button>
					) ) }
					{ results.rowHits.map( ( r, i ) => {
						const page = pages.find( ( p ) => p.id === r.page );
						return (
							<button key={ `${ r.page }-${ r.id }-${ i }` } type="button" className={ active === results.pageHits.length + i ? 'is-active' : undefined } onClick={ () => pick( () => onPick( r ) ) }>
								<Icon name="chevron" size={ 14 } />
								<span>{ r.label }</span>
								<small>{ page ? page.label : '' }</small>
							</button>
						);
					} ) }
				</div>
			) }
		</div>
	);
};

/**
 * Left menu of a tab. mode: 'full' | 'rail' (icons + tooltips) | 'drawer'.
 * Groups have a name; the description is only a hover tooltip. `hrefFor( page )` builds the link.
 */
export default function SideMenu( { label, groups, pages, activeId, hrefFor, mode, locked, onNavigate, find, rail, onToggleRail } ) {
	const isRail = mode === 'rail';
	return (
		<nav className={ `ssgsw-ui-menu ssgsw-ui-menu--${ mode }` } aria-label={ label }>
			{ find && ! isRail && <FindSetting { ...find } /> }
			{ groups.map( ( group ) => {
				const items = pages.filter( ( p ) => p.group === group.id );
				if ( ! items.length ) {
					return null;
				}
				return (
					<div key={ group.id } className="ssgsw-ui-menu__group" role="group" aria-labelledby={ `ssgsw-mg-${ group.id }` }>
						<div className="ssgsw-ui-menu__heading" id={ `ssgsw-mg-${ group.id }` } title={ group.description }>
							<span>{ group.label }</span>
						</div>
						<ul>
							{ items.map( ( page ) => {
								const active = page.id === activeId;
								return (
									<li key={ page.id }>
										<a
											href={ hrefFor( page ) }
											className={ `ssgsw-ui-menu__item${ active ? ' is-active' : '' }` }
											aria-current={ active ? 'page' : undefined }
											title={ isRail ? page.label : undefined }
											onClick={ onNavigate }
										>
											<NavIcon icon={ page.icon } />
											<span className="ssgsw-ui-menu__label">{ page.label }</span>
											{ locked && <Icon name="lock" size={ 13 } className="ssgsw-ui-menu__lock" /> }
											{ isRail && <span className="screen-reader-text">{ page.label }</span> }
										</a>
									</li>
								);
							} ) }
						</ul>
					</div>
				);
			} ) }
			{ mode !== 'drawer' && (
				<button type="button" className="ssgsw-ui-menu__collapse" onClick={ onToggleRail } aria-label={ rail ? __( 'Expand the menu', TEXT_DOMAIN ) : __( 'Collapse the menu', TEXT_DOMAIN ) } title={ rail ? __( 'Expand the menu', TEXT_DOMAIN ) : __( 'Collapse the menu', TEXT_DOMAIN ) }>
					<Icon name="chevron" size={ 16 } className={ rail ? '' : 'is-flipped' } />
					{ ! rail && <span>{ __( 'Collapse', TEXT_DOMAIN ) }</span> }
				</button>
			) }
		</nav>
	);
}

export const menuLabel = ( tab ) => sprintf( /* translators: %s: Settings or Analytics */ __( '%s menu', TEXT_DOMAIN ), tab );
