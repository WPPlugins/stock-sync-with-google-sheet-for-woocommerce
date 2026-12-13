import { getAjaxUrl, getNonce, getTokenId, isVendorRequest } from '../../Helpers';
import { setMoneyFormat } from './format';

/**
 * admin-ajax call for the analytics screens. Unlike ajaxPost() it reads the JSON body of 4xx/5xx answers too,
 * so the server's own message and `code` (not_licensed, not_main_store, forecast_disabled, ai_not_configured …)
 * reach the screen instead of "failed with HTTP 403".
 *
 * Resolves to `data`; throws an Error with `message`, `code` and `status`.
 *
 * @param {string} action  Full action name.
 * @param {Object} payload Body fields.
 * @return {Promise<Object>} The response `data`.
 */
export async function analyticsCall( action, payload = {} ) {
	let response;
	try {
		response = await fetch( `${ getAjaxUrl() }?action=${ encodeURIComponent( action ) }`, {
			method: 'POST',
			credentials: 'same-origin',
			headers: { 'Content-Type': 'application/json' },
			body: JSON.stringify( { ...payload, nonce: getNonce(), vendor_request: isVendorRequest(), token_id: getTokenId() } ),
		} );
	} catch ( error ) {
		throw new Error( error.message || 'Request failed' );
	}
	let json = null;
	try {
		json = await response.json();
	} catch ( e ) {
		json = null;
	}
	if ( ! json || json.success !== true ) {
		const data = ( json && json.data ) || {};
		const failure = new Error( data.message || ( json && json.message ) || `${ action } failed with HTTP ${ response.status }` );
		failure.code = data.code || '';
		failure.status = data.status || response.status;
		throw failure;
	}
	if ( json.data && json.data.money_format ) {
		setMoneyFormat( json.data.money_format );
	}
	return json.data || {};
}
