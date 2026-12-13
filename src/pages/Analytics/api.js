import { ajaxPost } from '../../api/ajax';
import { setMoneyFormat } from './format';

/**
 * Sales Analytics settings endpoints (registered by FlexStock Ultimate).
 * Every call resolves to the `data` object or throws an Error with a readable message.
 */
const call = async ( action, payload = {} ) => {
	let response;
	try {
		response = await ajaxPost( action, payload );
	} catch ( error ) {
		throw new Error( error.message || 'Request failed' );
	}
	if ( ! response || response.success !== true ) {
		const message = ( response && response.data && response.data.message ) || ( response && response.message ) || 'Request failed';
		throw new Error( message );
	}
	const fmt = response.data && ( response.data.money_format || ( response.data.meta && response.data.meta.money_format ) );
	if ( fmt ) {
		setMoneyFormat( fmt );
	}
	return response.data || {};
};

export const fetchAnalyticsSettings = () => call( 'ssgsw_analytics_get_settings' );
export const saveAnalyticsSettings = ( settings ) => call( 'ssgsw_analytics_save_settings', { settings } );
export const saveAiKey = ( apiKey ) => call( 'ssgsw_analytics_save_ai_key', { api_key: apiKey } );
export const removeAiKey = () => call( 'ssgsw_analytics_remove_ai_key' );
export const fetchSyncStatus = () => call( 'ssgsw_analytics_sync_status' );
export const syncNow = () => call( 'ssgsw_analytics_sync_now' );
export const backfill = ( days ) => call( 'ssgsw_analytics_backfill', { days } );

// Report endpoints (Ultimate Admin_Ajax). `params` carries days/from/to and the screen's own filters.
export const fetchOverview = ( params = {} ) => call( 'ssgsw_analytics_overview', params );
export const fetchSkus = ( params = {} ) => call( 'ssgsw_analytics_skus', params );
export const fetchSku = ( sku, params = {} ) => call( 'ssgsw_analytics_sku', { ...params, sku } );
export const fetchStockHealth = () => call( 'ssgsw_analytics_stock_health' );
export const fetchTrends = ( params = {} ) => call( 'ssgsw_analytics_trends', params );
export const fetchBreakdown = ( dimension, params = {} ) => call( 'ssgsw_analytics_breakdown', { ...params, dimension } );
export const fetchInsights = ( params = {} ) => call( 'ssgsw_analytics_insights', params );
