import { __ } from '@wordpress/i18n';
import { useAnalyticsSettings } from '../SettingsStore';
import { Card, HelpTip, NumberInput, PageHeader, SettingRow, SettingsLayout } from '../controls';
import SheetPreview from '../preview/SheetPreview';

const TEXT_DOMAIN = 'stock-sync-with-google-sheet-for-woocommerce';

export default function StockRules() {
	const { v, set } = useAnalyticsSettings();
	return (
		<SettingsLayout preview={ <SheetPreview page="stock" /> }>
			<PageHeader
				title={ __( 'Low stock and reorder rules', TEXT_DOMAIN ) }
				description={ __( 'Set when a product counts as low, slow or overstocked.', TEXT_DOMAIN ) }
			/>
			<Card
				title={ <>{ __( 'When to reorder', TEXT_DOMAIN ) } <HelpTip>{ __( 'Example: a product sells 2 a day, your supplier needs 7 days and you keep 3 extra days. You should reorder when stock drops to 2 × (7 + 3) = 20 units.', TEXT_DOMAIN ) }</HelpTip></> }
				description={ __( 'The preview shows this with a sample product.', TEXT_DOMAIN ) }
			>
				<SettingRow id="stock.low_stock_threshold" label={ __( 'Low stock below', TEXT_DOMAIN ) } help={ __( 'A product with fewer units than this is marked “Low stock”.', TEXT_DOMAIN ) }>
					<NumberInput id="stock.low_stock_threshold" value={ v( 'stock.low_stock_threshold' ) } onChange={ set( 'stock.low_stock_threshold' ) } min={ 0 } suffix={ __( 'units', TEXT_DOMAIN ) } />
				</SettingRow>
				<SettingRow id="stock.lead_time" label={ __( 'Days your supplier needs to deliver', TEXT_DOMAIN ) } help={ __( 'How long a reorder takes to arrive.', TEXT_DOMAIN ) }>
					<NumberInput id="stock.lead_time" value={ v( 'stock.lead_time' ) } onChange={ set( 'stock.lead_time' ) } min={ 0 } max={ 365 } suffix={ __( 'days', TEXT_DOMAIN ) } />
				</SettingRow>
				<SettingRow id="stock.safety_days" label={ __( 'Extra days of stock to keep', TEXT_DOMAIN ) } help={ __( 'A safety buffer on top of the delivery time.', TEXT_DOMAIN ) }>
					<NumberInput id="stock.safety_days" value={ v( 'stock.safety_days' ) } onChange={ set( 'stock.safety_days' ) } min={ 0 } max={ 365 } suffix={ __( 'days', TEXT_DOMAIN ) } />
				</SettingRow>
			</Card>
			<Card title={ __( 'Slow and extra stock', TEXT_DOMAIN ) }>
				<SettingRow id="stock.dead_stock_days" label={ __( 'A product is “not selling” after', TEXT_DOMAIN ) } help={ __( 'Days in a row without a single sale.', TEXT_DOMAIN ) }>
					<NumberInput id="stock.dead_stock_days" value={ v( 'stock.dead_stock_days' ) } onChange={ set( 'stock.dead_stock_days' ) } min={ 7 } max={ 730 } suffix={ __( 'days', TEXT_DOMAIN ) } />
				</SettingRow>
				<SettingRow id="stock.overstock_days" label={ __( 'Too much stock when it lasts longer than', TEXT_DOMAIN ) } help={ __( 'Days your stock would last at the current pace.', TEXT_DOMAIN ) }>
					<NumberInput id="stock.overstock_days" value={ v( 'stock.overstock_days' ) } onChange={ set( 'stock.overstock_days' ) } min={ 14 } max={ 1095 } suffix={ __( 'days', TEXT_DOMAIN ) } />
				</SettingRow>
			</Card>
		</SettingsLayout>
	);
}
