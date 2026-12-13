import { __ } from '@wordpress/i18n';
import General from './settings/General';
import SheetSync from './settings/SheetSync';
import ReportTabs from './settings/ReportTabs';
import Orders from './settings/Orders';
import StockRules from './settings/StockRules';
import ForecastProfit from './settings/ForecastProfit';
import AiAssistant from './settings/AiAssistant';
import Alerts from './settings/Alerts';
import { Vendors, Stores } from './settings/Marketplace';

const TEXT_DOMAIN = 'stock-sync-with-google-sheet-for-woocommerce';

/** Pages of the Settings tab. Route: #/settings/<id>. Ordered by how often people need them. */
export const SETTINGS_PAGES = [
	{ id: 'general', label: __( 'General', TEXT_DOMAIN ), group: 'start', icon: 'general', component: General },
	{ id: 'sheet-sync', label: __( 'Keep the sheet updated', TEXT_DOMAIN ), group: 'sheets', icon: 'sync', component: SheetSync },
	{ id: 'report-tabs', label: __( 'Sheet report tabs', TEXT_DOMAIN ), group: 'sheets', icon: 'tabs', component: ReportTabs },
	{ id: 'orders', label: __( 'Which orders count', TEXT_DOMAIN ), group: 'data', icon: 'orders', component: Orders },
	{ id: 'stock-rules', label: __( 'Low stock and reorder', TEXT_DOMAIN ), group: 'data', icon: 'stock', component: StockRules },
	{ id: 'forecast-profit', label: __( 'Forecast and profit', TEXT_DOMAIN ), group: 'data', icon: 'forecast', component: ForecastProfit },
	{ id: 'ai', label: __( 'AI assistant', TEXT_DOMAIN ), group: 'help', icon: 'ai', component: AiAssistant },
	{ id: 'alerts', label: __( 'Alerts', TEXT_DOMAIN ), group: 'help', icon: 'bell', component: Alerts },
	{ id: 'vendors', label: __( 'Vendors', TEXT_DOMAIN ), group: 'marketplace', icon: 'store', component: Vendors, condition: ( ctx ) => !! ctx.vendors },
	{ id: 'stores', label: __( 'Connected stores', TEXT_DOMAIN ), group: 'marketplace', icon: 'globe', component: Stores, condition: ( ctx ) => !! ctx.stores },
];

export const SETTINGS_GROUPS = [
	{ id: 'start', label: __( 'Get started', TEXT_DOMAIN ), description: __( 'Turn analytics on and see how it is going', TEXT_DOMAIN ) },
	{ id: 'sheets', label: __( 'Google Sheets', TEXT_DOMAIN ), description: __( 'What goes into your sheet and when', TEXT_DOMAIN ) },
	{ id: 'data', label: __( 'Sales and stock', TEXT_DOMAIN ), description: __( 'What counts as a sale and when stock is low', TEXT_DOMAIN ) },
	{ id: 'help', label: __( 'Assistant and alerts', TEXT_DOMAIN ), description: __( 'AI help and messages when something needs you', TEXT_DOMAIN ) },
	{ id: 'marketplace', label: __( 'Marketplace', TEXT_DOMAIN ), description: __( 'Vendors and other connected stores', TEXT_DOMAIN ) },
];

/**
 * "Find a setting" index: every setting by plain label plus other words people may type.
 * { page, id (row id, see SettingRow), label, words }.
 */
