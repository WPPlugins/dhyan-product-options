import { __ } from '@wordpress/i18n';
import FieldLabel from '../FieldLabel';
import FieldError from '../FieldError';
import isFieldRequired from '../../utils/fieldRequired';

const DropdownField = ( { field, value, onChange, error } ) => {
	const selectId = `saue-field-${ field.id }`;
	const required = isFieldRequired( field );

	return (
		<div className={ `saue-field saue-field--dropdown${ required ? ' saue-field--required' : '' }${ error ? ' saue-field--error' : '' }` }>
			<div className="saue-field__label-row">
				<FieldLabel label={ field.label } required={ required } htmlFor={ selectId } />
			</div>
			{ field.description && (
				<p className="saue-field__description">{ field.description }</p>
			) }
			<select
				id={ selectId }
				className="saue-field__control"
				name={ `saue_addons[${ field.id }]` }
				value={ value || '' }
				required={ required }
				aria-required={ required }
				aria-invalid={ Boolean( error ) }
				onChange={ ( event ) => onChange( event.target.value ) }
			>
				<option value="">{ required ? __( 'Select an option…', 'dhyan-product-options' ) : __( 'Select an option', 'dhyan-product-options' ) }</option>
				{ ( field.options || [] ).map( ( option ) => (
					<option key={ option.value } value={ option.value }>
						{ option.label }
					</option>
				) ) }
			</select>
			<FieldError error={ error } />
		</div>
	);
};

export default DropdownField;
