import FieldLegend from '../FieldLegend';
import FieldError from '../FieldError';
import OptionPrice from '../OptionPrice';
import isFieldRequired from '../../utils/fieldRequired';

const CheckboxGroupField = ( { field, value = [], onChange, error } ) => {
	const selected = Array.isArray( value ) ? value : [];
	const required = isFieldRequired( field );

	const toggleOption = ( optionValue ) => {
		if ( selected.includes( optionValue ) ) {
			onChange( selected.filter( ( item ) => item !== optionValue ) );
			return;
		}

		onChange( [ ...selected, optionValue ] );
	};

	return (
		<fieldset className={ `saue-field saue-field--checkbox-group${ required ? ' saue-field--required' : '' }${ error ? ' saue-field--error' : '' }` }>
			<FieldLegend label={ field.label } required={ required } />
			{ field.description && (
				<p className="saue-field__description">{ field.description }</p>
			) }
			<div className="saue-field__options">
				{ ( field.options || [] ).map( ( option ) => (
					<label key={ option.value } className="saue-field__option-row">
						<input
							type="checkbox"
							className="saue-field__checkbox"
							name={ `saue_addons[${ field.id }][]` }
							value={ option.value }
							checked={ selected.includes( option.value ) }
							aria-required={ required }
							onChange={ () => toggleOption( option.value ) }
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

export default CheckboxGroupField;
