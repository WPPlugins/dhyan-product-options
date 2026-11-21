import { __, sprintf } from '@wordpress/i18n';

const getValidationRules = ( field ) => {
	const settings = field?.settings || {};
	return settings.validation || {};
};

const getTextLength = ( value ) => {
	if ( typeof value !== 'string' ) {
		return String( value ?? '' ).length;
	}

	return value.length;
};

const validateFieldRules = ( field, value ) => {
	if ( ! [ 'text', 'textarea' ].includes( field?.type ) ) {
		return null;
	}

	const text = String( value ?? '' );

	if ( text.trim() === '' ) {
		return null;
	}

	const rules = getValidationRules( field );
	const label = field.label || __( 'This field', 'dhyan-product-options' );

	if ( rules.min_length != null && getTextLength( text ) < Number( rules.min_length ) ) {
		return sprintf(
			/* translators: 1: field label, 2: minimum number of characters. */
			__( '%1$s must be at least %2$s characters.', 'dhyan-product-options' ),
			label,
			rules.min_length
		);
	}

	if ( rules.max_length != null && Number( rules.max_length ) > 0 && getTextLength( text ) > Number( rules.max_length ) ) {
		return sprintf(
			/* translators: 1: field label, 2: maximum number of characters. */
			__( '%1$s must be no more than %2$s characters.', 'dhyan-product-options' ),
			label,
			rules.max_length
		);
	}

	if ( rules.format === 'email' ) {
		const emailPattern = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;

		if ( ! emailPattern.test( text ) ) {
			/* translators: %s: field label */
			return sprintf( __( '%s must be a valid email address.', 'dhyan-product-options' ), label );
		}
	}

	if ( rules.format === 'numeric' && ! /^-?\d+$/.test( text ) ) {
		/* translators: %s: field label */
		return sprintf( __( '%s must be a whole number.', 'dhyan-product-options' ), label );
	}

	if ( rules.format === 'decimal' && Number.isNaN( Number( text ) ) ) {
		/* translators: %s: field label */
		return sprintf( __( '%s must be a number.', 'dhyan-product-options' ), label );
	}

	if ( rules.pattern ) {
		try {
			const regex = new RegExp( rules.pattern, 'u' );

			if ( ! regex.test( text ) ) {
				/* translators: %s: field label */
					return sprintf( __( '%s format is invalid.', 'dhyan-product-options' ), label );
			}
		} catch ( error ) {
			return null;
		}
	}

	return null;
};

export default validateFieldRules;
