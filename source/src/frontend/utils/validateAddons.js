import { __, sprintf } from '@wordpress/i18n';
import { filterVisibleGroups } from './evaluateConditions';
import validateFieldRules from './validateFieldRules';
import isFieldRequired from './fieldRequired';

const isTruthy = ( value ) => {
	if ( typeof value === 'boolean' ) {
		return value;
	}

	const normalized = String( value ?? '' ).trim().toLowerCase();

	return ! [ '', '0', 'false', 'no', 'off' ].includes( normalized );
};

const isRequired = isFieldRequired;

const requiredMessage = ( label ) =>
	/* translators: %s: field label */
	sprintf( __( '%s is required.', 'dhyan-product-options' ), label );

const validateOptionValue = ( field, value ) => {
	const selected = String( value ?? '' ).trim();

	if ( selected === '' ) {
		return null;
	}

	const allowed = ( field.options || [] ).map( ( option ) => String( option.value ?? '' ) );

	if ( allowed.length > 0 && ! allowed.includes( selected ) ) {
		return sprintf(
			/* translators: %s: field label */
			__( 'Invalid option selected for %s.', 'dhyan-product-options' ),
			field.label || __( 'this field', 'dhyan-product-options' )
		);
	}

	return null;
};

const validateField = ( field, value ) => {
	const label = field.label || __( 'This field', 'dhyan-product-options' );

	if ( field.type === 'checkbox_group' ) {
		const selected = Array.isArray( value ) ? value : [];

		if ( isRequired( field ) && selected.length === 0 ) {
			return requiredMessage( label );
		}

		for ( const item of selected ) {
			const optionError = validateOptionValue( field, item );

			if ( optionError ) {
				return optionError;
			}
		}

		return null;
	}

	if ( [ 'radio', 'dropdown', 'image_select' ].includes( field.type ) ) {
		const optionError = validateOptionValue( field, value );

		if ( optionError ) {
			return optionError;
		}

		if ( isRequired( field ) && String( value ?? '' ).trim() === '' ) {
			return requiredMessage( label );
		}

		return null;
	}

	if ( field.type === 'checkbox' ) {
		if ( isRequired( field ) && ! isTruthy( value ) ) {
			return requiredMessage( label );
		}

		return null;
	}

	if ( field.type === 'file' ) {
		const token = String( value ?? '' ).trim();

		if ( isRequired( field ) && token === '' ) {
			return requiredMessage( label );
		}

		return null;
	}

	if ( field.type === 'custom_price' ) {
		const text = String( value ?? '' ).trim();
		const currency = window.SAUE_DATA?.currency || '';

		if ( isRequired( field ) && text === '' ) {
			return requiredMessage( label );
		}

		if ( text === '' ) {
			return null;
		}

		const amount = parseFloat( text );

		if ( Number.isNaN( amount ) || amount <= 0 ) {
			/* translators: %s: field label */
			return sprintf( __( '%s must be a valid amount.', 'dhyan-product-options' ), label );
		}

		const settings = field.settings?.custom_price || {};
		const min = settings.min_price !== '' && settings.min_price != null ? parseFloat( settings.min_price ) : null;
		const max = settings.max_price !== '' && settings.max_price != null ? parseFloat( settings.max_price ) : null;

		if ( min !== null && ! Number.isNaN( min ) && amount < min ) {
			return sprintf(
				/* translators: 1: field label, 2: minimum amount */
				__( '%1$s must be at least %2$s.', 'dhyan-product-options' ),
				label,
				`${ currency }${ min.toFixed( 2 ) }`
			);
		}

		if ( max !== null && ! Number.isNaN( max ) && amount > max ) {
			return sprintf(
				/* translators: 1: field label, 2: maximum amount */
				__( '%1$s must be no more than %2$s.', 'dhyan-product-options' ),
				label,
				`${ currency }${ max.toFixed( 2 ) }`
			);
		}

		return null;
	}

	if ( [ 'text', 'textarea', 'date' ].includes( field.type ) ) {
		const text = String( value ?? '' ).trim();

		if ( isRequired( field ) && text === '' ) {
			return requiredMessage( label );
		}

		return validateFieldRules( field, value );
	}

	if ( isRequired( field ) && String( value ?? '' ).trim() === '' ) {
		return requiredMessage( label );
	}

	return null;
};

export const validateAddonFields = ( groups, selectedAddons ) => {
	const errors = {};
	const visibleGroups = filterVisibleGroups( groups, selectedAddons );

	visibleGroups.forEach( ( group ) => {
		( group.fields || [] ).forEach( ( field ) => {
			const message = validateField( field, selectedAddons[ field.id ] );

			if ( message ) {
				errors[ field.id ] = message;
			}
		} );
	} );

	return errors;
};

export default validateAddonFields;