export const SETTINGS_INDEX = [
	{ page: 'general', id: 'enabled', label: __( 'Turn on Sales Analytics', TEXT_DOMAIN ), words: 'enable on off analytics track' },
	{ page: 'general', id: 'show_in_wp', label: __( 'Show analytics in WordPress', TEXT_DOMAIN ), words: 'reports tab dashboard wordpress admin' },
	{ page: 'sheet-sync', id: 'sync.enabled', label: __( 'Keep the sheet updated automatically', TEXT_DOMAIN ), words: 'daily auto sync schedule automatic' },
	{ page: 'sheet-sync', id: 'sync.frequency', label: __( 'How often the sheet updates', TEXT_DOMAIN ), words: 'frequency hourly daily every 6 hours schedule' },
	{ page: 'sheet-sync', id: 'sync.hour', label: __( 'Time of day', TEXT_DOMAIN ), words: 'hour time schedule' },
	{ page: 'sheet-sync', id: 'sync.rerecord_recent', label: __( 'Correct recent days every night', TEXT_DOMAIN ), words: 'cancelled refunds re-check last 7 days' },
	{ page: 'sheet-sync', id: 'sync.on_order_change', label: __( 'Update the sheet within a minute of each order', TEXT_DOMAIN ), words: 'real time order change instant' },
	{ page: 'sheet-sync', id: 'sync.enabled', label: __( 'Who updates the sheet', TEXT_DOMAIN ), words: 'method wordpress cron apps script trigger google' },
	{ page: 'sheet-sync', id: 'sync.enabled', label: __( 'Add past sales (30 / 90 / 365 days)', TEXT_DOMAIN ), words: 'backfill import history sync now' },
	{ page: 'report-tabs', id: 'reports.daily.mode', label: __( 'Daily sales by product: which days to show', TEXT_DOMAIN ), words: 'sku sales tab rolling since date days' },
	{ page: 'report-tabs', id: 'reports.daily.categories', label: __( 'Only these categories', TEXT_DOMAIN ), words: 'category filter report tab' },
	{ page: 'report-tabs', id: 'reports.daily.skus', label: __( 'Only these products', TEXT_DOMAIN ), words: 'sku filter report tab product codes' },
	{ page: 'report-tabs', id: 'reports.compare.days', label: __( 'Compare with before: days to compare', TEXT_DOMAIN ), words: 'compare tab' },
	{ page: 'report-tabs', id: 'reports.dashboard.days', label: __( 'Sales dashboard: number of days shown', TEXT_DOMAIN ), words: 'dashboard tab' },
	{ page: 'report-tabs', id: 'reports.stock_health.categories', label: __( 'Stock tab: which stock lists to show', TEXT_DOMAIN ), words: 'stock health statuses out of stock overstock' },
	{ page: 'report-tabs', id: 'reports.insights.days', label: __( 'Tips and warnings: number of days to look at', TEXT_DOMAIN ), words: 'insights tab' },
	{ page: 'orders', id: 'data.statuses', label: __( 'Which orders count as sales', TEXT_DOMAIN ), words: 'order status completed processing refunded' },
	{ page: 'orders', id: 'data.snapshot_retention', label: __( 'Keep daily stock records for', TEXT_DOMAIN ), words: 'stock history retention snapshot' },
	{ page: 'stock-rules', id: 'stock.low_stock_threshold', label: __( 'Low stock below', TEXT_DOMAIN ), words: 'low stock threshold units' },
	{ page: 'stock-rules', id: 'stock.lead_time', label: __( 'Days your supplier needs to deliver', TEXT_DOMAIN ), words: 'lead time supplier reorder' },
	{ page: 'stock-rules', id: 'stock.safety_days', label: __( 'Extra days of stock to keep', TEXT_DOMAIN ), words: 'safety days buffer' },
	{ page: 'stock-rules', id: 'stock.dead_stock_days', label: __( 'A product is “not selling” after', TEXT_DOMAIN ), words: 'dead stock slow' },
	{ page: 'stock-rules', id: 'stock.overstock_days', label: __( 'Too much stock when it lasts longer than', TEXT_DOMAIN ), words: 'overstock days of cover' },
	{ page: 'forecast-profit', id: 'forecast.enabled', label: __( 'Predict future sales', TEXT_DOMAIN ), words: 'forecast demand' },
	{ page: 'forecast-profit', id: 'forecast.horizon', label: __( 'Forecast how far ahead', TEXT_DOMAIN ), words: 'horizon days' },
	{ page: 'forecast-profit', id: 'forecast.method', label: __( 'Forecast style', TEXT_DOMAIN ), words: 'method trend steady' },
	{ page: 'forecast-profit', id: 'margin.default_margin_pct', label: __( 'Profit margin for products without a cost', TEXT_DOMAIN ), words: 'default margin profit' },
	{ page: 'forecast-profit', id: 'margin.default_margin_pct', label: __( 'Where your cost price is stored', TEXT_DOMAIN ), words: 'cost meta key cogs purchase price' },
	{ page: 'ai', id: 'ai.provider', label: __( 'AI company and model', TEXT_DOMAIN ), words: 'provider openai claude gemini' },
	{ page: 'ai', id: 'ai.provider', label: __( 'Your AI key', TEXT_DOMAIN ), words: 'api key token' },
	{ page: 'ai', id: 'ai.send_product_names', label: __( 'Share product names with the AI', TEXT_DOMAIN ), words: 'privacy names sku' },
	{ page: 'ai', id: 'ai.daily_limit', label: __( 'Questions allowed per day', TEXT_DOMAIN ), words: 'limit requests daily' },
	{ page: 'ai', id: 'ai.monthly_budget', label: __( 'Monthly AI spending limit', TEXT_DOMAIN ), words: 'budget cost usd' },
	{ page: 'ai', id: 'ai.paused', label: __( 'Pause the AI assistant', TEXT_DOMAIN ), words: 'stop pause' },
	{ page: 'ai', id: 'email.enabled', label: __( 'Send me a daily email summary', TEXT_DOMAIN ), words: 'email briefing report morning' },
	{ page: 'alerts', id: 'alerts.enabled', label: __( 'Send me alerts', TEXT_DOMAIN ), words: 'notifications warning' },
	{ page: 'alerts', id: 'alerts.channels.email', label: __( 'Send alerts by email', TEXT_DOMAIN ), words: 'email recipients' },
	{ page: 'alerts', id: 'alerts.channels.slack', label: __( 'Send alerts to Slack', TEXT_DOMAIN ), words: 'slack webhook' },
	{ page: 'alerts', id: 'alerts.rules.sales_drop_pct', label: __( 'Tell me when weekly sales drop by', TEXT_DOMAIN ), words: 'sales drop percent' },
	{ page: 'alerts', id: 'alerts.quiet_hours', label: __( 'Don’t send alerts at night', TEXT_DOMAIN ), words: 'quiet hours sleep' },
	{ page: 'alerts', id: 'alerts.test', label: __( 'Send a test alert', TEXT_DOMAIN ), words: 'test' },
	{ page: 'vendors', id: 'vendors.enabled', label: __( 'Show analytics to vendors', TEXT_DOMAIN ), words: 'vendor dokan wcfm', condition: ( ctx ) => !! ctx.vendors },
	{ page: 'vendors', id: 'vendors.visibility', label: __( 'What vendors can see', TEXT_DOMAIN ), words: 'visibility earnings', condition: ( ctx ) => !! ctx.vendors },
	{ page: 'stores', id: 'stores.enabled', label: __( 'Include my connected stores', TEXT_DOMAIN ), words: 'multi store', condition: ( ctx ) => !! ctx.stores },
];
