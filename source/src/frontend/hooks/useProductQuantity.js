import { useEffect, useState } from '@wordpress/element';
import { findProductForm } from '../utils/productForm';

const useProductQuantity = () => {
	const [ quantity, setQuantity ] = useState( 1 );

	useEffect( () => {
		const form = findProductForm();

		if ( ! form ) {
			return undefined;
		}

		const input = form.querySelector( 'input.qty' )
			|| form.querySelector( '.wc-block-components-quantity-selector__input' );

		if ( ! input ) {
			return undefined;
		}

		const sync = () => {
			setQuantity( Math.max( 1, parseInt( input.value, 10 ) || 1 ) );
		};

		sync();
		input.addEventListener( 'change', sync );
		input.addEventListener( 'input', sync );

		return () => {
			input.removeEventListener( 'change', sync );
			input.removeEventListener( 'input', sync );
		};
	}, [] );

	return quantity;
};

export default useProductQuantity;
