import { __ } from '@wordpress/i18n';
import { Icon } from '../icons';

const TEXT_DOMAIN = 'stock-sync-with-google-sheet-for-woocommerce';
const LETTERS = [ 'A', 'B', 'C', 'D', 'E', 'F', 'G', 'H' ];

export const FS_TABS = [
	{ id: 'daily', label: 'SKU Sales (FS)' },
	{ id: 'compare', label: 'SKU Compare (FS)' },
	{ id: 'dashboard', label: 'Dashboard (FS)' },
	{ id: 'stock', label: 'Stock Health (FS)' },
	{ id: 'insights', label: 'Insights (FS)' },
];

/** Frame around a preview: the label chip, the content and an optional caption. */
export const PreviewFrame = ( { children, caption, sampleNote } ) => (
	<div className="ssgsw-sp">
		<div className="ssgsw-sp__chip">
			<Icon name="sparkle" size={ 13 } />
			<span>{ __( 'Preview: what your sheet will look like after you save', TEXT_DOMAIN ) }</span>
		</div>
		<div className="ssgsw-sp__stage">{ children }</div>
		{ caption && <p className="ssgsw-sp__caption">{ caption }</p> }
		{ sampleNote && <p className="ssgsw-sp__note">{ sampleNote }</p> }
	</div>
);

const SheetLogo = () => (
	<svg width="16" height="20" viewBox="0 0 16 20" aria-hidden="true">
		<path d="M1 2.500A1.500 1.500 0 0 1 2.500 1H10l5 5v11.500a1.500 1.500 0 0 1-1.500 1.500h-11A1.500 1.500 0 0 1 1 17.500z" fill="#1fa463" />
		<path d="M10 1v4a1 1 0 0 0 1 1h4z" fill="#0d7a45" />
		<path d="M4 9h8v6H4zM4 12h8M8 9v6" stroke="#fff" strokeWidth="1" fill="none" />
	</svg>
);

/** A little Google Sheets window. `sidebar` slides in from the right when `sidebarOpen`. */
export const SheetWindow = ( { name, menuOpen, analyticsMenu, tabs = [], activeTab, onTab, sidebar, sidebarOpen, off, offText, children, dimmed } ) => (
	<div className={ `ssgsw-sw${ off ? ' is-off' : '' }` }>
		<div className="ssgsw-sw__title">
			<SheetLogo />
			<span className="ssgsw-sw__name">{ name || __( 'My store stock', TEXT_DOMAIN ) }</span>
			<Icon name="tag" size={ 12 } className="ssgsw-sw__star" />
			<span className="ssgsw-sw__share">{ __( 'Share', TEXT_DOMAIN ) }</span>
		</div>
		<div className="ssgsw-sw__menubar" role="presentation">
			{ [ 'File', 'Edit', 'View', 'Insert', 'Format', 'Data', 'Tools', 'Extensions' ].map( ( m ) => <span key={ m }>{ m }</span> ) }
			<span className={ `ssgsw-sw__stocksync${ menuOpen ? ' is-open' : '' }` }>Stock Sync</span>
			<span>Help</span>
			{ menuOpen && (
				<div className="ssgsw-sw__dropdown">
					<span>{ __( 'Sync products now', TEXT_DOMAIN ) }</span>
					<span>{ __( 'Settings', TEXT_DOMAIN ) }</span>
					<span className={ `ssgsw-sw__dd-an${ analyticsMenu ? ' is-visible' : '' }` }>
						<Icon name="trends" size={ 12 } /> { __( 'Sales Analytics', TEXT_DOMAIN ) }
					</span>
				</div>
			) }
		</div>
		<div className={ `ssgsw-sw__body${ sidebar && sidebarOpen ? ' has-sidebar' : '' }` }>
			<div className={ `ssgsw-sw__sheet${ dimmed ? ' is-dimmed' : '' }` }>{ children }</div>
			{ sidebar && (
				<div className={ `ssgsw-sw__sidebar${ sidebarOpen ? ' is-open' : '' }` } aria-hidden={ ! sidebarOpen }>
					{ sidebar }
				</div>
			) }
			{ off && <div className="ssgsw-sw__off"><span>{ offText || __( 'Analytics is off', TEXT_DOMAIN ) }</span></div> }
		</div>
		<div className="ssgsw-sw__tabs" role="presentation">
			<span className="ssgsw-sw__plus">+</span>
			<span className={ `ssgsw-sw__tab${ ! tabs.length || ! activeTab ? ' is-active' : '' }` }>Products</span>
			{ tabs.map( ( t ) => (
				<button type="button" key={ t.id } className={ `ssgsw-sw__tab is-fs${ t.id === activeTab ? ' is-active' : '' }` } onClick={ onTab ? () => onTab( t.id ) : undefined } tabIndex={ onTab ? 0 : -1 }>
					{ t.label }
				</button>
			) ) }
		</div>
	</div>
);

