import FieldLabel from '../FieldLabel';
import FieldError from '../FieldError';
import isFieldRequired from '../../utils/fieldRequired';

const TextareaField = ( { field, value, onChange, error } ) => {
	const inputId = `saue-field-${ field.id }`;
	const required = isFieldRequired( field );

	return (
		<div className={ `saue-field saue-field--textarea${ required ? ' saue-field--required' : '' }${ error ? ' saue-field--error' : '' }` }>
			<FieldLabel label={ field.label } required={ required } htmlFor={ inputId } />
			{ field.description && (
				<p className="saue-field__description">{ field.description }</p>
			) }
			<textarea
				id={ inputId }
				className="saue-field__control"
				name={ `saue_addons[${ field.id }]` }
				value={ value || '' }
				placeholder={ field.placeholder || '' }
				required={ required }
				aria-required={ required }
				aria-invalid={ Boolean( error ) }
				onChange={ ( event ) => onChange( event.target.value ) }
			/>
			<FieldError error={ error } />
		</div>
	);
};

export default TextareaField;
