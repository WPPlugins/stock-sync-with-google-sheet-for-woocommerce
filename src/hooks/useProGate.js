import { createContext, useContext } from '@wordpress/element';
import { useSettings } from '../contexts/SettingsContext';
import { isVendorPage } from '../Helpers';
import { showUpgradePopup } from '../utils/upgrade';

/**
 * Lets a locked control ask the page to show the "Contact admin" popup on vendor pages.
 * Provided by the Settings page; admin pages use the WPPOOL upgrade popup instead.
 */
export const VendorPopupContext = createContext( () => {} );

/**
 * Pro lock state for the current viewer.
 *
 * Locks are a frontend concern only: they decide what is shown and what a click does.
 * Authorisation stays with the AJAX handlers.
 *
 * @return {{ isPro: boolean, showLockedMessage: Function }} Lock state and the action for clicks on locked controls.
 */
const useProGate = () => {
	const { isPro } = useSettings();
	const openVendorPopup = useContext( VendorPopupContext );

	return {
		isPro,
		showLockedMessage: isVendorPage() ? openVendorPopup : showUpgradePopup,
	};
};

export default useProGate;
