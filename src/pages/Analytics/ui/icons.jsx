const P = {
	general: 'M3 11.5 12 4l9 7.5M5.5 10v9.5h4.5v-5h4v5h4.5V10',
	sync: 'M20 11a8 8 0 0 0-14.4-4.5M4 4v3.5h3.5M4 13a8 8 0 0 0 14.4 4.5M20 20v-3.5h-3.5',
	tabs: 'M4 5h16v14H4zM4 10h16M10 10v9',
	orders: 'M6 3h12v18l-3-2-3 2-3-2-3 2zM9 8h6M9 12h6',
	stock: 'M3.5 8 12 3.5 20.5 8v8L12 20.5 3.5 16zM3.5 8 12 12.5 20.5 8M12 12.5v8',
	forecast: 'M3 17l5-5 4 3 8-9M15 6h5v5',
	ai: 'M12 3l1.8 4.7L18.5 9.5l-4.7 1.8L12 16l-1.8-4.7L5.5 9.5l4.7-1.8zM18 15l.8 2.2L21 18l-2.2.8L18 21l-.8-2.2L15 18l2.2-.8z',
	bell: 'M6 16V11a6 6 0 0 1 12 0v5l1.5 2h-15zM10 20.5a2 2 0 0 0 4 0',
	store: 'M4 9l1.5-5h13L20 9M4 9v11h16V9M4 9a2.7 2.7 0 0 0 5.3 0 2.7 2.7 0 0 0 5.4 0A2.7 2.7 0 0 0 20 9M10 20v-5h4v5',
	globe: 'M12 3a9 9 0 1 0 0 18 9 9 0 0 0 0-18zM3 12h18M12 3c2.5 2.600 3.800 5.600 3.800 9S14.500 18.400 12 21c-2.500-2.600-3.800-5.600-3.800-9S9.500 5.600 12 3z',
	overview: 'M4 4h7v7H4zM13 4h7v4h-7zM13 10h7v10h-7zM4 13h7v7H4z',
	tag: 'M3 12V4h8l10 10-8 8zM7.500 8.500h.01',
	trends: 'M4 20V4M4 20h16M8 15l3-4 3 2 5-6',
	insights: 'M9 18h6M10 21h4M12 3a6 6 0 0 0-3.500 10.900c.6.5 1 1.200 1 2.100h5c0-.9.4-1.600 1-2.100A6 6 0 0 0 12 3z',
	chat: 'M4 5h16v11H9l-5 4zM8 9.500h8M8 12.500h5',
	report: 'M6 3h9l4 4v14H6zM14 3v5h5M9 13h7M9 17h7',
	lock: 'M6 11h12v9H6zM8.500 11V8a3.500 3.500 0 0 1 7 0v3',
	menu: 'M4 6h16M4 12h16M4 18h16',
	chevron: 'M9 6l6 6-6 6',
	chevdown: 'M6 9l6 6 6-6',
	help: 'M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18zM9.500 9.500a2.500 2.500 0 1 1 3.500 2.300c-.7.400-1 .9-1 1.700M12 17h.01',
	check: 'M5 12.500l4.500 4.500L19 7.500',
	info: 'M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18zM12 11v5M12 8h.01',
	close: 'M6 6l12 12M18 6L6 18',
	search: 'M11 18a7 7 0 1 0 0-14 7 7 0 0 0 0 14zM20 20l-4-4',
	external: 'M14 4h6v6M20 4l-9 9M18 14v6H4V6h6',
	sparkle: 'M12 3l1.8 4.700L18.500 9.500l-4.700 1.800L12 16l-1.800-4.700L5.500 9.500l4.700-1.800z',
};

/** One inline-SVG icon set (stroke icons, 24px grid). `name` is a key of P. */
export const Icon = ( { name, size = 18, className = '' } ) => (
	<svg className={ `ssgsw-ico ${ className }` } width={ size } height={ size } viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.7" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true" focusable="false">
		<path d={ P[ name ] || P.info } />
	</svg>
);

/** Renders a menu icon given as a key or as a ready element. */
export const NavIcon = ( { icon } ) => ( typeof icon === 'string' ? <Icon name={ icon } /> : icon || <Icon name="info" /> );
