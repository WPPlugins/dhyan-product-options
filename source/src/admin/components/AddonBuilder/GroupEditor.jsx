import { useEffect, useMemo, useState } from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';
import { applyFilters } from '@wordpress/hooks';
import { __, _n, sprintf } from '@wordpress/i18n';
import {
	Button,
	ComboboxControl,
	DropdownMenu,
	MenuGroup,
	MenuItem,
	Notice,
	SelectControl,
	Spinner,
	TextControl,
	ToggleControl,
} from '@wordpress/components';
import ConditionBuilder from './ConditionBuilder';
import ValidationRulesBuilder from './ValidationRulesBuilder';
import FileUploadSettings from './FileUploadSettings';
import DateFieldSettings from './DateFieldSettings';
import CustomPriceSettings from './CustomPriceSettings';
import OptionSwatchEditor from './OptionSwatchEditor';
import AdminShell from '../ui/AdminShell';
import PageHeader from '../ui/PageHeader';
import FormField from '../ui/FormField';
import FormSection from '../ui/FormSection';
import Toast from '../ui/Toast';
import ConfirmDialog from '../ui/ConfirmDialog';
import { DEFAULT_GROUP_PRIORITY, MAX_GROUP_PRIORITY, parsePriorityInput } from '../../utils/groupOrder';
import { pricingTypeHelp, pricingTypeOptions } from '../../utils/pricingTypes';
import { isPriceTypeSupported, unsupportedGroupSettings } from '../../utils/supported';
import { ADMIN_HOOKS, ExtensionItems } from '../../extensionPoints';
import { changeScope, pickTarget, scopeOptions, targetIds } from '../../utils/groupAssignment';
import { visibilityHint } from '../ui/ProHint';

const usesOptionPricing = ( type ) => [ 'radio', 'dropdown', 'checkbox_group', 'image_select' ].includes( type );

const usesCustomerPricing = ( type ) => type === 'custom_price';
// Only these storefront fields print a placeholder (src/frontend/components/fields).
const usesPlaceholder = ( type ) => [ 'text', 'textarea', 'custom_price' ].includes( type );


const QUANTITY_MODE_OPTIONS = [
	{ label: __( 'Per product quantity', 'dhyan-product-options' ), value: 'per_quantity' },
	{ label: __( 'Flat fee (once per line item)', 'dhyan-product-options' ), value: 'flat' },
];

const DEFAULT_FIELD_TYPE_OPTIONS = [
	{ label: __( 'Checkbox (toggle)', 'dhyan-product-options' ), value: 'checkbox' },
	{ label: __( 'Checkboxes (multiple)', 'dhyan-product-options' ), value: 'checkbox_group' },
	{ label: __( 'Radio', 'dhyan-product-options' ), value: 'radio' },
	{ label: __( 'Dropdown', 'dhyan-product-options' ), value: 'dropdown' },
	{ label: __( 'Text', 'dhyan-product-options' ), value: 'text' },
	{ label: __( 'Textarea', 'dhyan-product-options' ), value: 'textarea' },
	{ label: __( 'File upload', 'dhyan-product-options' ), value: 'file' },
];

const getFieldPricingType = ( field ) => field.pricing?.[ 0 ]?.pricing_type || 'fixed';

const getFieldQuantityMode = ( field ) => field.pricing?.[ 0 ]?.quantity_mode || 'per_quantity';

const buildDefaultPricing = ( price = 0, pricingType = 'fixed', quantityMode = 'per_quantity' ) => [
	{
		option_value: null,
		pricing_type: pricingType,
		quantity_mode: quantityMode,
		price: parseFloat( price ) || 0,
		formula: '',
		min_quantity: 1,
		max_quantity: null,
	},
];

const syncOptionPricing = ( options, existingPricing = [] ) => {
	const pricingType = existingPricing[ 0 ]?.pricing_type || 'fixed';
	const quantityMode = existingPricing[ 0 ]?.quantity_mode || 'per_quantity';
	const fallback = existingPricing.find(
		( row ) => row.option_value == null || row.option_value === ''
	)?.price ?? 0;

	return options
		.filter( ( option ) => option.value )
		.map( ( option ) => {
			const existing = existingPricing.find( ( row ) => row.option_value === option.value );

			return {
				option_value: option.value,
				pricing_type: existing?.pricing_type ?? pricingType,
				quantity_mode: existing?.quantity_mode ?? quantityMode,
				price: existing?.price ?? fallback,
				formula: existing?.formula ?? '',
				min_quantity: existing?.min_quantity ?? 1,
				max_quantity: existing?.max_quantity ?? null,
			};
		} );
};

/**
 * Tabs inside an expanded field row. Hand-rolled rather than `TabPanel` so the
 * tab strip can sit flush with the row's border and so arrow-key behaviour is
 * the WAI-ARIA one: Left/Right move, Home/End jump, only the active tab is in
 * the tab order.
 */
const FieldTabs = ( { idBase, tabs, children } ) => {
	const [ selected, setSelected ] = useState( tabs[ 0 ]?.name );
	const current = tabs.some( ( tab ) => tab.name === selected )
		? selected
		: tabs[ 0 ]?.name;

	const onKeyDown = ( event ) => {
		const index = tabs.findIndex( ( tab ) => tab.name === current );
		const last = tabs.length - 1;
		const next = {
			ArrowRight: index === last ? 0 : index + 1,
			ArrowLeft: index === 0 ? last : index - 1,
			Home: 0,
			End: last,
		}[ event.key ];

		if ( next === undefined ) {
			return;
		}

		event.preventDefault();
		setSelected( tabs[ next ].name );
		document.getElementById( `${ idBase }-tab-${ tabs[ next ].name }` )?.focus();
	};

	return (
		<div className="saue-field-tabs">
			<div className="saue-field-tabs__list" role="tablist" onKeyDown={ onKeyDown }>
				{ tabs.map( ( tab ) => (
					<button
						key={ tab.name }
						type="button"
						role="tab"
						id={ `${ idBase }-tab-${ tab.name }` }
						aria-selected={ current === tab.name }
						aria-controls={ `${ idBase }-panel` }
						tabIndex={ current === tab.name ? 0 : -1 }
						className={ `saue-field-tabs__tab${ current === tab.name ? ' is-active' : '' }` }
						onClick={ () => setSelected( tab.name ) }
					>
						{ tab.title }
					</button>
				) ) }
			</div>
			<div
				className="saue-field-tabs__panel"
				role="tabpanel"
				id={ `${ idBase }-panel` }
				aria-labelledby={ `${ idBase }-tab-${ current }` }
				tabIndex={ -1 }
			>
				{ children( { name: current } ) }
			</div>
		</div>
	);
};

