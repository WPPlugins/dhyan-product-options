/**
 * What this site can price and show (D-14A S4, owner decisions B and C).
 *
 * The server sends `SAUE_ADMIN.supported` with the registered price types,
 * group setting keys and layouts. A field priced with a type that is not in
 * the list (formula while Dhyan Product Options Pro is off) is shown locked: the
 * server keeps its stored price rows, and the group stays hidden from
 * shoppers until the type is available again. Without the data (an older
 * server) everything counts as supported, as before.
 */

const supported = () =>
	( typeof window !== 'undefined' && window.SAUE_ADMIN?.supported ) || null;

const hasContent = ( value ) => {
	if ( Array.isArray( value ) ) {
		return value.some( hasContent );
	}

	if ( value && typeof value === 'object' ) {
		return Object.values( value ).some( hasContent );
	}

	return ! ( value === null || value === undefined || value === false || value === '' || value === 0 );
};

/**
 * @param {string} pricingType
 * @return {boolean} Whether this site can evaluate the price type.
 */
export function isPriceTypeSupported( pricingType ) {
	const data = supported();

	if ( ! data || ! Array.isArray( data.priceTypes ) || ! pricingType ) {
		return true;
	}

	return data.priceTypes.includes( pricingType );
}

/**
 * Group settings this site cannot apply.
 *
 * @param {Object} settings Group settings as stored.
 * @return {{ hidden: string[], layout: string|null }} `hidden`: setting keys
 *         that hide the group from shoppers here; `layout`: a layout shown as
 *         stacked here, or null.
 */
export function unsupportedGroupSettings( settings = {} ) {
	const data = supported();
	const result = { hidden: [], layout: null };

	if ( ! data || ! Array.isArray( data.groupSettings ) || ! settings || typeof settings !== 'object' ) {
		return result;
	}

	Object.keys( settings ).forEach( ( key ) => {
		if ( ! data.groupSettings.includes( key ) && hasContent( settings[ key ] ) ) {
			result.hidden.push( key );
		}
	} );

	const layout = settings.display?.layout;

	if ( layout && Array.isArray( data.layouts ) && ! data.layouts.includes( layout ) ) {
		result.layout = layout;
	}

	return result;
}
