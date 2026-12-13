// Single reader of the data PHP localizes as window.ssgsw_script (App::localized_script()).
// Components import from here instead of touching the global.

const config = Object.assign( {}, window.ssgsw_script || {} );

// Same truthiness rules as the legacy isTrue(): PHP options arrive as true, 1, "1" or "true".
export function isTrue( value ) {
	return value === true || value === 1 || value === '1' || value === 'true';
}

export function getConfig() {
	return config;
}

export function getAjaxUrl() {
	// Admin pages: WordPress's own `ajaxurl` follows the origin the admin is opened on (a localized absolute URL
	// can point to another host, e.g. a tunnel). Vendor/front-end pages have no `ajaxurl` and use the localized one.
	if ( typeof window.ajaxurl === 'string' && window.ajaxurl ) {
		return window.ajaxurl;
	}
	return config.ajax_url || window.location.origin + '/wp-admin/admin-ajax.php';
}

export function getNonce() {
	return config.nonce || '';
}

export function getTokenId() {
	return config.token_id || 0;
}

export function isVendorRequest() {
	return isTrue( config.vendor_request );
}

export function isVendorPage() {
	return isTrue( config.vendor_page );
}

// Raw option values, untouched, so saves send back the same types the legacy UI sent.
export function getOptions() {
	return config.options || {};
}

export function isPro() {
	return isTrue( config.is_license_valid );
}

export function isUltimateInstalled() {
	return isTrue( config.is_ultimate_installed );
}

export function isUltimateActive() {
	return isTrue( config.is_ultimate_active );
}

export function isSetupComplete() {
	return isTrue( config.is_setup_complete );
}

export function isPluginReady() {
	return isTrue( config.is_plugin_ready );
}

export function isWooActive() {
	return isTrue( config.is_woocommerce_activated );
}

export function isWooInstalled() {
	return isTrue( config.is_woocommerce_installed );
}

export function getProductTypes() {
	return config.product_type || {};
}

export function getProductStatuses() {
	return config.product_status || [];
}

export function getProductCategories() {
	return config.product_category || {};
}

export function getFilters() {
	return config.all_filter || [];
}

export function getSiteAttributes() {
	return config.site_attributes || [];
}

/**
 * The Apps Script source, byte for byte as shipped in public/js/AppsScript.js.
 *
 * Read from the base64 copy: wp_localize_script() HTML-decodes plain strings, which broke the sheet sidebar
 * (`'Can&#39;t …'` became `'Can't …'`). Falls back to the plain copy, which PHP protects against that decode.
 *
 * @return {string} Script source.
 */
export function getAppsScript() {
	if ( config.apps_script_b64 ) {
		try {
			const bytes = Uint8Array.from( window.atob( config.apps_script_b64 ), ( c ) => c.charCodeAt( 0 ) );
			return new window.TextDecoder( 'utf-8' ).decode( bytes );
		} catch ( e ) {
			// Fall through to the plain copy.
		}
	}
	return config.apps_script || '';
}

export function getLicenseTrigger() {
	return isTrue( config.ssgsw_license_trigger );
}

export function getLimit() {
	return config.limit;
}

export function getPublicUrl() {
	return config.public_url || '';
}

export function getAdminPageUrl() {
	return config.admin_page_url || '';
}

export function getSettingPageUrl() {
	return config.setting_page_url || '';
}

// Vendor frontend only: the FlexStock page inside the Dokan/WCFM dashboard.
export function getVendorDashboardUrl() {
	return config.vendor_dashboard_url || config.setting_page_url || '';
}

// { custom_fields, sync_time_labels, ult_flags } from App::get_settings_ui_data() (Settings screen only).
export function getSettingsUi() {
	return config.settings_ui || { custom_fields: [], sync_time_labels: [], ult_flags: {} };
}

// { apps_script: bool, upgrade: bool, nonce: string } from App::get_notice_flags().
export function getNotices() {
	return config.notices || {};
}

export function isDebug() {
	return isTrue( config.is_debug );
}

// Add-ons page: install/activation states (existing keys) plus App::get_addons_data().
export function getAddons() {
	return {
		...( config.addons || {} ),
		vendorActive: isTrue( config.vendor_active ),
		vendorInstalled: isTrue( config.multi_vendor_install ),
		multiStoreActive: isTrue( config.is_multistore_activate ),
		multiStoreInstalled: isTrue( config.is_multistore_installed ),
		multiStoreProActive: isTrue( config.is_multistore_pro_activate ),
		multiStoreProInstalled: isTrue( config.is_multistore_pro_installed ),
	};
}