const FieldEditor = ( {
	field,
	index,
	fieldCount,
	onChange,
	onRemove,
	onDuplicate,
	onMoveUp,
	onMoveDown,
	fieldTypeOptions,
	allFields,
	dragHandleProps,
	isOpen,
	onToggle,
} ) => {
	const updateField = ( key, value ) => {
		onChange( index, { ...field, [ key ]: value } );
	};

	const updatePricing = ( price ) => {
		onChange( index, {
			...field,
			pricing: buildDefaultPricing( price, getFieldPricingType( field ), getFieldQuantityMode( field ) ),
		} );
	};

	const updatePricingType = ( pricingType ) => {
		if ( usesOptionPricing( field.type ) ) {
			onChange( index, {
				...field,
				pricing: syncOptionPricing( field.options || [], field.pricing || [] ).map( ( row ) => ( {
					...row,
					pricing_type: pricingType,
				} ) ),
			} );
			return;
		}

		const price = field.pricing?.[ 0 ]?.price ?? 0;

		onChange( index, {
			...field,
			pricing: buildDefaultPricing( price, pricingType, getFieldQuantityMode( field ) ),
		} );
	};

	const updateQuantityMode = ( quantityMode ) => {
		if ( usesOptionPricing( field.type ) ) {
			onChange( index, {
				...field,
				pricing: syncOptionPricing( field.options || [], field.pricing || [] ).map( ( row ) => ( {
					...row,
					quantity_mode: quantityMode,
				} ) ),
			} );
			return;
		}

		const price = field.pricing?.[ 0 ]?.price ?? 0;

		onChange( index, {
			...field,
			pricing: buildDefaultPricing( price, getFieldPricingType( field ), quantityMode ),
		} );
	};

	const updateFieldType = ( type ) => {
		if ( usesOptionPricing( type ) ) {
			const defaultOptions = type === 'image_select'
				? [
					{ label: __( 'Option A', 'dhyan-product-options' ), value: 'option_a', image_id: null, image_url: '', color: undefined },
					{ label: __( 'Option B', 'dhyan-product-options' ), value: 'option_b', image_id: null, image_url: '', color: undefined },
				]
				: [
					{ label: __( 'Small', 'dhyan-product-options' ), value: 'small' },
					{ label: __( 'Large', 'dhyan-product-options' ), value: 'large' },
				];

			const options = field.options?.length
				? field.options.map( ( option ) => (
					type === 'image_select'
						? {
							...option,
							image_id: option.image_id ?? null,
							image_url: option.image_url ?? '',
							color: option.color || undefined,
						}
						: option
				) )
				: defaultOptions;

			onChange( index, {
				...field,
				type,
				options,
				pricing: syncOptionPricing( options, field.pricing ),
			} );
			return;
		}

		const price = field.pricing?.[ 0 ]?.price ?? 0;

		if ( type === 'file' ) {
			onChange( index, {
				...field,
				type,
				options: [],
				settings: {
					...( field.settings || {} ),
					upload: {
						max_size_mb: 5,
						allowed_preset: 'images_documents',
						extensions: [],
						...( field.settings?.upload || {} ),
					},
				},
				pricing: buildDefaultPricing( price ),
			} );
			return;
		}

		if ( type === 'date' ) {
			onChange( index, {
				...field,
				type,
				options: [],
				settings: {
					...( field.settings || {} ),
					date: {
						min_date: '',
						max_date: '',
						...( field.settings?.date || {} ),
					},
				},
				pricing: buildDefaultPricing( price ),
			} );
			return;
		}

		if ( type === 'custom_price' ) {
			onChange( index, {
				...field,
				type,
				options: [],
				settings: {
					...( field.settings || {} ),
					custom_price: {
						min_price: '',
						max_price: '',
						...( field.settings?.custom_price || {} ),
					},
				},
				pricing: buildDefaultPricing( 0, 'fixed', getFieldQuantityMode( field ) ),
			} );
			return;
		}

		onChange( index, {
			...field,
			type,
			options: [],
			pricing: buildDefaultPricing( price ),
		} );
	};

	const updateOptions = ( options ) => {
		onChange( index, {
			...field,
			options,
			pricing: syncOptionPricing( options, field.pricing ),
		} );
	};

	const updateOption = ( optionIndex, key, value ) => {
		const options = [ ...( field.options || [] ) ];
		options[ optionIndex ] = { ...options[ optionIndex ], [ key ]: value };

		if ( key === 'value' ) {
			const previousValue = field.options?.[ optionIndex ]?.value;
			const pricing = ( field.pricing || [] ).map( ( row ) => (
				row.option_value === previousValue
					? { ...row, option_value: value }
					: row
			) );

			onChange( index, {
				...field,
				options,
				pricing: syncOptionPricing( options, pricing ),
			} );
			return;
		}

		if ( key === 'price' ) {
			const optionValue = options[ optionIndex ].value;
			const pricingType = getFieldPricingType( field );
			const pricing = syncOptionPricing( options, field.pricing ).map( ( row ) => (
				row.option_value === optionValue
					? { ...row, price: parseFloat( value ) || 0, pricing_type: pricingType }
					: row
			) );
			onChange( index, { ...field, options, pricing } );
			return;
		}

		updateOptions( options );
	};

	const addOption = () => {
		const nextOption = field.type === 'image_select'
			? { label: __( 'New Option', 'dhyan-product-options' ), value: `option_${ Date.now() }`, image_id: null, image_url: '', color: undefined }
			: { label: __( 'New Option', 'dhyan-product-options' ), value: `option_${ Date.now() }` };

		const options = [
			...( field.options || [] ),
			nextOption,
		];
		updateOptions( options );
	};

	const updateOptionSwatch = ( optionIndex, swatchData ) => {
		const options = [ ...( field.options || [] ) ];
		const next = { ...options[ optionIndex ], ...swatchData };

		if ( Object.prototype.hasOwnProperty.call( swatchData, 'color' ) && swatchData.color === undefined ) {
			delete next.color;
		}

		options[ optionIndex ] = next;
		updateOptions( options );
	};

	const removeOption = ( optionIndex ) => {
		updateOptions( ( field.options || [] ).filter( ( _, i ) => i !== optionIndex ) );
	};

	const getOptionPrice = ( optionValue ) => {
		const rule = ( field.pricing || [] ).find( ( row ) => row.option_value === optionValue );

		if ( rule ) {
			return rule.price ?? 0;
		}

		const fallback = ( field.pricing || [] ).find(
			( row ) => row.option_value == null || row.option_value === ''
		);

		return fallback?.price ?? 0;
	};

	const siblingFields = ( allFields || [] ).filter(
		( item ) => item.id && item.id !== field.id
	);

	const typeLabel = ( fieldTypeOptions.find( ( option ) => option.value === field.type )?.label )
		|| field.type;

	const priceSummary = () => {
		if ( usesCustomerPricing( field.type ) ) {
			return __( 'Customer-entered price', 'dhyan-product-options' );
		}

		if ( usesOptionPricing( field.type ) ) {
			const count = ( field.options || [] ).length;
			/* translators: %d: number of options. */
			return sprintf( _n( '%d option', '%d options', count, 'dhyan-product-options' ), count );
		}

		const type = getFieldPricingType( field );
		const extensionLabel = applyFilters( ADMIN_HOOKS.priceSummary, null, { pricingType: type, field } );

		if ( extensionLabel ) {
			return extensionLabel;
		}

		if ( type === 'percentage' ) {
			return __( 'Percentage price', 'dhyan-product-options' );
		}

		return Number( field.pricing?.[ 0 ]?.price ) ? __( 'Fixed price', 'dhyan-product-options' ) : __( 'No charge', 'dhyan-product-options' );
	};

	// An extension's price type (Pro: formula) brings its own amount editor.
	const PriceEditor = applyFilters( ADMIN_HOOKS.priceEditor, null, {
		pricingType: getFieldPricingType( field ),
		field,
	} );

	// Validation, upload limits and date limits only exist for some field types,
	// so the Rules tab is hidden when none of them would render anything.
	const hasRules = [ 'text', 'textarea', 'file', 'date' ].includes( field.type );

	const tabs = useMemo( () => [
		{ name: 'basics', title: __( 'Basics', 'dhyan-product-options' ) },
		{ name: 'pricing', title: __( 'Pricing', 'dhyan-product-options' ) },
		...( hasRules ? [ { name: 'rules', title: __( 'Rules', 'dhyan-product-options' ) } ] : [] ),
		{ name: 'conditions', title: __( 'Conditions', 'dhyan-product-options' ) },
	], [ hasRules ] );

	/* translators: %d: field position in the group. */
	const fieldTitle = field.label || sprintf( __( 'Field %d', 'dhyan-product-options' ), index + 1 );

	return (
		<div className={ `saue-field-card${ isOpen ? ' is-open' : '' }` }>
			<div className="saue-field-card__head">
				<button
					type="button"
					className="saue-field-card__drag"
					aria-label={ sprintf( /* translators: %s: field label */ __( 'Drag to reorder "%s"', 'dhyan-product-options' ), fieldTitle ) }
					{ ...dragHandleProps }
				>
					<span className="dashicons dashicons-menu" aria-hidden="true" />
				</button>
				<span className="saue-field-card__index" aria-hidden="true">{ index + 1 }</span>
				<button
					type="button"
					className="saue-field-card__disclosure"
					aria-expanded={ isOpen }
					onClick={ () => onToggle( index ) }
				>
					<span className="saue-field-card__title">
						{ fieldTitle }
					</span>
					<span className="saue-field-card__tags">
						<span className="saue-field-type-pill">{ typeLabel }</span>
						{ field.required && (
							<span className="saue-field-required-pill">{ __( 'Required', 'dhyan-product-options' ) }</span>
						) }
						<span className="saue-field-card__summary">{ priceSummary() }</span>
					</span>
					<span
						className="saue-field-card__chevron dashicons dashicons-arrow-down-alt2"
						aria-hidden="true"
					/>
				</button>
				<div className="saue-field-card__actions">
					<DropdownMenu
						icon="ellipsis"
						label={ sprintf( /* translators: %s: name of the add-on group or field */ __( 'More actions for "%s"', 'dhyan-product-options' ), fieldTitle ) }
						popoverProps={ { placement: 'bottom-end' } }
					>
						{ ( { onClose } ) => (
							<>
								<MenuGroup>
									<MenuItem
										icon="arrow-up-alt2"
										disabled={ index === 0 }
										onClick={ () => {
											onMoveUp( index );
											onClose();
										} }
									>
										{ __( 'Move up', 'dhyan-product-options' ) }
									</MenuItem>
									<MenuItem
										icon="arrow-down-alt2"
										disabled={ index >= fieldCount - 1 }
										onClick={ () => {
											onMoveDown( index );
											onClose();
										} }
									>
										{ __( 'Move down', 'dhyan-product-options' ) }
									</MenuItem>
									<MenuItem
										icon="admin-page"
										onClick={ () => {
											onDuplicate( index );
											onClose();
										} }
									>
										{ __( 'Duplicate', 'dhyan-product-options' ) }
									</MenuItem>
								</MenuGroup>
								<MenuGroup>
									<MenuItem
										icon="trash"
										isDestructive
										onClick={ () => {
											onRemove( index );
											onClose();
										} }
									>
										{ __( 'Remove field', 'dhyan-product-options' ) }
									</MenuItem>
								</MenuGroup>
							</>
						) }
					</DropdownMenu>
				</div>
			</div>
			{ isOpen && (
				<div className="saue-field-card__body">
					<FieldTabs idBase={ `saue-field-${ index }` } tabs={ tabs }>
						{ ( tab ) => (
							<>
								{ tab.name === 'basics' && (
									<>
										<div className="saue-form-grid saue-form-grid--2">
											<FormField>
												<TextControl
													label={ __( 'Field label', 'dhyan-product-options' ) }
													value={ field.label }
													onChange={ ( value ) => updateField( 'label', value ) }
												/>
											</FormField>
											<FormField>
												<SelectControl
													label={ __( 'Field type', 'dhyan-product-options' ) }
													value={ field.type }
													options={ fieldTypeOptions }
													onChange={ updateFieldType }
												/>
											</FormField>
										</div>

										<FormField>
											<ToggleControl
												label={ __( 'Required field', 'dhyan-product-options' ) }
												help={ __( 'Customers must complete this field before adding the product to cart.', 'dhyan-product-options' ) }
												checked={ !! field.required }
												onChange={ ( value ) => updateField( 'required', value ) }
												__nextHasNoMarginBottom
											/>
										</FormField>

										<div className="saue-form-grid saue-form-grid--2">
											<FormField
												className={ usesPlaceholder( field.type ) ? undefined : 'saue-form-grid__full' }
											>
												<TextControl
													label={ __( 'Description', 'dhyan-product-options' ) }
													help={ __( 'Shown below the field label on the product page.', 'dhyan-product-options' ) }
													value={ field.description || '' }
													onChange={ ( value ) => updateField( 'description', value ) }
												/>
											</FormField>
											{ usesPlaceholder( field.type ) && (
												<FormField>
													<TextControl
														label={ __( 'Placeholder', 'dhyan-product-options' ) }
														help={ __( 'Hint text shown inside the empty box.', 'dhyan-product-options' ) }
														value={ field.placeholder || '' }
														onChange={ ( value ) => updateField( 'placeholder', value ) }
													/>
												</FormField>
											) }
										</div>
									</>
								) }

								{ tab.name === 'pricing' && ! isPriceTypeSupported( getFieldPricingType( field ) ) && (
									<Notice status="warning" isDismissible={ false } className="saue-locked-pricing">
										{ sprintf(
											/* translators: %s: price type key, for example "formula". */
											__( 'This field uses a price type that needs Dhyan Product Options Pro ("%s"). Its prices are kept as saved, and shoppers do not see this group until Dhyan Product Options Pro is active again.', 'dhyan-product-options' ),
											getFieldPricingType( field )
										) }
									</Notice>
								) }

								{ tab.name === 'pricing' && isPriceTypeSupported( getFieldPricingType( field ) ) && (
									<>
										<CustomPriceSettings
											field={ field }
											onChange={ ( nextField ) => onChange( index, nextField ) }
										/>

										<div className="saue-form-grid saue-form-grid--2">
											{ ! usesCustomerPricing( field.type ) && (
												<FormField>
													<SelectControl
														label={ __( 'Price type', 'dhyan-product-options' ) }
														value={ getFieldPricingType( field ) }
														options={ pricingTypeOptions( getFieldPricingType( field ), field ) }
														onChange={ updatePricingType }
														help={ pricingTypeHelp( getFieldPricingType( field ), field ) }
													/>
												</FormField>
											) }
											<FormField>
												<SelectControl
													label={ __( 'Quantity pricing', 'dhyan-product-options' ) }
													help={ __( 'Flat fee is charged once per cart line, regardless of product quantity.', 'dhyan-product-options' ) }
													value={ getFieldQuantityMode( field ) }
													options={ QUANTITY_MODE_OPTIONS }
													onChange={ updateQuantityMode }
												/>
											</FormField>
										</div>

										{ usesOptionPricing( field.type ) ? (
											<div>
												<p className="mb-3 text-sm font-semibold text-foreground">
													{ __( 'Options & prices', 'dhyan-product-options' ) }
													{ getFieldPricingType( field ) === 'percentage' && (
														<span className="ml-2 font-normal text-muted">{ __( '(values are % of product price)', 'dhyan-product-options' ) }</span>
													) }
												</p>
												<div className={ `saue-options-table${ field.type === 'image_select' ? ' saue-options-table--with-images' : '' }` }>
													<div className="saue-options-table__head">
														<span>{ __( 'Label', 'dhyan-product-options' ) }</span>
														<span>{ __( 'Value', 'dhyan-product-options' ) }</span>
														{ field.type === 'image_select' && <span>{ __( 'Swatch', 'dhyan-product-options' ) }</span> }
														<span>{ __( 'Price', 'dhyan-product-options' ) }</span>
														<span />
													</div>
													{ ( field.options || [] ).map( ( option, optionIndex ) => (
														<div key={ optionIndex } className="saue-options-table__row">
															<FormField>
																<TextControl
																	label={ __( 'Label', 'dhyan-product-options' ) }
																	hideLabelFromVision
																	value={ option.label }
																	onChange={ ( value ) => updateOption( optionIndex, 'label', value ) }
																/>
															</FormField>
															<FormField>
																<TextControl
																	label={ __( 'Value', 'dhyan-product-options' ) }
																	hideLabelFromVision
																	value={ option.value }
																	onChange={ ( value ) => updateOption( optionIndex, 'value', value ) }
																/>
															</FormField>
															{ field.type === 'image_select' && (
																<FormField>
																	<OptionSwatchEditor
																		option={ option }
																		onChange={ ( swatchData ) => updateOptionSwatch( optionIndex, swatchData ) }
																	/>
																</FormField>
															) }
															<FormField>
																<TextControl
																	label={ __( 'Price', 'dhyan-product-options' ) }
																	hideLabelFromVision
																	type="number"
																	value={ getOptionPrice( option.value ) }
																	onChange={ ( value ) => updateOption( optionIndex, 'price', value ) }
																/>
															</FormField>
															<div className="saue-options-table__actions">
																<Button
																	isDestructive
																	variant="secondary"
																	isSmall
																	onClick={ () => removeOption( optionIndex ) }
																>
																	{ __( 'Remove', 'dhyan-product-options' ) }
																</Button>
															</div>
														</div>
													) ) }
												</div>
												<div className="mt-4">
													<Button variant="secondary" onClick={ addOption }>
														{ __( 'Add option', 'dhyan-product-options' ) }
													</Button>
												</div>
											</div>
										) : usesCustomerPricing( field.type ) ? (
											<div className="max-w-prose">
												<p className="text-sm text-muted">
													{ __( 'Customers enter their own amount at checkout. Use the limits above to restrict the range.', 'dhyan-product-options' ) }
												</p>
											</div>
										) : (
											<div className="saue-pricing-panel">
												{ PriceEditor ? (
													<PriceEditor
														field={ field }
														onChange={ ( nextField ) => onChange( index, nextField ) }
														defaultRow={ buildDefaultPricing()[ 0 ] }
													/>
												) : (
													<FormField>
														<TextControl
															label={ getFieldPricingType( field ) === 'percentage' ? __( 'Price (%)', 'dhyan-product-options' ) : __( 'Fixed price', 'dhyan-product-options' ) }
															type="number"
															help={
																field.type === 'text' || field.type === 'textarea'
																	? __( 'Applied when the customer enters any text.', 'dhyan-product-options' )
																	: __( 'Applied when the checkbox is selected.', 'dhyan-product-options' )
															}
															value={ field.pricing?.[ 0 ]?.price ?? 0 }
															onChange={ updatePricing }
														/>
													</FormField>
												) }
												<div className="saue-form-grid saue-form-grid--2 mt-4">
													<FormField>
														<TextControl
															label={ __( 'Min product qty', 'dhyan-product-options' ) }
															type="number"
															min={ 1 }
															help={ __( 'Apply this add-on price only when product quantity is at least this value.', 'dhyan-product-options' ) }
															value={ String( field.pricing?.[ 0 ]?.min_quantity ?? 1 ) }
															onChange={ ( value ) => onChange( index, {
																...field,
																pricing: [ {
																	...( field.pricing?.[ 0 ] || buildDefaultPricing()[ 0 ] ),
																	min_quantity: Math.max( 1, parseInt( value, 10 ) || 1 ),
																} ],
															} ) }
														/>
													</FormField>
													<FormField>
														<TextControl
															label={ __( 'Max product qty', 'dhyan-product-options' ) }
															type="number"
															min={ 1 }
															help={ __( 'Leave empty for no maximum.', 'dhyan-product-options' ) }
															value={ field.pricing?.[ 0 ]?.max_quantity ?? '' }
															onChange={ ( value ) => onChange( index, {
																...field,
																pricing: [ {
																	...( field.pricing?.[ 0 ] || buildDefaultPricing()[ 0 ] ),
																	max_quantity: value === '' ? null : Math.max( 1, parseInt( value, 10 ) || 1 ),
																} ],
															} ) }
														/>
													</FormField>
												</div>
											</div>
										) }
									</>
								) }

								{ tab.name === 'rules' && (
									<>
										<ValidationRulesBuilder
											field={ field }
											onChange={ ( nextField ) => onChange( index, nextField ) }
										/>

										<FileUploadSettings
											field={ field }
											onChange={ ( nextField ) => onChange( index, nextField ) }
										/>

										<DateFieldSettings
											field={ field }
											onChange={ ( nextField ) => onChange( index, nextField ) }
										/>
									</>
								) }

								{ tab.name === 'conditions' && (
									<>
										<ConditionBuilder
											field={ field }
											siblingFields={ siblingFields }
											onChange={ ( conditions ) => updateField( 'conditions', conditions ) }
										/>
									</>
								) }
							</>
						) }
					</FieldTabs>
				</div>
			) }
		</div>
	);
};

