import { TextControl } from '@wordpress/components';
import { __ } from '@wordpress/i18n';
import FormField from '../ui/FormField';

const defaultCustomPriceSettings = () => ( {
	min_price: '',
	max_price: '',
} );

const CustomPriceSettings = ( { field, onChange } ) => {
	if ( field.type !== 'custom_price' ) {
		return null;
	}

	const customPrice = {
		...defaultCustomPriceSettings(),
		...( field.settings?.custom_price || {} ),
	};

	const updateCustomPriceSetting = ( key, value ) => {
		onChange( {
			...field,
			settings: {
				...( field.settings || {} ),
				custom_price: {
					...customPrice,
					[ key ]: value,
				},
			},
		} );
	};

	return (
		<div className="saue-custom-price-settings">
			<p className="saue-validation-rules__title">{ __( 'Customer price limits', 'dhyan-product-options' ) }</p>
			<p className="saue-validation-rules__help">
				{ __( 'Customers enter their own amount. Leave limits empty for no restriction.', 'dhyan-product-options' ) }
			</p>
			<div className="saue-form-grid saue-form-grid--2">
				<FormField>
					<TextControl
						label={ __( 'Minimum amount', 'dhyan-product-options' ) }
						type="number"
						min={ 0 }
						step="0.01"
						value={ customPrice.min_price === null || customPrice.min_price === undefined ? '' : String( customPrice.min_price ) }
						onChange={ ( value ) => updateCustomPriceSetting( 'min_price', value ) }
					/>
				</FormField>
				<FormField>
					<TextControl
						label={ __( 'Maximum amount', 'dhyan-product-options' ) }
						type="number"
						min={ 0 }
						step="0.01"
						value={ customPrice.max_price === null || customPrice.max_price === undefined ? '' : String( customPrice.max_price ) }
						onChange={ ( value ) => updateCustomPriceSetting( 'max_price', value ) }
					/>
				</FormField>
			</div>
		</div>
	);
};

export default CustomPriceSettings;
