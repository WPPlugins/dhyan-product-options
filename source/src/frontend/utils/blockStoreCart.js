import { collectGroupContext, collectAddonValues } from './productForm';

let installed = false;

const isStoreCartRequest = ( url ) => {
	if ( typeof url !== 'string' ) {
		return false;
	}

	return url.includes( '/wc/store/v1/cart/add-item' ) || url.includes( '/wc/store/v1/cart/items' );
};

export const mergeAddonsIntoBody = ( body ) => {
	const addons = collectAddonValues();
	const groupContext = collectGroupContext();
	const hasAddons = Object.keys( addons ).length > 0;
	const hasContext = Object.keys( groupContext ).length > 0;

	if ( ! hasAddons && ! hasContext ) {
		return body;
	}

	if ( typeof body === 'string' && body !== '' ) {
		try {
			const parsed = JSON.parse( body );

			if ( hasAddons ) {
				parsed.saue_addons = addons;
			}

			// Extension group context (Pro: the A/B variant the shopper saw).
			if ( hasContext ) {
				parsed.saue_ab = groupContext;
			}

			return JSON.stringify( parsed );
		} catch {
			return body;
		}
	}

	if ( body instanceof FormData ) {
		Object.entries( groupContext ).forEach( ( [ key, value ] ) => {
			body.append( `saue_ab[${ key }]`, value );
		} );

		Object.entries( addons ).forEach( ( [ fieldId, value ] ) => {
			if ( Array.isArray( value ) ) {
				value.forEach( ( item ) => body.append( `saue_addons[${ fieldId }][]`, item ) );
				return;
			}

			body.append( `saue_addons[${ fieldId }]`, String( value ) );
		} );

		return body;
	}

	return body;
};

export const installBlockStoreCartBridge = () => {
	if ( installed || typeof window.fetch !== 'function' ) {
		return;
	}

	installed = true;
	const originalFetch = window.fetch.bind( window );

	window.fetch = async ( input, init = {} ) => {
		const url = typeof input === 'string' ? input : input?.url;

		if ( ! isStoreCartRequest( url ) ) {
			return originalFetch( input, init );
		}

		const nextInit = { ...init };

		if ( nextInit.body ) {
			nextInit.body = mergeAddonsIntoBody( nextInit.body );
		}

		return originalFetch( input, nextInit );
	};
};

export default installBlockStoreCartBridge;
