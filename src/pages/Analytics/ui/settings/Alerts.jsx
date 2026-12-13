import { useEffect, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { useAnalyticsSettings } from '../SettingsStore';
import { Badge, Button, Card, Notice, NumberInput, PageHeader, SettingRow, SettingsLayout, SwitchRow, TextInput } from '../controls';
import SheetPreview from '../preview/SheetPreview';
import { removeSlackWebhook, saveSlackWebhook, sendTestAlert, fetchAlertLog } from '../../api_expansion';
import { Icon } from '../icons';

const TEXT_DOMAIN = 'stock-sync-with-google-sheet-for-woocommerce';

/** "22:00-07:00" <-> { from, to }; 'none' = off. */
const parseQuiet = ( value ) => {
	const m = /^(\d{2}:\d{2})-(\d{2}:\d{2})$/.exec( String( value || '' ) );
	return m ? { from: m[ 1 ], to: m[ 2 ] } : null;
};

const AlertLogItem = ( { entry } ) => {
	const alerts = Array.isArray( entry.alerts ) ? entry.alerts : [];
	const channels = entry.channels && typeof entry.channels === 'object' ? Object.keys( entry.channels ) : [];
	return (
		<li className="ssgsw-ui-log__item">
			<div className="ssgsw-ui-log__head">
				<span className="ssgsw-ui-muted">{ entry.time }</span>
				{ entry.test && <Badge tone="info">{ __( 'Test', TEXT_DOMAIN ) }</Badge> }
				{ channels.map( ( ch ) => (
					<Badge key={ ch } tone={ entry.channels[ ch ].ok ? 'success' : 'danger' }>
						{ ch === 'slack' ? 'Slack' : __( 'Email', TEXT_DOMAIN ) } { entry.channels[ ch ].ok ? __( 'sent', TEXT_DOMAIN ) : __( 'failed', TEXT_DOMAIN ) }
					</Badge>
				) ) }
			</div>
			<span>
				{ alerts.slice( 0, 3 ).map( ( a ) => a.title ).join( ' · ' ) }
				{ alerts.length > 3 ? ` ${ sprintf( __( '+%d more', TEXT_DOMAIN ), alerts.length - 3 ) }` : '' }
			</span>
		</li>
	);
};

export default function Alerts() {
	const { v, set, meta, setMeta, dirty, saved, notices } = useAnalyticsSettings();
	const [ hookInput, setHookInput ] = useState( '' );
	const [ hookBusy, setHookBusy ] = useState( false );
	const [ replacingHook, setReplacingHook ] = useState( false );
	const [ testing, setTesting ] = useState( false );
	const [ testResult, setTestResult ] = useState( null );
	const [ log, setLog ] = useState( null );
	const [ logError, setLogError ] = useState( '' );

	useEffect( () => {
		fetchAlertLog( 8 ).then( ( data ) => setLog( data ) ).catch( ( e ) => setLogError( e.message ) );
	}, [] );

	const hook = meta.slack_webhook || { set: false, last4: '' };
	const quiet = parseQuiet( v( 'alerts.quiet_hours' ) );

	const submitHook = async () => {
		if ( ! hookInput.trim() ) {
			return;
		}
		setHookBusy( true );
		try {
			const data = await saveSlackWebhook( hookInput.trim() );
			setMeta( ( previous ) => ( { ...previous, slack_webhook: data.slack_webhook } ) );
			setHookInput( '' );
			setReplacingHook( false );
			notices.success( __( 'Slack link saved', TEXT_DOMAIN ), __( 'It is stored encrypted in WordPress and never shown again.', TEXT_DOMAIN ) );
		} catch ( error ) {
			notices.error( __( 'Slack link not saved', TEXT_DOMAIN ), error.message );
		} finally {
			setHookBusy( false );
		}
	};

	const deleteHook = async () => {
		// eslint-disable-next-line no-alert
		if ( ! window.confirm( __( 'Remove the saved Slack link? Slack messages stop until you add one again.', TEXT_DOMAIN ) ) ) {
			return;
		}
		setHookBusy( true );
		try {
			const data = await removeSlackWebhook();
			setMeta( ( previous ) => ( { ...previous, slack_webhook: data.slack_webhook } ) );
			notices.success( __( 'Slack link removed', TEXT_DOMAIN ) );
		} catch ( error ) {
			notices.error( __( 'Slack link not removed', TEXT_DOMAIN ), error.message );
		} finally {
			setHookBusy( false );
		}
	};

	const runTest = async () => {
		setTesting( true );
		setTestResult( null );
		try {
			const data = await sendTestAlert();
			setTestResult( data );
			if ( Array.isArray( data.log ) ) {
				setLog( ( previous ) => ( { ...( previous || {} ), log: data.log.slice( 0, 8 ) } ) );
			}
			if ( data.ok ) {
				notices.success( __( 'Test alert sent', TEXT_DOMAIN ) );
			} else {
				notices.error( __( 'Test alert failed', TEXT_DOMAIN ), __( 'See the result under the button.', TEXT_DOMAIN ) );
			}
		} catch ( error ) {
			notices.error( __( 'Test alert failed', TEXT_DOMAIN ), error.message );
		} finally {
			setTesting( false );
		}
	};

	const savedChannels = ( saved.alerts && saved.alerts.channels ) || {};
	const testBlocked = dirty || ( ! savedChannels.email && ! savedChannels.slack );

	return (
		<SettingsLayout preview={ <SheetPreview page="alerts" /> }>
			<PageHeader
				title={ __( 'Alerts', TEXT_DOMAIN ) }
				description={ __( 'Get a message when a best seller runs out or sales drop.', TEXT_DOMAIN ) }
			/>
			<Card description={ __( 'Checked hourly. Each problem is sent once a day.', TEXT_DOMAIN ) }>
				<SwitchRow id="alerts.enabled" label={ __( 'Send me alerts', TEXT_DOMAIN ) } checked={ v( 'alerts.enabled' ) } onChange={ set( 'alerts.enabled' ) } />
				{ v( 'alerts.enabled' ) && ! v( 'enabled' ) && <Notice>{ __( 'Alerts only work while Sales Analytics is on.', TEXT_DOMAIN ) }</Notice> }
			</Card>

			<Card title={ __( 'Where to send them', TEXT_DOMAIN ) }>
				<SwitchRow id="alerts.channels.email" label={ __( 'Send alerts by email', TEXT_DOMAIN ) } checked={ v( 'alerts.channels.email' ) } onChange={ set( 'alerts.channels.email' ) } />
				{ v( 'alerts.channels.email' ) && (
					<SettingRow id="alerts.recipients" label={ __( 'Send emails to', TEXT_DOMAIN ) } help={ __( 'Separate with commas. Empty = daily summary recipients.', TEXT_DOMAIN ) }>
						<TextInput id="alerts.recipients" value={ v( 'alerts.recipients' ) } placeholder={ v( 'email.recipients' ) || meta.admin_email } onChange={ set( 'alerts.recipients' ) } />
					</SettingRow>
				) }
				<SwitchRow id="alerts.channels.slack" label={ __( 'Send alerts to Slack', TEXT_DOMAIN ) } help={ __( 'Posts to a Slack channel.', TEXT_DOMAIN ) } checked={ v( 'alerts.channels.slack' ) } onChange={ set( 'alerts.channels.slack' ) } />
				{ v( 'alerts.channels.slack' ) && (
					<SettingRow id="alerts.slack" label={ __( 'Slack link', TEXT_DOMAIN ) } help={ __( 'Create one in Slack: Apps → Incoming Webhooks.', TEXT_DOMAIN ) } stacked htmlFor="ssgsw-an-hook">
						{ hook.set && ! replacingHook ? (
							<div className="ssgsw-ui-keyrow">
								<span className="ssgsw-ui-keysaved">
									<Icon name="lock" size={ 14 } />
									{ hook.last4 ? sprintf( /* translators: %s: last four characters */ __( 'Link saved (ends in %s)', TEXT_DOMAIN ), hook.last4 ) : __( 'Link saved', TEXT_DOMAIN ) }
								</span>
								<Button onClick={ () => setReplacingHook( true ) } disabled={ hookBusy }>{ __( 'Replace', TEXT_DOMAIN ) }</Button>
								<Button variant="danger" onClick={ deleteHook } disabled={ hookBusy }>{ __( 'Remove', TEXT_DOMAIN ) }</Button>
							</div>
						) : (
							<div className="ssgsw-ui-keyrow">
								<input id="ssgsw-an-hook" type="password" autoComplete="off" className="ssgsw-ui-input" aria-label={ __( 'Slack link', TEXT_DOMAIN ) } placeholder="https://hooks.slack.com/services/…" value={ hookInput } onChange={ ( e ) => setHookInput( e.target.value ) } />
								<Button variant="primary" onClick={ submitHook } disabled={ hookBusy || ! hookInput.trim() }>{ hookBusy ? __( 'Saving…', TEXT_DOMAIN ) : __( 'Save link', TEXT_DOMAIN ) }</Button>
								{ replacingHook && <Button onClick={ () => { setReplacingHook( false ); setHookInput( '' ); } }>{ __( 'Cancel', TEXT_DOMAIN ) }</Button> }
							</div>
						) }
					</SettingRow>
				) }
			</Card>

			<Card title={ __( 'What to tell me about', TEXT_DOMAIN ) }>
				<SwitchRow id="alerts.rules.stockout" label={ __( 'A product that sells well runs out of stock', TEXT_DOMAIN ) } checked={ v( 'alerts.rules.stockout' ) } onChange={ set( 'alerts.rules.stockout' ) } />
				<SwitchRow id="alerts.rules.at_risk" label={ __( 'A product will run out before a reorder arrives', TEXT_DOMAIN ) } help={ __( 'Uses your delivery days and extra days from Stock rules.', TEXT_DOMAIN ) } checked={ v( 'alerts.rules.at_risk' ) } onChange={ set( 'alerts.rules.at_risk' ) } />
				<SwitchRow id="alerts.rules.refund_spike" label={ __( 'Refunds suddenly go up', TEXT_DOMAIN ) } checked={ v( 'alerts.rules.refund_spike' ) } onChange={ set( 'alerts.rules.refund_spike' ) } />
				<SettingRow id="alerts.rules.sales_drop_pct" label={ __( 'Tell me when weekly sales drop by', TEXT_DOMAIN ) } help={ __( 'Compares the last 7 days with the 7 days before. 0 = never.', TEXT_DOMAIN ) }>
					<NumberInput id="alerts.rules.sales_drop_pct" value={ v( 'alerts.rules.sales_drop_pct' ) } onChange={ set( 'alerts.rules.sales_drop_pct' ) } min={ 0 } max={ 100 } suffix="%" />
				</SettingRow>
			</Card>

			<Card title={ __( 'Quiet time', TEXT_DOMAIN ) }>
				<SwitchRow id="alerts.quiet_hours" label={ __( 'Don’t send alerts at night', TEXT_DOMAIN ) } help={ __( 'Alerts wait until the quiet time ends. Uses your store time.', TEXT_DOMAIN ) } checked={ !! quiet } onChange={ ( on ) => set( 'alerts.quiet_hours' )( on ? '22:00-07:00' : 'none' ) } />
				{ quiet && (
					<SettingRow id="alerts.quiet_range" label={ __( 'Don’t send alerts between', TEXT_DOMAIN ) }>
						<span className="ssgsw-ui-timepair">
							<input type="time" aria-label={ __( 'From', TEXT_DOMAIN ) } className="ssgsw-ui-input" value={ quiet.from } onChange={ ( e ) => e.target.value && set( 'alerts.quiet_hours' )( `${ e.target.value }-${ quiet.to }` ) } />
							<span>{ __( 'and', TEXT_DOMAIN ) }</span>
							<input type="time" aria-label={ __( 'Until', TEXT_DOMAIN ) } className="ssgsw-ui-input" value={ quiet.to } onChange={ ( e ) => e.target.value && set( 'alerts.quiet_hours' )( `${ quiet.from }-${ e.target.value }` ) } />
						</span>
					</SettingRow>
				) }
			</Card>

			<Card title={ __( 'Try it', TEXT_DOMAIN ) }>
				<div className="ssgsw-ui-testrow" id="ssgsw-row-alerts.test">
					<Button onClick={ runTest } disabled={ testing || testBlocked }>{ testing ? __( 'Sending…', TEXT_DOMAIN ) : __( 'Send a test alert', TEXT_DOMAIN ) }</Button>
					{ dirty && <span className="ssgsw-ui-muted">{ __( 'Save your changes first. The test uses your saved settings.', TEXT_DOMAIN ) }</span> }
					{ ! dirty && ! savedChannels.email && ! savedChannels.slack && <span className="ssgsw-ui-muted">{ __( 'Turn on email or Slack and save to send a test.', TEXT_DOMAIN ) }</span> }
					{ testResult && testResult.channels && Object.keys( testResult.channels ).map( ( ch ) => (
						<Badge key={ ch } tone={ testResult.channels[ ch ].ok ? 'success' : 'danger' }>{ ch === 'slack' ? 'Slack' : __( 'Email', TEXT_DOMAIN ) }: { testResult.channels[ ch ].message }</Badge>
					) ) }
				</div>
				<h3 className="ssgsw-ui-subtitle">{ __( 'Recent alerts', TEXT_DOMAIN ) }</h3>
				{ logError && <p className="ssgsw-ui-muted">{ logError }</p> }
				{ ! logError && ! log && <p className="ssgsw-ui-muted">{ __( 'Loading…', TEXT_DOMAIN ) }</p> }
				{ log && ( ! log.log || ! log.log.length ) && <p className="ssgsw-ui-muted">{ __( 'No alerts sent yet.', TEXT_DOMAIN ) }</p> }
				{ log && log.log && log.log.length > 0 && <ul className="ssgsw-ui-log">{ log.log.map( ( entry, i ) => <AlertLogItem key={ `${ entry.time }-${ i }` } entry={ entry } /> ) }</ul> }
				{ log && log.next_run && <p className="ssgsw-ui-muted">{ sprintf( __( 'Next check: %s (store time).', TEXT_DOMAIN ), log.next_run ) }</p> }
			</Card>
		</SettingsLayout>
	);
}
