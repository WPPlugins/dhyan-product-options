import FieldError from '../FieldError';
import OptionPrice from '../OptionPrice';
import FieldLegend from '../FieldLegend';
import isFieldRequired from '../../utils/fieldRequired';

const HEX_PATTERN = /^#[0-9a-fA-F]{6}$/;

/**
 * image_url (from image_id) wins over color when both are present.
 */
const renderSwatchVisual = ( option ) => {
	if ( option.image_url ) {
		return (
			<img src={ option.image_url } alt={ option.label || option.value } loading="lazy" />
		);
	}

	if ( option.color && HEX_PATTERN.test( option.color ) ) {
		return (
			<span
				className="saue-image-select__color"
				style={ { backgroundColor: option.color } }
				aria-hidden="true"
			/>
		);
	}

	return (
		<span className="saue-image-select__placeholder">{ option.label || option.value }</span>
	);
};

const ImageSelectField = ( { field, value, onChange, error } ) => {
	const required = isFieldRequired( field );

	return (
		<fieldset className={ `saue-field saue-field--image-select${ required ? ' saue-field--required' : '' }${ error ? ' saue-field--error' : '' }` }>
			<FieldLegend label={ field.label } required={ required } />
			{ field.description && (
				<p className="saue-field__description">{ field.description }</p>
			) }
			<div className="saue-image-select__grid" role="radiogroup" aria-label={ field.label }>
				{ ( field.options || [] ).map( ( option ) => {
					const selected = value === option.value;
					const inputId = `saue-field-${ field.id }-${ option.value }`;

					return (
						<label
							key={ option.value }
							htmlFor={ inputId }
							className={ `saue-image-select__option${ selected ? ' is-selected' : '' }` }
						>
							<input
								id={ inputId }
								className="saue-image-select__input"
								type="radio"
								name={ `saue_addons[${ field.id }]` }
								value={ option.value }
								checked={ selected }
								required={ required }
								aria-required={ required }
								onChange={ () => onChange( option.value ) }
							/>
							<span className="saue-image-select__visual">
								{ renderSwatchVisual( option ) }
							</span>
							<span className="saue-image-select__meta">
								<span className="saue-image-select__label">{ option.label || option.value }</span>
								<OptionPrice field={ field } optionValue={ option.value } />
							</span>
						</label>
					);
				} ) }
			</div>
			<FieldError error={ error } />
		</fieldset>
	);
};

export default ImageSelectField;
