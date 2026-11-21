import { __, sprintf } from '@wordpress/i18n';
import FieldLabel from '../FieldLabel';
import FieldError from '../FieldError';
import isFieldRequired from '../../utils/fieldRequired';

const formatMoneyHint = ( amount, currency ) => {
	if ( amount === '' || amount === null || amount === undefined ) {
		return null;
	}

	const parsed = parseFloat( amount );

	if ( Number.isNaN( parsed ) ) {
		return null;
	}

	return `${ currency }${ parsed.toFixed( 2 ) }`;
};

const CustomPriceField = ( { field, value, onChange, error } ) => {
	const inputId = `saue-field-${ field.id }`;
	const required = isFieldRequired( field );
	const currency = window.SAUE_DATA?.currency || '';
	const settings = field.settings?.custom_price || {};
	const minPrice = settings.min_price !== '' && settings.min_price != null ? parseFloat( settings.min_price ) : null;
	const maxPrice = settings.max_price !== '' && settings.max_price != null ? parseFloat( settings.max_price ) : null;
	const quantityMode = field.pricing?.[ 0 ]?.quantity_mode || 'per_quantity';
	const minHint = formatMoneyHint( settings.min_price, currency );
	const maxHint = formatMoneyHint( settings.max_price, currency );

	let rangeHint = '';

	if ( minHint && maxHint ) {
		rangeHint = sprintf(
			/* translators: 1: minimum amount, 2: maximum amount (both with currency symbol). */
			__( 'Enter an amount between %1$s and %2$s.', 'dhyan-product-options' ),
			minHint,
			maxHint
		);
	} else if ( minHint ) {
		/* translators: %s: minimum amount with currency symbol. */
		rangeHint = sprintf( __( 'Minimum amount: %s.', 'dhyan-product-options' ), minHint );
	} else if ( maxHint ) {
		/* translators: %s: maximum amount with currency symbol. */
		rangeHint = sprintf( __( 'Maximum amount: %s.', 'dhyan-product-options' ), maxHint );
	}

	return (
		<div className={ `saue-field saue-field--custom-price${ required ? ' saue-field--required' : '' }${ error ? ' saue-field--error' : '' }` }>
			<FieldLabel label={ field.label } required={ required } htmlFor={ inputId } />
			{ field.description && (
				<p className="saue-field__description">{ field.description }</p>
			) }
			<div className="saue-custom-price__input-wrap">
				{ currency && <span className="saue-custom-price__currency">{ currency }</span> }
				<input
					id={ inputId }
					className="saue-field__control saue-custom-price__input"
					type="number"
					name={ `saue_addons[${ field.id }]` }
					value={ value || '' }
					placeholder={ field.placeholder || '0.00' }
					min={ minPrice ?? 0 }
					max={ maxPrice ?? undefined }
					step="0.01"
					required={ required }
					aria-required={ required }
					aria-invalid={ Boolean( error ) }
					onChange={ ( event ) => onChange( event.target.value ) }
				/>
			</div>
			{ rangeHint && (
				<p className="saue-field__description">{ rangeHint }</p>
			) }
			{ quantityMode === 'flat' && (
				<p className="saue-field__description saue-field__description--muted">
					{ __( 'Charged once per cart line, regardless of product quantity.', 'dhyan-product-options' ) }
				</p>
			) }
			<FieldError error={ error } />
		</div>
	);
};

export default CustomPriceField;
