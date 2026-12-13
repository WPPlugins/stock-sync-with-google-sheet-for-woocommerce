import { analyticsCall as call } from './api_call';

/**
 * Multi-Store analytics endpoints (FlexStock Ultimate, class Stores). Admin only, Multi-Store main store only.
 * Every call resolves to the `data` object or throws an Error with a readable `message` and the server `code`
 * (for example not_main_store).
 */

/**
 * All-stores report: { stores, totals, top_skus, stock, unmatched, currency_mode, main_currency, from, to, ... }.
 * `params`: days | from/to, store (all | this | store id).
 */
export const fetchStores = ( params = {} ) => call( 'ssgsw_analytics_stores', params );

/** Collect every connected store now (includes today). Resolves { cached, message, run, stores }. */
export const collectStoresNow = ( force = false ) => call( 'ssgsw_analytics_collect_now', force ? { force: true } : {} );
