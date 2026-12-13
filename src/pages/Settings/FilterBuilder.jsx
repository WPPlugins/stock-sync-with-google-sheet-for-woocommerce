import { __ } from '@wordpress/i18n';
import { getProductCategories, getProductStatuses, getProductTypes } from '../../Helpers';
import useProGate from '../../hooks/useProGate';
import HelpTooltip from '../../components/HelpTooltip';

const TEXT_DOMAIN = 'stock-sync-with-google-sheet-for-woocommerce';

const FIELDS = [
	{ value: 'post_status', label: __( 'Status (Product)', TEXT_DOMAIN ) },
	{ value: 'category', label: __( 'Category', TEXT_DOMAIN ) },
	{ value: 'post_type', label: __( 'Product Type', TEXT_DOMAIN ) },
	{ value: 'product_name', label: __( 'Product Name', TEXT_DOMAIN ) },
];

// Same defaults as the legacy onFieldChange() when the field of a row changes.
const defaultValueFor = ( field ) => {
	if ( field === 'post_status' ) {
		return 'publish';
	}
	if ( field === 'category' ) {
		return Object.keys( getProductCategories() )[ 0 ] ?? null;
	}
	if ( field === 'post_type' ) {
		return Object.keys( getProductTypes() )[ 0 ] ?? null;
	}
	return null;
};

const valueOptions = ( field ) => {
	if ( field === 'post_status' ) {
		return getProductStatuses().map( ( status ) => ( { value: status, label: status } ) );
	}
	const source = field === 'category' ? getProductCategories() : getProductTypes();
	return Object.entries( source ).map( ( [ value, label ] ) => ( { value, label } ) );
};

/**
 * Product filter rows (Field / Operator / Value), saved as all_product_filter_info.
 *
 * @param {Object}   props
 * @param {Array}    props.filters  Filter rows.
 * @param {Function} props.onChange Receives the new rows.
 */
const FilterBuilder = ( { filters, onChange } ) => {
	const { isPro, showLockedMessage } = useProGate();
	const locked = ! isPro;

	const updateRow = ( index, changes ) => onChange( filters.map( ( row, i ) => ( i === index ? { ...row, ...changes } : row ) ) );

	return (
		<div className={ `form-group ssgsw-filter-builder${ locked ? ' ssgsw-promo' : '' }` } onClickCapture={ ( event ) => {
			if ( locked ) {
				event.preventDefault();
				event.stopPropagation();
				showLockedMessage();
			}
		} }>
			<div className="filter-container">
				<div className="ssgsw_filter_wrap">
					<div className="filter-row1" aria-hidden="true">
						<div className="filter-group_ssgsw">
							<p>
								{ __( 'Field Name', TEXT_DOMAIN ) } <HelpTooltip position="top" text={ __( 'Choose the fields you want to filter by.', TEXT_DOMAIN ) } />
							</p>
						</div>
						<div className="filter-group_ssgsw">
							<p>{ __( 'Operator', TEXT_DOMAIN ) }</p>
						</div>
						<div className="filter-group_ssgsw">
							<p>
								{ __( 'Value', TEXT_DOMAIN ) }{ ' ' }
								<HelpTooltip position="top" text={ __( 'Select the specific value for the chosen field to filter products accordingly.', TEXT_DOMAIN ) } />
							</p>
						</div>
					</div>

					{ filters.map( ( filter, index ) => (
						<div className="filter-row" key={ index }>
							<label className="ssgsw-filter-cell">
								<span className="ssgsw-filter-cell__label">{ __( 'Field Name', TEXT_DOMAIN ) }</span>
								<select
									className={ `filter-select${ locked ? ' ssgsw_disabled-select' : '' }` }
									value={ filter.field }
									disabled={ locked }
									onChange={ ( event ) => updateRow( index, { field: event.target.value, value: defaultValueFor( event.target.value ) } ) }
								>
									{ FIELDS.map( ( field ) => (
										<option key={ field.value } value={ field.value }>
											{ field.label }
										</option>
									) ) }
								</select>
							</label>

							<label className="ssgsw-filter-cell">
								<span className="ssgsw-filter-cell__label">{ __( 'Operator', TEXT_DOMAIN ) }</span>
								<select
									className={ `filter-select${ locked ? ' ssgsw_disabled-select' : '' }` }
									value={ filter.operator }
									disabled={ locked }
									onChange={ ( event ) => updateRow( index, { operator: event.target.value } ) }
								>
									<option value="equals">{ __( 'equal to', TEXT_DOMAIN ) }</option>
									<option value="not_equals">{ __( 'not equal to', TEXT_DOMAIN ) }</option>
								</select>
							</label>

							<label className="ssgsw-filter-cell">
								<span className="ssgsw-filter-cell__label">{ __( 'Value', TEXT_DOMAIN ) }</span>
								{ filter.field === 'product_name' ? (
									<input
										type="text"
										className="filter-input"
										value={ filter.value ?? '' }
										disabled={ locked }
										onChange={ ( event ) => updateRow( index, { value: event.target.value } ) }
									/>
								) : (
									<select
										className={ `filter-select${ locked ? ' ssgsw_disabled-select' : '' }` }
										value={ filter.value ?? '' }
										disabled={ locked }
										onChange={ ( event ) => updateRow( index, { value: event.target.value } ) }
									>
										{ valueOptions( filter.field ).map( ( option ) => (
											<option key={ option.value } value={ option.value }>
												{ option.label }
											</option>
										) ) }
									</select>
								) }
							</label>

							{ filters.length > 1 && (
								<button
									type="button"
									className="remove-btn dashicons dashicons-trash"
									disabled={ locked }
									aria-label={ __( 'Remove filter', TEXT_DOMAIN ) }
									onClick={ () => onChange( filters.filter( ( row, i ) => i !== index ) ) }
								></button>
							) }
						</div>
					) ) }

					<button
						type="button"
						className="filter-btn ssgsw_add_filter_button"
						disabled={ locked }
						onClick={ () => onChange( [ ...filters, { field: 'post_status', operator: 'equals', value: 'Published' } ] ) }
					>
						<span aria-hidden="true">&#43;</span>
						<span>{ __( 'Add New Filter', TEXT_DOMAIN ) }</span>
					</button>
				</div>
			</div>
		</div>
	);
};

export default FilterBuilder;
