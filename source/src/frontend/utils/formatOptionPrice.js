import { applyFilters } from '@wordpress/hooks';
import { FRONTEND_HOOKS } from '../extensionPoints';

export const getOptionPricingRule = ( field, optionValue ) => (
	( field.pricing || [] ).find( ( row ) => row.option_value === optionValue )
);

export const getFieldPricingType = ( field ) => field.pricing?.[ 0 ]?.pricing_type || 'fixed';

export const isFlatFeeRule = ( rule ) => rule?.quantity_mode === 'flat';

export const formatOptionPrice = ( rule, currency = '' ) => {
	if ( ! rule ) {
		return null;
	}

	// An extension's price type (Pro: formula) labels its own rules.
	const extensionLabel = applyFilters( FRONTEND_HOOKS.optionPriceLabel, undefined, rule, currency );

	if ( extensionLabel !== undefined ) {
		return extensionLabel;
	}

	const price = parseFloat( rule.price );

	if ( Number.isNaN( price ) || price <= 0 ) {
		return null;
	}

	if ( rule.pricing_type === 'percentage' ) {
		return `+${ price }%`;
	}

	return `+${ currency }${ price.toFixed( 2 ) }`;
};

export default formatOptionPrice;
