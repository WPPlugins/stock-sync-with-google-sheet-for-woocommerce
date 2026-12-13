import { ajaxPost } from '../../api/ajax';

/**
 * Sales Analytics AI endpoints (registered by FlexStock Ultimate, class Ai_Ajax).
 * Every call resolves to the `data` object, or throws an Error with a readable `message` and the server `code`
 * (for example ai_not_configured, ai_paused, ai_daily_limit, ai_budget, ai_auth, ai_timeout).
 */
const call = async ( action, payload = {} ) => {
	let response;
	try {
		response = await ajaxPost( action, payload );
	} catch ( error ) {
		throw new Error( error.message || 'Request failed' );
	}
	if ( ! response || response.success !== true ) {
		const data = ( response && response.data ) || {};
		const failure = new Error( data.message || ( response && response.message ) || 'Request failed' );
		failure.code = data.code || '';
		throw failure;
	}
	return response.data || {};
};

/** Tiny test prompt to the saved provider/key. Resolves { ok, provider, model, tokens, message, usage }. */
export const testAiConnection = () => call( 'ssgsw_analytics_ai_test' );

/** Ask in a mode (ask | brief | explain | reorder | report). `range` is { days, to? }. */
export const askAi = ( { question = '', mode = 'ask', days = 28, to = '', from = '' } = {} ) =>
	call( 'ssgsw_analytics_ai_ask', { question, mode, days, ...( to ? { to } : {} ), ...( from ? { from } : {} ) } );

/** Status, usage and limits, history and the last daily brief. */
export const fetchAiUsage = () => call( 'ssgsw_analytics_ai_usage' );
