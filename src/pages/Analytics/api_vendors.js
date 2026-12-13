import { analyticsCall as call } from './api_call';

/**
 * Multivendor analytics endpoints (FlexStock Ultimate Admin_Ajax). Admin only.
 * Every call resolves to the `data` object or throws an Error with a readable message.
 */

/** All-vendors report: { vendors, totals, store, other, marketplace, currency, from, to }. `params`: days/from/to/sort. */
export const fetchVendors = ( params = {} ) => call( 'ssgsw_analytics_vendors', params );

/** One vendor SKU list, exactly what that vendor sees (the admin passes `vendor`). */
export const fetchVendorSkus = ( vendorId, params = {} ) => call( 'ssgsw_analytics_skus', { ...params, vendor: vendorId, sort: 'units', limit: 50 } );
