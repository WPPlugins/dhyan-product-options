import FieldLabel from '../FieldLabel';
import FieldError from '../FieldError';
import isFieldRequired from '../../utils/fieldRequired';

const DateField = ( { field, value, onChange, error } ) => {
	const inputId = `saue-field-${ field.id }`;
	const required = isFieldRequired( field );
	const dateSettings = field.settings?.date || {};

	return (
		<div className={ `saue-field saue-field--date${ required ? ' saue-field--required' : '' }${ error ? ' saue-field--error' : '' }` }>
			<FieldLabel label={ field.label } required={ required } htmlFor={ inputId } />
			{ field.description && (
				<p className="saue-field__description">{ field.description }</p>
			) }
			<input
				id={ inputId }
				className="saue-field__control"
				type="date"
				name={ `saue_addons[${ field.id }]` }
				value={ value || '' }
				min={ dateSettings.min_date || undefined }
				max={ dateSettings.max_date || undefined }
				required={ required }
				aria-required={ required }
				aria-invalid={ Boolean( error ) }
				onChange={ ( event ) => onChange( event.target.value ) }
			/>
			<FieldError error={ error } />
		</div>
	);
};

export default DateField;
