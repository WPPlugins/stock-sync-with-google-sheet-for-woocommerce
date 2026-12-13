import { __ } from '@wordpress/i18n';
import { useAnalyticsSettings } from '../SettingsStore';
import { Card, ChipGroup, Notice, NumberInput, PageHeader, SettingRow, SettingsLayout } from '../controls';
import SheetPreview from '../preview/SheetPreview';

const TEXT_DOMAIN = 'stock-sync-with-google-sheet-for-woocommerce';

export default function Orders() {
	const { v, set, meta } = useAnalyticsSettings();
	const statuses = v( 'data.statuses' ) || [];

	return (
		<SettingsLayout preview={ <SheetPreview page="orders" /> }>
			<PageHeader
				title={ __( 'Which orders count', TEXT_DOMAIN ) }
				description={ __( 'Choose which orders are counted as sales in all your reports.', TEXT_DOMAIN ) }
			/>
			<Card title={ __( 'Orders counted as sales', TEXT_DOMAIN ) }>
				<ChipGroup
					legend={ __( 'Count an order as a sale when it is', TEXT_DOMAIN ) }
					options={ meta.statuses.map( ( s ) => ( { value: s.value, label: s.label } ) ) }
					value={ statuses }
					onChange={ ( value, on ) => set( 'data.statuses' )( on ? [ ...statuses, value ] : statuses.filter( ( s ) => s !== value ) ) }
				/>
				{ statuses.length === 0 && <Notice tone="warning">{ __( 'Choose at least one, otherwise Completed and Processing orders are used.', TEXT_DOMAIN ) }</Notice> }
			</Card>
			<Card title={ __( 'Stock history', TEXT_DOMAIN ) }>
				<SettingRow id="data.snapshot_retention" label={ __( 'Keep daily stock records for', TEXT_DOMAIN ) } help={ __( 'Saved nightly so past “days of stock left” stay accurate. 30 to 1825 days.', TEXT_DOMAIN ) }>
					<NumberInput id="data.snapshot_retention" value={ v( 'data.snapshot_retention' ) } onChange={ set( 'data.snapshot_retention' ) } min={ 30 } max={ 1825 } suffix={ __( 'days', TEXT_DOMAIN ) } />
				</SettingRow>
			</Card>
		</SettingsLayout>
	);
}

