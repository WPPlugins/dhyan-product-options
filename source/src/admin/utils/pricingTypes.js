/**
 * Price types for add-on fields.
 *
 * The core offers a fixed amount and a percentage of the product price.
 * Extensions add their own types through the `saue.admin.pricingTypeOptions`
 * and `saue.admin.pricingTypeHelp` hooks (see ../extensionPoints.js).
 */
import { applyFilters } from '@wordpress/hooks';
import { __ } from '@wordpress/i18n';
import { ADMIN_HOOKS } from '../extensionPoints';
import { formulaHint } from '../components/ui/ProHint';

export const PRICING_TYPE_OPTIONS = [
	{ label: __( 'Fixed amount', 'dhyan-product-options' ), value: 'fixed' },
	{ label: __( 'Percentage of product price', 'dhyan-product-options' ), value: 'percentage' },
];

/**
 * @param {string} pricingType Price type saved on the field.
 * @param {Object} [field]     The field being edited.
 * @return {Array} Options for the Price type select.
 */
export function pricingTypeOptions( pricingType, field = {} ) {
	return applyFilters(
		ADMIN_HOOKS.pricingTypeOptions,
		[ ...PRICING_TYPE_OPTIONS ],
		{ pricingType, field }
	);
}

/**
 * Help text for the Price type select, or undefined when nothing to explain.
 * Without Pro the default is onboarding's Pro hint 1 (only while Pro is
 * not active, so Pro's own `help ?? …` filter never sees it).
 *
 * @param {string} pricingType
 * @param {Object} [field]
 * @return {string|undefined}
 */
export function pricingTypeHelp( pricingType, field = {} ) {
	return applyFilters( ADMIN_HOOKS.pricingTypeHelp, formulaHint(), { pricingType, field } );
}
