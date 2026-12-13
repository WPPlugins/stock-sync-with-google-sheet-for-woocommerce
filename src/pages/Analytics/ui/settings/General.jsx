import { useEffect, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { useAnalyticsSettings } from '../SettingsStore';
import { Badge, Card, Notice, PageHeader, SettingsLayout, SwitchRow } from '../controls';
import SheetPreview from '../preview/SheetPreview';
import { fetchSyncStatus } from '../../api';
import { getOptions } from '../../../../Helpers';

const TEXT_DOMAIN = 'stock-sync-with-google-sheet-for-woocommerce';

/** Quick status from the saved settings: sheet connected, last update, next update. */
const QuickStatus = ( { saved } ) => {
	const [ sync, setSync ] = useState( null );
	const [ loading, setLoading ] = useState( true );
	useEffect( () => {
		fetchSyncStatus().then( ( data ) => setSync( data.sync ) ).catch( () => {} ).then( () => setLoading( false ) );
	}, [] );
	const connected = !! getOptions().spreadsheet_url;
	const last = sync && sync.last_sync;
	return (
		<ul className="ssgsw-ui-status">
			<li>
				<span>{ __( 'Google Sheet', TEXT_DOMAIN ) }</span>
				{ connected ? <Badge tone="success">{ __( 'Connected', TEXT_DOMAIN ) }</Badge> : <Badge tone="warning">{ __( 'Not connected yet', TEXT_DOMAIN ) }</Badge> }
			</li>
			<li>
				<span>{ __( 'Sales Analytics', TEXT_DOMAIN ) }</span>
				{ saved.enabled ? <Badge tone="success">{ __( 'On', TEXT_DOMAIN ) }</Badge> : <Badge>{ __( 'Off', TEXT_DOMAIN ) }</Badge> }
			</li>
			<li>
				<span>{ __( 'Last sheet update', TEXT_DOMAIN ) }</span>
				<strong>{ last ? last.time : loading ? <span className="ssgsw-ui-status__loading">{ __( 'Loading…', TEXT_DOMAIN ) }</span> : __( 'Not yet', TEXT_DOMAIN ) }</strong>
			</li>
			{ sync && sync.next_run && (
				<li>
					<span>{ __( 'Next sheet update', TEXT_DOMAIN ) }</span>
					<strong>{ sync.next_run }</strong>
				</li>
			) }
		</ul>
	);
};

export default function General() {
	const { v, set, saved } = useAnalyticsSettings();
	const enabled = !! v( 'enabled' );
	const reportsOn = !! saved.enabled && !! saved.show_in_wp;

	return (
		<SettingsLayout preview={ <SheetPreview page="general" /> }>
			<PageHeader
				title={ __( 'General', TEXT_DOMAIN ) }
				description={ __( 'Turn Sales Analytics on and choose where to see your reports.', TEXT_DOMAIN ) }
			/>
			<Card title={ __( 'Sales Analytics', TEXT_DOMAIN ) }>
				<SwitchRow
					id="enabled"
					label={ __( 'Turn on Sales Analytics', TEXT_DOMAIN ) }
					help={ __( 'Track daily sales for each product.', TEXT_DOMAIN ) }
					checked={ enabled }
					onChange={ set( 'enabled' ) }
				/>
				{ enabled && (
					<SwitchRow
						id="show_in_wp"
						label={ __( 'Show analytics in WordPress', TEXT_DOMAIN ) }
						help={ __( 'Adds the Analytics tab next to Settings.', TEXT_DOMAIN ) }
						checked={ v( 'show_in_wp' ) }
						onChange={ set( 'show_in_wp' ) }
					/>
				) }
				{ ! enabled && <Notice>{ __( 'Analytics is off. You can still prepare your settings; nothing runs until you turn it on and save.', TEXT_DOMAIN ) }</Notice> }
				{ enabled && ! v( 'show_in_wp' ) && (
					<Notice>{ __( 'The Analytics tab is hidden. Turn on “Show analytics in WordPress” and save to see your reports here.', TEXT_DOMAIN ) }</Notice>
				) }
				{ reportsOn && (
					<div className="ssgsw-ui-callout">
						<span>{ __( 'Your reports are ready.', TEXT_DOMAIN ) }</span>
						<a className="ssgsw-ui-btn ssgsw-ui-btn--primary" href="#/analytics/overview">{ __( 'Open Analytics', TEXT_DOMAIN ) }</a>
					</div>
				) }
			</Card>
			<Card title={ __( 'Quick status', TEXT_DOMAIN ) }>
				<QuickStatus saved={ saved } />
			</Card>
		</SettingsLayout>
	);
}
