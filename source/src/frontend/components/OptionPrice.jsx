import { __ } from '@wordpress/i18n';
import { formatOptionPrice, getOptionPricingRule, isFlatFeeRule } from '../utils/formatOptionPrice';

const OptionPrice = ( { field, optionValue } ) => {
	const currency = window.SAUE_DATA?.currency || '';
	const rule = getOptionPricingRule( field, optionValue );
	const label = formatOptionPrice( rule, currency );

	if ( ! label ) {
		return null;
	}

	return (
		<span className="saue-option-price">
			{ label }
			{ isFlatFeeRule( rule ) && (
				<span className="saue-option-price__mode">{ ' ' }{ __( '(flat fee)', 'dhyan-product-options' ) }</span>
			) }
		</span>
	);
};

export default OptionPrice;
