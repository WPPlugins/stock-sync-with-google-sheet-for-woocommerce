import { getAjaxUrl, getNonce, getNotices, getTokenId, isVendorRequest } from '../Helpers';

/**
 * POST to admin-ajax with the JSON body the PHP handlers read through get_body().
 *
 * Mirrors the legacy Ajax.request(): nonce, vendor_request and token_id are always sent and
 * take precedence over caller data, so the dual admin/vendor nonce checks keep working.
 *
 * @param {string} action Full action name, e.g. 'ssgsw_update_options'.
 * @param {Object} data   Request payload.
 * @return {Promise<Object>} Decoded JSON response ({ success, data|message }).
 */
export async function ajaxPost( action, data = {} ) {
	const response = await fetch( `${ getAjaxUrl() }?action=${ encodeURIComponent( action ) }`, {
		method: 'POST',
		credentials: 'same-origin',
		headers: { 'Content-Type': 'application/json' },
		body: JSON.stringify( {
			...data,
			nonce: getNonce(),
			vendor_request: isVendorRequest(),
			token_id: getTokenId(),
		} ),
	} );

	if ( ! response.ok ) {
		throw new Error( `${ action } failed with HTTP ${ response.status }` );
	}

	return response.json();
}

/**
 * POST a form-encoded notice action. The Apps Script notice handlers in class-hooks.php read
 * $_POST and verify the ssgsw_nonce2 nonce, unlike the JSON-body ssgsw_* actions above.
 *
 * @param {string} action Action name, e.g. 'sssgw_already_updated'.
 * @return {Promise<Object>} Decoded JSON response.
 */
export async function noticePost( action ) {
	const response = await fetch( getAjaxUrl(), {
		method: 'POST',
		credentials: 'same-origin',
		body: new window.URLSearchParams( { action, nonce: getNotices().nonce || '' } ),
	} );

	if ( ! response.ok ) {
		throw new Error( `${ action } failed with HTTP ${ response.status }` );
	}

	return response.json();
}
