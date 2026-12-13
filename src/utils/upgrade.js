// Opens the WPPOOL "Upgrade to Ultimate" popup printed by includes/wppool/class-plugin.php (admin only),
// the same popup the legacy `.ssgsw-promo` click handler in the removed src/js/events.js opened.
export const showUpgradePopup = () => {
	if ( window.WPPOOL && typeof window.WPPOOL.Popup === 'function' ) {
		window.WPPOOL.Popup( 'stock_sync_with_google_sheet_for_woocommerce' ).show();
		return;
	}

	window.open( 'https://wppool.dev/flexstock-pricing', '_blank', 'noopener' );
};
