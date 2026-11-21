import { useEffect, useState } from '@wordpress/element';
import { findProductForm } from '../utils/productForm';

const useVariationPrice = ( isVariable ) => {
	const [ variationId, setVariationId ] = useState( 0 );

	useEffect( () => {
		if ( ! isVariable ) {
			setVariationId( 0 );
			return undefined;
		}

		const form = findProductForm();

		if ( ! form ) {
			return undefined;
		}

		const classicForm = window.jQuery?.( form ).hasClass( 'variations_form' )
			? window.jQuery( form )
			: window.jQuery?.( form.querySelector( '.variations_form' ) );

		if ( classicForm?.length ) {
			const onFound = ( event, variation ) => {
				setVariationId( variation?.variation_id || 0 );
			};

			const onReset = () => {
				setVariationId( 0 );
			};

			classicForm.on( 'found_variation', onFound );
			classicForm.on( 'reset_data', onReset );

			return () => {
				classicForm.off( 'found_variation', onFound );
				classicForm.off( 'reset_data', onReset );
			};
		}

		const variationInput = form.querySelector( 'input[name="variation_id"]' );

		if ( ! variationInput ) {
			return undefined;
		}

		const sync = () => {
			setVariationId( parseInt( variationInput.value, 10 ) || 0 );
		};

		sync();

		variationInput.addEventListener( 'change', sync );
		variationInput.addEventListener( 'input', sync );

		const observer = new MutationObserver( sync );
		observer.observe( variationInput, {
			attributes: true,
			attributeFilter: [ 'value' ],
		} );

		return () => {
			variationInput.removeEventListener( 'change', sync );
			variationInput.removeEventListener( 'input', sync );
			observer.disconnect();
		};
	}, [ isVariable ] );

	return variationId;
};

export default useVariationPrice;
