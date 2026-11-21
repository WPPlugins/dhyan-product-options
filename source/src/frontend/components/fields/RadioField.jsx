import FieldLegend from '../FieldLegend';
import FieldError from '../FieldError';
import OptionPrice from '../OptionPrice';
import isFieldRequired from '../../utils/fieldRequired';

const RadioField = ( { field, value, onChange, error } ) => {
	const required = isFieldRequired( field );

	return (
		<fieldset className={ `saue-field saue-field--radio${ required ? ' saue-field--required' : '' }${ error ? ' saue-field--error' : '' }` }>
			<FieldLegend label={ field.label } required={ required } />
			{ field.description && (
				<p className="saue-field__description">{ field.description }</p>
			) }
			<div className="saue-field__options">
				{ ( field.options || [] ).map( ( option ) => (
					<label key={ option.value } className="saue-field__option-row">
						<input
							type="radio"
							className="saue-field__radio"
							name={ `saue_addons[${ field.id }]` }
							value={ option.value }
							checked={ value === option.value }
							required={ required }
							aria-required={ required }
							onChange={ () => onChange( option.value ) }
						/>
						<span className="saue-field__option">
							<span>{ option.label }</span>
							<OptionPrice field={ field } optionValue={ option.value } />
						</span>
					</label>
				) ) }
			</div>
			<FieldError error={ error } />
		</fieldset>
	);
};

export default RadioField;
