import { __ } from '@wordpress/i18n';
import FieldError from '../FieldError';
import { formatOptionPrice, isFlatFeeRule } from '../../utils/formatOptionPrice';
import isFieldRequired from '../../utils/fieldRequired';

const CheckboxField = ( { field, value, onChange, error } ) => {
	const required = isFieldRequired( field );
	const currency = window.SAUE_DATA?.currency || '';
	const priceLabel = formatOptionPrice( field.pricing?.[ 0 ], currency );
	const isFlatFee = isFlatFeeRule( field.pricing?.[ 0 ] );

	return (
		<div className={ `saue-field saue-field--checkbox${ required ? ' saue-field--required' : '' }${ error ? ' saue-field--error' : '' }` }>
			<label className="saue-field__option-row">
				<input
					type="checkbox"
					className="saue-field__checkbox"
					name={ `saue_addons[${ field.id }]` }
					value="1"
					checked={ !! value }
					aria-required={ required }
					aria-invalid={ Boolean( error ) }
					onChange={ ( event ) => onChange( event.target.checked ) }
				/>
				<span className="saue-field__option">
					<span className="saue-field__label-text">
						{ field.label }
						{ required && (
							<>
								<span className="saue-field__required" aria-hidden="true"> *</span>
								<span className="screen-reader-text">{ ' ' }{ __( '(required)', 'dhyan-product-options' ) }</span>
							</>
						) }
					</span>
					{ priceLabel && (
						<span className="saue-option-price">
							{ priceLabel }
							{ isFlatFee && (
								<span className="saue-option-price__mode">{ ' ' }{ __( '(flat fee)', 'dhyan-product-options' ) }</span>
							) }
						</span>
					) }
				</span>
			</label>
			{ field.description && (
				<p className="saue-field__description">{ field.description }</p>
			) }
			<FieldError error={ error } />
		</div>
	);
};

export default CheckboxField;