/** Spreadsheet grid: column letters, row numbers, a bold header row. `rows` cells: string | { t, cls }. */
export const MiniGrid = ( { headers, rows, num = [], min = 7, highlight, animateKey } ) => {
	const padded = rows.length < min ? [ ...rows, ...Array.from( { length: min - rows.length }, () => null ) ] : rows;
	return (
		<table className="ssgsw-grid" aria-hidden="true">
			<thead>
				<tr className="ssgsw-grid__letters">
					<th></th>
					{ headers.map( ( h, i ) => <th key={ i }>{ LETTERS[ i ] }</th> ) }
				</tr>
				<tr className="ssgsw-grid__head">
					<th>1</th>
					{ headers.map( ( h, i ) => <td key={ i } className={ num.includes( i ) ? 'is-num' : '' }>{ h }</td> ) }
				</tr>
			</thead>
			<tbody>
				{ padded.map( ( row, r ) => (
					<tr key={ `${ animateKey || '' }-${ r }-${ row ? String( row[ 0 ] && row[ 0 ].t !== undefined ? row[ 0 ].t : row[ 0 ] ) : 'e' }` } className={ `${ row && highlight && highlight( r ) ? 'is-hl' : '' }${ row ? ' is-row' : '' }` } style={ { animationDelay: `${ Math.min( r, 10 ) * 28 }ms` } }>
						<th>{ r + 2 }</th>
						{ headers.map( ( h, c ) => {
							const cell = row ? row[ c ] : '';
							const obj = cell && typeof cell === 'object' ? cell : { t: cell };
							return <td key={ c } className={ `${ num.includes( c ) ? 'is-num' : '' } ${ obj.cls || '' }` }>{ obj.t }</td>;
						} ) }
					</tr>
				) ) }
			</tbody>
		</table>
	);
};

/** Sidebar panel inside the Sheets window. */
export const SidePanel = ( { title = __( 'Sales Analytics', TEXT_DOMAIN ), children } ) => (
	<div className="ssgsw-side">
		<div className="ssgsw-side__head">
			<Icon name="trends" size={ 13 } />
			<strong>{ title }</strong>
			<Icon name="close" size={ 11 } className="ssgsw-side__x" />
		</div>
		{ children }
	</div>
);

/** A mini WordPress admin window. */
export const WpMini = ( { analyticsTab } ) => (
	<div className="ssgsw-wp" aria-hidden="true">
		<div className="ssgsw-wp__bar"><span className="ssgsw-wp__dot"></span><span className="ssgsw-wp__dot"></span><span className="ssgsw-wp__dot"></span><span className="ssgsw-wp__url">yourstore.com/wp-admin</span></div>
		<div className="ssgsw-wp__body">
			<div className="ssgsw-wp__menu">
				<span></span><span></span><span className="is-on"></span><span></span>
			</div>
			<div className="ssgsw-wp__main">
				<strong>{ __( 'Sales Analytics', TEXT_DOMAIN ) }</strong>
				<div className="ssgsw-wp__tabs">
					<span className="is-active">{ __( 'Settings', TEXT_DOMAIN ) }</span>
					<span className={ `ssgsw-wp__an${ analyticsTab ? ' is-visible' : '' }` }>{ __( 'Analytics', TEXT_DOMAIN ) }</span>
				</div>
				<div className="ssgsw-wp__lines"><span></span><span></span><span></span></div>
			</div>
		</div>
		<p className="ssgsw-wp__label">{ analyticsTab ? __( 'WordPress: the Analytics tab is shown', TEXT_DOMAIN ) : __( 'WordPress: the Analytics tab is hidden', TEXT_DOMAIN ) }</p>
	</div>
);

export const StatusChip = ( { status, label } ) => <span className={ `ssgsw-chipst ssgsw-chipst--${ status }` }>{ label }</span>;

/** Tiny SVG bar chart. */
export const MiniBars = ( { values, height = 54 } ) => {
	const max = Math.max( ...values, 1 );
	const w = 100 / values.length;
	return (
		<svg viewBox={ `0 0 100 ${ height }` } preserveAspectRatio="none" className="ssgsw-bars" aria-hidden="true">
			{ values.map( ( val, i ) => <rect key={ i } x={ i * w + w * 0.15 } width={ w * 0.7 } y={ height - ( val / max ) * ( height - 4 ) } height={ ( val / max ) * ( height - 4 ) } rx="0.8" /> ) }
		</svg>
	);
};
