import { __ } from '@wordpress/i18n';
import Overview from '../Overview';
import Skus from '../Skus';
import Trends from '../Trends';
import StockHealth from '../StockHealth';
import Forecast from '../Forecast';
import Insights from '../Insights';
import AskAi from '../AskAi';
import Reports from '../Reports';
import Vendors from '../Vendors';
import Stores from '../Stores';

const TEXT_DOMAIN = 'stock-sync-with-google-sheet-for-woocommerce';

/**
 * Registry of the pages in the Analytics tab. The shell renders whatever is listed here.
 * { id, label, group, icon (key of ui/icons.jsx or an element), component, condition? }
 * `condition( { vendors, stores } )` hides a page (marketplace pages). Components receive
 * { range, setRange, onRange } from the shell. Ids are the route: #/analytics/<id>.
 */
export const ANALYTICS_PAGES = [
	{ id: 'overview', label: __( 'Overview', TEXT_DOMAIN ), group: 'sales', icon: 'overview', component: Overview },
	{ id: 'skus', label: __( 'Products', TEXT_DOMAIN ), group: 'sales', icon: 'tag', component: Skus },
	{ id: 'trends', label: __( 'Trends', TEXT_DOMAIN ), group: 'sales', icon: 'trends', component: Trends },
	{ id: 'stock-health', label: __( 'Stock', TEXT_DOMAIN ), group: 'planning', icon: 'stock', component: StockHealth },
	{ id: 'forecast', label: __( 'Forecast', TEXT_DOMAIN ), group: 'planning', icon: 'forecast', component: Forecast },
	{ id: 'insights', label: __( 'Insights', TEXT_DOMAIN ), group: 'ai', icon: 'insights', component: Insights },
	{ id: 'ask-ai', label: __( 'Ask AI', TEXT_DOMAIN ), group: 'ai', icon: 'chat', component: AskAi },
	{ id: 'reports', label: __( 'Custom reports', TEXT_DOMAIN ), group: 'reports', icon: 'report', component: Reports },
	{ id: 'vendors', label: __( 'Vendors', TEXT_DOMAIN ), group: 'marketplace', icon: 'store', component: Vendors, condition: ( ctx ) => !! ctx.vendors },
	{ id: 'stores', label: __( 'Stores', TEXT_DOMAIN ), group: 'marketplace', icon: 'globe', component: Stores, condition: ( ctx ) => !! ctx.stores },
];

/** Menu groups of the Analytics tab: a clear name plus a one-line description. */
export const ANALYTICS_GROUPS = [
	{ id: 'sales', label: __( 'Sales', TEXT_DOMAIN ), description: __( 'How much you are selling and what sells best', TEXT_DOMAIN ) },
	{ id: 'planning', label: __( 'Stock and planning', TEXT_DOMAIN ), description: __( 'What to reorder and what runs out next', TEXT_DOMAIN ) },
	{ id: 'ai', label: __( 'Tips and AI', TEXT_DOMAIN ), description: __( 'Plain-language advice and answers', TEXT_DOMAIN ) },
	{ id: 'reports', label: __( 'Reports', TEXT_DOMAIN ), description: __( 'Build and download your own reports', TEXT_DOMAIN ) },
	{ id: 'marketplace', label: __( 'Marketplace', TEXT_DOMAIN ), description: __( 'Sales of your vendors and other stores', TEXT_DOMAIN ) },
];
