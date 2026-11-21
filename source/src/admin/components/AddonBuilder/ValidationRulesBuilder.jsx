import { SelectControl, TextControl } from '@wordpress/components';
import { __ } from '@wordpress/i18n';
import FormField from '../ui/FormField';

const FORMAT_OPTIONS = [
	{ label: __( 'Any text', 'dhyan-product-options' ), value: 'none' },
	{ label: __( 'Email address', 'dhyan-product-options' ), value: 'email' },
	{ label: __( 'Whole number', 'dhyan-product-options' ), value: 'numeric' },
	{ label: __( 'Number (decimal allowed)', 'dhyan-product-options' ), value: 'decimal' },
];

const emptyValidation = () => ( {
	min_length: '',
	max_length: '',
	format: 'none',
	pattern: '',
} );

const ValidationRulesBuilder = ( { field, onChange } ) => {
	if ( ! [ 'text', 'textarea' ].includes( field.type ) ) {
		return null;
	}

	const validation = {
		...emptyValidation(),
		...( field.settings?.validation || {} ),
	};

	const updateValidation = ( key, value ) => {
		const next = {
			...validation,
			[ key ]: value,
		};

		const hasRules = Object.entries( next ).some( ( [ ruleKey, ruleValue ] ) => {
			if ( ruleKey === 'format' ) {
				return ruleValue && ruleValue !== 'none';
			}

			return String( ruleValue ?? '' ).trim() !== '';
		} );

		onChange( {
			...field,
			settings: hasRules
				? { ...( field.settings || {} ), validation: next }
				: {
					...( field.settings || {} ),
					validation: undefined,
				},
		} );
	};

	return (
		<div className="saue-validation-rules">
			<p className="saue-validation-rules__title">{ __( 'Validation rules', 'dhyan-product-options' ) }</p>
			<p className="saue-validation-rules__help">
				{ __( 'Optional checks applied when customers submit the product form.', 'dhyan-product-options' ) }
			</p>
			<div className="saue-form-grid saue-form-grid--2">
				<FormField>
					<TextControl
						label={ __( 'Minimum length', 'dhyan-product-options' ) }
						type="number"
						min={ 0 }
						value={ validation.min_length === '' || validation.min_length == null ? '' : String( validation.min_length ) }
						onChange={ ( value ) => updateValidation( 'min_length', value === '' ? '' : parseInt( value, 10 ) || 0 ) }
					/>
				</FormField>
				<FormField>
					<TextControl
						label={ __( 'Maximum length', 'dhyan-product-options' ) }
						type="number"
						min={ 0 }
						value={ validation.max_length === '' || validation.max_length == null ? '' : String( validation.max_length ) }
						onChange={ ( value ) => updateValidation( 'max_length', value === '' ? '' : parseInt( value, 10 ) || 0 ) }
					/>
				</FormField>
				<FormField>
					<SelectControl
						label={ __( 'Format', 'dhyan-product-options' ) }
						value={ validation.format || 'none' }
						options={ FORMAT_OPTIONS }
						onChange={ ( value ) => updateValidation( 'format', value ) }
					/>
				</FormField>
				<FormField>
					<TextControl
						label={ __( 'Custom pattern (regex)', 'dhyan-product-options' ) }
						// The hyphens are part of a regular expression, not a numeric range.
						// eslint-disable-next-line @wordpress/i18n-hyphenated-range
						help={ __( 'Optional. Example: ^[A-Z0-9]{4,8}$', 'dhyan-product-options' ) }
						value={ validation.pattern || '' }
						onChange={ ( value ) => updateValidation( 'pattern', value ) }
					/>
				</FormField>
			</div>
		</div>
	);
};

export default ValidationRulesBuilder;