const normalizeFieldOrder = ( fields ) => (
	fields.map( ( field, index ) => ( { ...field, sort_order: index } ) )
);

/**
 * Group settings this site cannot apply (Dhyan Product Options Pro off): they are
 * kept as saved (D-14A S4 decisions B and C).
 */
const UnsupportedSettingsNotice = ( { settings } ) => {
	const { hidden, layout } = unsupportedGroupSettings( settings );

	if ( hidden.length === 0 && ! layout ) {
		return null;
	}

	return (
		<Notice status="warning" isDismissible={ false } className="saue-unsupported-settings mb-4">
			{ hidden.length > 0 && (
				<p>
					{ sprintf(
						/* translators: %s: comma-separated list of setting keys. */
						__( 'This group has settings that need Dhyan Product Options Pro (%s), such as role or date rules. They are kept as saved, and shoppers do not see this group until Dhyan Product Options Pro is active again.', 'dhyan-product-options' ),
						hidden.join( ', ' )
					) }
				</p>
			) }
			{ layout && (
				<p>
					{ sprintf(
						/* translators: %s: layout key, for example "accordion". */
						__( 'This group uses the "%s" layout, which needs Dhyan Product Options Pro. Shoppers see it stacked for now; the layout is kept as saved.', 'dhyan-product-options' ),
						layout
					) }
				</p>
			) }
		</Notice>
	);
};

