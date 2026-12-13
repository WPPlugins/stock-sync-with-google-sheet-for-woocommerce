import { __ } from '@wordpress/i18n';
import { useAnalyticsSettings } from './SettingsStore';

const TEXT_DOMAIN = 'stock-sync-with-google-sheet-for-woocommerce';

/** One sticky save bar for every Settings page (they share one draft). */
export default function SaveBar() {
	const { dirty, saving, save, discard } = useAnalyticsSettings();
	return (
		<div className={ `ssgsw-ui-savebar${ dirty ? ' is-visible' : '' }` } role="region" aria-label={ __( 'Unsaved changes', TEXT_DOMAIN ) } aria-hidden={ ! dirty }>
			<span className="screen-reader-text" aria-live="polite">{ dirty ? __( 'You have unsaved changes.', TEXT_DOMAIN ) : '' }</span>
			<span className="ssgsw-ui-savebar__msg">
				<span className="ssgsw-ui-savebar__dot" aria-hidden="true"></span>
				{ __( 'You have unsaved changes', TEXT_DOMAIN ) }
			</span>
			<span className="ssgsw-ui-savebar__actions">
				<button type="button" className="ssgsw-ui-btn ssgsw-ui-btn--secondary" onClick={ discard } disabled={ saving || ! dirty } tabIndex={ dirty ? 0 : -1 }>{ __( 'Discard', TEXT_DOMAIN ) }</button>
				<button type="button" className="ssgsw-ui-btn ssgsw-ui-btn--primary" onClick={ save } disabled={ saving || ! dirty } aria-busy={ saving } tabIndex={ dirty ? 0 : -1 }>
					{ saving && <span className="ssgsw-ui-savebar__spin" aria-hidden="true"></span> }
					{ saving ? __( 'Saving…', TEXT_DOMAIN ) : __( 'Save changes', TEXT_DOMAIN ) }
				</button>
			</span>
		</div>
	);
}
