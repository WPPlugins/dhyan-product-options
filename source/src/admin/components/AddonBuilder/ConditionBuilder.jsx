import { useMemo } from '@wordpress/element';
import {
	Button,
	ToggleControl,
	SelectControl,
	TextControl,
} from '@wordpress/components';
import { __, sprintf } from '@wordpress/i18n';
import FormField from '../ui/FormField';

const ACTION_OPTIONS = [
	{ label: __( 'Show this field when', 'dhyan-product-options' ), value: 'show' },
	{ label: __( 'Hide this field when', 'dhyan-product-options' ), value: 'hide' },
];

const LOGIC_OPTIONS = [
	{ label: __( 'All rules match (AND)', 'dhyan-product-options' ), value: 'AND' },
	{ label: __( 'Any rule matches (OR)', 'dhyan-product-options' ), value: 'OR' },
];

const OPERATOR_OPTIONS = [
	{ label: __( 'Equals', 'dhyan-product-options' ), value: 'equals' },
	{ label: __( 'Does not equal', 'dhyan-product-options' ), value: 'not_equals' },
	{ label: __( 'Contains', 'dhyan-product-options' ), value: 'contains' },
	{ label: __( 'Does not contain', 'dhyan-product-options' ), value: 'not_contains' },
	{ label: __( 'Is empty', 'dhyan-product-options' ), value: 'empty' },
	{ label: __( 'Is not empty', 'dhyan-product-options' ), value: 'not_empty' },
	{ label: __( 'Is checked', 'dhyan-product-options' ), value: 'checked' },
	{ label: __( 'Is not checked', 'dhyan-product-options' ), value: 'not_checked' },
];

const VALUELESS_OPERATORS = [ 'empty', 'not_empty', 'checked', 'not_checked' ];

const emptyCondition = () => ( {
	action: 'show',
	logic_operator: 'AND',
	rules: [
		{ subject_id: '', operator: 'equals', value: '' },
	],
} );

const ConditionBuilder = ( { field, siblingFields, onChange } ) => {
	const enabled = Boolean( field.conditions?.rules?.length );
	const condition = field.conditions || emptyCondition();

	const subjectOptions = useMemo( () => [
		{ label: __( 'Select a field…', 'dhyan-product-options' ), value: '' },
		...( siblingFields || [] ).map( ( item ) => ( {
			/* translators: %s: field ID. */
			label: item.label || sprintf( __( 'Field #%s', 'dhyan-product-options' ), item.id ),
			value: String( item.id ),
		} ) ),
	], [ siblingFields ] );

	const updateCondition = ( nextCondition ) => {
		onChange( nextCondition );
	};

	const toggleEnabled = ( value ) => {
		if ( ! value ) {
			onChange( null );
			return;
		}

		onChange( field.conditions?.rules?.length ? field.conditions : emptyCondition() );
	};

	const updateRule = ( ruleIndex, key, value ) => {
		const rules = [ ...( condition.rules || [] ) ];
		rules[ ruleIndex ] = { ...rules[ ruleIndex ], [ key ]: value };
		updateCondition( { ...condition, rules } );
	};

	const addRule = () => {
		updateCondition( {
			...condition,
			rules: [
				...( condition.rules || [] ),
				{ subject_id: '', operator: 'equals', value: '' },
			],
		} );
	};

	const removeRule = ( ruleIndex ) => {
		const rules = ( condition.rules || [] ).filter( ( _, index ) => index !== ruleIndex );
		updateCondition( rules.length ? { ...condition, rules } : null );
	};

	const getSubjectField = ( subjectId ) => (
		( siblingFields || [] ).find( ( item ) => String( item.id ) === String( subjectId ) )
	);

	const getValueOptions = ( subjectId ) => {
		const subjectField = getSubjectField( subjectId );

		if ( ! subjectField?.options?.length ) {
			return null;
		}

		return [
			{ label: __( 'Select a value…', 'dhyan-product-options' ), value: '' },
			...subjectField.options.map( ( option ) => ( {
				label: option.label,
				value: option.value,
			} ) ),
		];
	};

	return (
		<div className="saue-condition-builder">
			<ToggleControl
				label={ __( 'Enable conditional logic', 'dhyan-product-options' ) }
				help={ __( 'Show or hide this field based on what the customer selects in other fields.', 'dhyan-product-options' ) }
				checked={ enabled }
				onChange={ toggleEnabled }
				__nextHasNoMarginBottom
			/>

			{ enabled && (
				<div className="saue-condition-builder__panel">
					{ ( siblingFields || [] ).length === 0 ? (
						<p className="text-sm text-muted">
							{ __( 'Save this group first so other fields have IDs you can reference in conditions.', 'dhyan-product-options' ) }
						</p>
					) : (
						<>
							<div className="saue-form-grid saue-form-grid--2">
								<FormField>
									<SelectControl
										label={ __( 'Action', 'dhyan-product-options' ) }
										value={ condition.action || 'show' }
										options={ ACTION_OPTIONS }
										onChange={ ( value ) => updateCondition( { ...condition, action: value } ) }
									/>
								</FormField>
								<FormField>
									<SelectControl
										label={ __( 'Match rules', 'dhyan-product-options' ) }
										value={ condition.logic_operator || 'AND' }
										options={ LOGIC_OPTIONS }
										onChange={ ( value ) => updateCondition( { ...condition, logic_operator: value } ) }
									/>
								</FormField>
							</div>

							<div className="saue-condition-rules">
								{ ( condition.rules || [] ).map( ( rule, ruleIndex ) => {
									const valueOptions = getValueOptions( rule.subject_id );
									const needsValue = ! VALUELESS_OPERATORS.includes( rule.operator );

									return (
										<div key={ ruleIndex } className="saue-condition-rules__row">
											<FormField>
												<SelectControl
													label={ __( 'When field', 'dhyan-product-options' ) }
													value={ String( rule.subject_id || '' ) }
													options={ subjectOptions }
													onChange={ ( value ) => updateRule( ruleIndex, 'subject_id', value ? parseInt( value, 10 ) : '' ) }
												/>
											</FormField>
											<FormField>
												<SelectControl
													label={ __( 'Operator', 'dhyan-product-options' ) }
													value={ rule.operator || 'equals' }
													options={ OPERATOR_OPTIONS }
													onChange={ ( value ) => updateRule( ruleIndex, 'operator', value ) }
												/>
											</FormField>
											{ needsValue && (
												<FormField>
													{ valueOptions ? (
														<SelectControl
															label={ __( 'Value', 'dhyan-product-options' ) }
															value={ rule.value || '' }
															options={ valueOptions }
															onChange={ ( value ) => updateRule( ruleIndex, 'value', value ) }
														/>
													) : (
														<TextControl
															label={ __( 'Value', 'dhyan-product-options' ) }
															value={ rule.value || '' }
															onChange={ ( value ) => updateRule( ruleIndex, 'value', value ) }
														/>
													) }
												</FormField>
											) }
											<div className="saue-condition-rules__actions">
												<Button
													isDestructive
													variant="secondary"
													isSmall
													onClick={ () => removeRule( ruleIndex ) }
												>
													{ __( 'Remove rule', 'dhyan-product-options' ) }
												</Button>
											</div>
										</div>
									);
								} ) }
							</div>

							<Button variant="secondary" onClick={ addRule }>
								{ __( 'Add rule', 'dhyan-product-options' ) }
							</Button>
						</>
					) }
				</div>
			) }
		</div>
	);
};

export default ConditionBuilder;