/**
 * Searchable product or category picker (onboarding W2). Searches the lookup
 * route as the merchant types and always asks for the saved targets by ID,
 * so a saved product shows its name even when it is not among the first 20.
 */
const LOOKUP_DELAY = 300;

const TargetPicker = ( { group, onChange, error, onNames } ) => {
	const scope = group.scope;
	const ids = targetIds( group );
	const idsKey = ids.join( ',' );
	const [ search, setSearch ] = useState( '' );
	const [ options, setOptions ] = useState( [] );
	const [ loading, setLoading ] = useState( false );

	useEffect( () => {
		setSearch( '' );
	}, [ scope ] );

	useEffect( () => {
		if ( scope !== 'product' && scope !== 'category' ) {
			setOptions( [] );
			return undefined;
		}

		let cancelled = false;
		const timer = setTimeout( () => {
			const params = [];

			if ( search.trim() !== '' ) {
				params.push( `search=${ encodeURIComponent( search.trim() ) }` );
			}

			if ( idsKey !== '' ) {
				params.push( `include=${ idsKey }` );
			}

			const base = scope === 'product' ? '/saue/v1/lookup/products' : '/saue/v1/lookup/categories';

			setLoading( true );
			apiFetch( { path: params.length ? `${ base }?${ params.join( '&' ) }` : base } )
				.then( ( response ) => {
					if ( cancelled ) {
						return;
					}

					const items = ( scope === 'product' ? response.products : response.categories ) || [];
					setOptions( items.map( ( item ) => ( { label: item.label, value: String( item.id ) } ) ) );

					if ( onNames ) {
						onNames( scope, items );
					}
				} )
				.catch( () => {} )
				.finally( () => {
					if ( ! cancelled ) {
						setLoading( false );
					}
				} );
		}, search.trim() === '' ? 0 : LOOKUP_DELAY );

		return () => {
			cancelled = true;
			clearTimeout( timer );
		};
	}, [ scope, search, idsKey ] );

	const isProduct = scope === 'product';
	const several = ids.length > 1;
	// Built outside the JSX: a translators comment inside a JSX ternary is
	// dropped by the build, and make-pot then warns (PR #161, 2026-11-25).
	const productCount = sprintf(
		/* translators: %d: number of products. */
		_n( 'Assigned to %d product', 'Assigned to %d products', ids.length, 'dhyan-product-options' ),
		ids.length
	);
	const categoryCount = sprintf(
		/* translators: %d: number of product categories. */
		_n( 'Assigned to %d category', 'Assigned to %d categories', ids.length, 'dhyan-product-options' ),
		ids.length
	);

	return (
		<FormField className="saue-target-picker">
			{ several && (
				<p className="saue-target-picker__count">
					{ isProduct ? productCount : categoryCount }
				</p>
			) }
			<ComboboxControl
				label={ isProduct ? __( 'Product', 'dhyan-product-options' ) : __( 'Category', 'dhyan-product-options' ) }
				placeholder={ isProduct ? __( 'Search products…', 'dhyan-product-options' ) : __( 'Search categories…', 'dhyan-product-options' ) }
				help={ isProduct ? __( 'Type part of a product name.', 'dhyan-product-options' ) : __( 'Type part of a category name.', 'dhyan-product-options' ) }
				value={ ids.length > 0 ? String( ids[ 0 ] ) : null }
				options={ options }
				onFilterValueChange={ setSearch }
				onChange={ ( value ) => onChange( pickTarget( group, value ? parseInt( value, 10 ) : null ) ) }
				className={ error ? 'has-error' : '' }
				__next40pxDefaultSize
				__nextHasNoMarginBottom
			/>
			{ loading && <Spinner className="saue-target-picker__spinner" /> }
			{ error && (
				<p className="saue-field-error" role="alert">{ error }</p>
			) }
		</FormField>
	);
};

