export const findProductForm = () => (
	document.querySelector( 'form.cart' )
	|| document.querySelector( '.wp-block-woocommerce-add-to-cart-with-options form' )
	|| document.querySelector( '.wc-block-add-to-cart-form form' )
	|| document.querySelector( '.wp-block-add-to-cart-form form' )
);

export const ensureMountInsideForm = () => {
	const rootEl = document.getElementById( 'saue-addon-root' );
	const form = findProductForm();

	if ( ! rootEl || ! form || form.contains( rootEl ) ) {
		return form;
	}

	form.insertBefore( rootEl, form.firstChild );

	return form;
};

/**
 * Group context an extension rendered into the form as hidden saue_ab[id]
 * inputs (Pro: the A/B variant per test). Forwarded to the Store API as is:
 * the core does not know what the values mean, and the server's group
 * resolver checks them (Pro: AbTestResolver::sanitizeContext() keeps only
 * a/b). Values are only trimmed and length-capped here.
 *
 * @param {HTMLFormElement|null} form
 * @return {Object<string, string>}
 */
export const collectGroupContext = ( form = findProductForm() ) => {
	const context = {};

	if ( ! form ) {
		return context;
	}

	form.querySelectorAll( '[name^="saue_ab"]' ).forEach( ( input ) => {
		const match = ( input.getAttribute( 'name' ) || '' ).match( /^saue_ab\[(\d+)\]$/ );
		const value = String( input.value || '' ).trim().slice( 0, 64 );

		if ( match && value !== '' ) {
			context[ match[ 1 ] ] = value;
		}
	} );

	return context;
};

export const collectAddonValues = ( form = findProductForm() ) => {
	const values = {};

	if ( ! form ) {
		return values;
	}

	form.querySelectorAll( '[name^="saue_addons"]' ).forEach( ( input ) => {
		const name = input.getAttribute( 'name' ) || '';
		const match = name.match( /^saue_addons\[(\d+)\](\[\])?$/ );

		if ( ! match ) {
			return;
		}

		const fieldId = match[ 1 ];
		const isArray = Boolean( match[ 2 ] );

		// A collapsed accordion group posts its checkbox_group selections as
		// saue_addons[id][] entries that aren't checkboxes, so collect by name.
		if ( isArray ) {
			if ( ! Array.isArray( values[ fieldId ] ) ) {
				values[ fieldId ] = [];
			}

			if ( input.type !== 'checkbox' || input.checked ) {
				values[ fieldId ].push( input.value );
			}

			return;
		}

		if ( input.type === 'checkbox' ) {
			if ( input.checked ) {
				values[ fieldId ] = input.value;
			} else if ( ! ( fieldId in values ) ) {
				values[ fieldId ] = '0';
			}

			return;
		}

		if ( input.type === 'radio' ) {
			if ( input.checked ) {
				values[ fieldId ] = input.value;
			}

			return;
		}

		values[ fieldId ] = input.value;
	} );

	return values;
};