const GroupEditor = ( {
	group,
	onChange,
	onSave,
	onCancel,
	onExport,
	onSaveTemplate,
	saving,
	notice,
	onDismissNotice,
	assignmentError = null,
	onAssignmentChange,
	starterName = null,
	onDismissStarter,
	onNames,
} ) => {
	const [ fieldTypeOptions, setFieldTypeOptions ] = useState( DEFAULT_FIELD_TYPE_OPTIONS );
	const [ dragFieldIndex, setDragFieldIndex ] = useState( null );
	const [ dropFieldIndex, setDropFieldIndex ] = useState( null );
	// One field open at a time: a group of six fields is a list you can read,
	// not a 9 000 px scroll. A new group opens on its only field.
	const [ openFieldIndex, setOpenFieldIndex ] = useState(
		( group.fields || [] ).length === 1 ? 0 : null
	);
	const [ pendingRemove, setPendingRemove ] = useState( null );

	const updateGroup = ( key, value ) => onChange( { ...group, [ key ]: value } );

	useEffect( () => {
		apiFetch( { path: '/saue/v1/field-types' } )
			.then( ( response ) => {
				const options = ( response.field_types || [] ).map( ( item ) => ( {
					label: item.label,
					value: item.type,
				} ) );

				if ( options.length > 0 ) {
					setFieldTypeOptions( options );
				}
			} )
			.catch( () => {} );
	}, [] );

	const updateField = ( index, field ) => {
		const fields = [ ...( group.fields || [] ) ];
		fields[ index ] = field;
		onChange( { ...group, fields: normalizeFieldOrder( fields ) } );
	};

	const moveField = ( from, to ) => {
		if ( from === to || from < 0 || to < 0 ) {
			return;
		}

		const fields = [ ...( group.fields || [] ) ];

		if ( from >= fields.length || to >= fields.length ) {
			return;
		}

		const [ item ] = fields.splice( from, 1 );
		fields.splice( to, 0, item );
		onChange( { ...group, fields: normalizeFieldOrder( fields ) } );
		// Keep the open field open: it moved with the row the merchant dragged.
		setOpenFieldIndex( ( current ) => {
			if ( current === null ) {
				return null;
			}

			if ( current === from ) {
				return to;
			}

			if ( from < current && to >= current ) {
				return current - 1;
			}

			if ( from > current && to <= current ) {
				return current + 1;
			}

			return current;
		} );
	};

	const duplicateField = ( index ) => {
		const source = group.fields?.[ index ];

		if ( ! source ) {
			return;
		}

		const copy = {
			...JSON.parse( JSON.stringify( source ) ),
			id: undefined,
			/* translators: %s: label of the field being copied. */
			label: sprintf( __( '%s (copy)', 'dhyan-product-options' ), source.label || __( 'Field', 'dhyan-product-options' ) ),
			name: `${ source.name || 'field' }_copy_${ Date.now() }`,
			conditions: null,
		};

		const fields = [ ...( group.fields || [] ) ];
		fields.splice( index + 1, 0, copy );
		onChange( { ...group, fields: normalizeFieldOrder( fields ) } );
		setOpenFieldIndex( index + 1 );
	};

	const addField = () => {
		onChange( {
			...group,
			fields: normalizeFieldOrder( [
				...( group.fields || [] ),
				{
					label: __( 'New Field', 'dhyan-product-options' ),
					name: 'new_field',
					type: 'checkbox',
					required: false,
					options: [],
					pricing: [ { option_value: null, pricing_type: 'fixed', price: 0 } ],
				},
			] ),
		} );
		setOpenFieldIndex( ( group.fields || [] ).length );
	};

	// For extension panels (Pro: AI suggestions) that add a ready-made field.
	const appendField = ( newField ) => {
		onChange( {
			...group,
			fields: normalizeFieldOrder( [ ...( group.fields || [] ), newField ] ),
		} );
	};

	const removeField = ( index ) => {
		onChange( {
			...group,
			fields: normalizeFieldOrder(
				( group.fields || [] ).filter( ( _, fieldIndex ) => fieldIndex !== index )
			),
		} );
		setOpenFieldIndex( ( current ) => {
			if ( current === null || current === index ) {
				return null;
			}

			return current > index ? current - 1 : current;
		} );
	};

	const handleFieldDragStart = ( index ) => {
		setDragFieldIndex( index );
	};

	const handleFieldDragOver = ( event, index ) => {
		event.preventDefault();
		setDropFieldIndex( index );
	};

	const handleFieldDrop = ( index ) => {
		if ( dragFieldIndex !== null ) {
			moveField( dragFieldIndex, index );
		}

		setDragFieldIndex( null );
		setDropFieldIndex( null );
	};

	const handleFieldDragEnd = () => {
		setDragFieldIndex( null );
		setDropFieldIndex( null );
	};

	const changeAssignment = ( next ) => {
		onChange( next );

		if ( onAssignmentChange ) {
			onAssignmentChange();
		}
	};

	return (
		<AdminShell view="dashboard">
			<PageHeader
				back={ { label: __( 'All add-on groups', 'dhyan-product-options' ), onClick: onCancel } }
				title={ group.id ? group.name || __( 'Edit add-on group', 'dhyan-product-options' ) : __( 'Create add-on group', 'dhyan-product-options' ) }
				description={ __( 'Configure where this group appears, which fields customers see, and how each option is priced.', 'dhyan-product-options' ) }
			/>

			<Toast notice={ notice } onDismiss={ onDismissNotice } />

			{ starterName && (
				<Notice status="info" className="saue-starter-notice" onRemove={ onDismissStarter }>
					{ sprintf(
						/* translators: %s: name of the starter group, e.g. Gift options. */
						__( 'Started from "%s". Choose the product below, check the example prices, then save. The options show on that product as soon as you save.', 'dhyan-product-options' ),
						starterName
					) }
				</Notice>
			) }

			<UnsupportedSettingsNotice settings={ group.settings } />

			<FormSection
				title={ __( 'Group details', 'dhyan-product-options' ) }
				description={ __( 'Name this group and choose where it appears on your store.', 'dhyan-product-options' ) }
			>
				<div className="saue-form-grid saue-form-grid--2">
					<FormField>
						<TextControl
							label={ __( 'Group name', 'dhyan-product-options' ) }
							value={ group.name }
							onChange={ ( value ) => updateGroup( 'name', value ) }
						/>
					</FormField>
					<FormField>
						<TextControl
							label={ __( 'Description', 'dhyan-product-options' ) }
							value={ group.description || '' }
							onChange={ ( value ) => updateGroup( 'description', value ) }
						/>
					</FormField>
					<FormField>
						<SelectControl
							label={ __( 'Shown on', 'dhyan-product-options' ) }
							value={ group.scope }
							options={ scopeOptions() }
							help={ group.scope === 'global'
								? __( 'Shows on every product in your store, including products you add later. To leave one out, tick "Exclude global add-on groups" on that product.', 'dhyan-product-options' )
								: undefined }
							onChange={ ( value ) => changeAssignment( changeScope( group, value ) ) }
						/>
					</FormField>
					{ group.scope !== 'global' && (
						<TargetPicker
							group={ group }
							onChange={ changeAssignment }
							error={ assignmentError }
							onNames={ onNames }
						/>
					) }
					<FormField>
						<SelectControl
							label={ __( 'Status', 'dhyan-product-options' ) }
							value={ group.status }
							options={ [
								{ label: __( 'Active', 'dhyan-product-options' ), value: 'active' },
								{ label: __( 'Inactive', 'dhyan-product-options' ), value: 'inactive' },
								{ label: __( 'Draft', 'dhyan-product-options' ), value: 'draft' },
							] }
							help={ visibilityHint() }
							onChange={ ( value ) => updateGroup( 'status', value ) }
						/>
					</FormField>
					<FormField>
						<TextControl
							label={ __( 'Display order', 'dhyan-product-options' ) }
							type="number"
							min={ 0 }
							max={ MAX_GROUP_PRIORITY }
							step={ 1 }
							value={ String( group.priority ?? DEFAULT_GROUP_PRIORITY ) }
							help={ __( 'Lower numbers show first when several groups apply to the same product. Groups with the same number show in the order they were created.', 'dhyan-product-options' ) }
							onChange={ ( value ) => updateGroup( 'priority', parsePriorityInput( value ) ) }
						/>
					</FormField>
				</div>
			</FormSection>

			<ExtensionItems
				hook={ ADMIN_HOOKS.groupPanels }
				context={ { group } }
				group={ group }
				onChange={ onChange }
				appendField={ appendField }
			/>

			<FormSection
				className="saue-form-section--fields"
				title={ __( 'Fields', 'dhyan-product-options' ) }
				badge={ ( group.fields || [] ).length }
				description={ __( 'Each field is a choice or input customers see at checkout or on the product page.', 'dhyan-product-options' ) }
				actions={ (
					<Button variant="primary" size="small" icon="plus-alt2" onClick={ addField }>
						{ __( 'Add field', 'dhyan-product-options' ) }
					</Button>
				) }
			>
				{ ( group.fields || [] ).length === 0 ? (
					<div className="saue-fields-empty">
						<span className="saue-fields-empty__icon" aria-hidden="true">▦</span>
						<p className="saue-fields-empty__title">{ __( 'No fields yet', 'dhyan-product-options' ) }</p>
						<p className="saue-fields-empty__text">
							{ __( 'Add a checkbox, radio group, dropdown, text, or textarea field to start building this group.', 'dhyan-product-options' ) }
						</p>
						<Button variant="primary" icon="plus-alt2" onClick={ addField }>
							{ __( 'Add your first field', 'dhyan-product-options' ) }
						</Button>
					</div>
				) : (
					( group.fields || [] ).map( ( field, index ) => (
						<div
							key={ field.id || `field-${ field.name }-${ index }` }
							className={ [
								'saue-field-card-wrap',
								dropFieldIndex === index ? 'is-drop-target' : '',
								dragFieldIndex === index ? 'is-dragging' : '',
							].filter( Boolean ).join( ' ' ) }
							onDragOver={ ( event ) => handleFieldDragOver( event, index ) }
							onDrop={ () => handleFieldDrop( index ) }
						>
							<FieldEditor
								field={ field }
								index={ index }
								fieldCount={ ( group.fields || [] ).length }
								fieldTypeOptions={ fieldTypeOptions }
								allFields={ group.fields || [] }
								onChange={ updateField }
								onRemove={ ( fieldIndex ) => setPendingRemove( {
									index: fieldIndex,
									/* translators: %d: field position in the group. */
									label: group.fields?.[ fieldIndex ]?.label || sprintf( __( 'Field %d', 'dhyan-product-options' ), fieldIndex + 1 ),
								} ) }
								onDuplicate={ duplicateField }
								onMoveUp={ ( fieldIndex ) => moveField( fieldIndex, fieldIndex - 1 ) }
								onMoveDown={ ( fieldIndex ) => moveField( fieldIndex, fieldIndex + 1 ) }
								isOpen={ openFieldIndex === index }
								onToggle={ ( fieldIndex ) => setOpenFieldIndex(
									( current ) => ( current === fieldIndex ? null : fieldIndex )
								) }
								dragHandleProps={ {
									draggable: true,
									onDragStart: () => handleFieldDragStart( index ),
									onDragEnd: handleFieldDragEnd,
								} }
							/>
						</div>
					) )
				) }

				{ ( group.fields || [] ).length > 0 && (
					<div className="saue-toolbar !mb-0">
						<Button variant="secondary" icon="plus-alt2" onClick={ addField }>
							{ __( 'Add field', 'dhyan-product-options' ) }
						</Button>
					</div>
				) }
			</FormSection>

			<ConfirmDialog
				isOpen={ !! pendingRemove }
				title={ __( 'Remove this field?', 'dhyan-product-options' ) }
				message={ pendingRemove
					? sprintf(
						/* translators: %s: field label */
						__( '"%s" and its options, prices and conditions are removed from this group. Nothing is saved until you choose Save group.', 'dhyan-product-options' ),
						pendingRemove.label
					)
					: '' }
				confirmLabel={ __( 'Remove field', 'dhyan-product-options' ) }
				cancelLabel={ __( 'Keep field', 'dhyan-product-options' ) }
				destructive
				onConfirm={ () => {
					removeField( pendingRemove.index );
					setPendingRemove( null );
				} }
				onCancel={ () => setPendingRemove( null ) }
			/>

			<div className="saue-actions-bar">
				<div className="saue-actions-bar__inner">
					<Button variant="primary" onClick={ onSave } isBusy={ saving } disabled={ saving } aria-busy={ saving }>
						{ saving ? __( 'Saving…', 'dhyan-product-options' ) : __( 'Save group', 'dhyan-product-options' ) }
					</Button>
					{ group.id && onExport && (
						<Button variant="secondary" onClick={ onExport }>
							{ __( 'Export JSON', 'dhyan-product-options' ) }
						</Button>
					) }
					{ group.id && onSaveTemplate && group.status !== 'template' && (
						<Button variant="secondary" onClick={ onSaveTemplate }>
							{ __( 'Save as template', 'dhyan-product-options' ) }
						</Button>
					) }
					<Button variant="secondary" onClick={ onCancel }>
						{ __( 'Cancel', 'dhyan-product-options' ) }
					</Button>
				</div>
			</div>
		</AdminShell>
	);
};

export default GroupEditor;
