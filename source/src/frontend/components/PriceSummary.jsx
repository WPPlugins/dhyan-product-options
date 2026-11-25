import { useEffect, useMemo, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { sauePublicFetch } from '../utils/api';
import { filterVisibleGroups } from '../utils/evaluateConditions';

const PriceSummary = ( {
	productId,
	variationId = 0,
	isVariable = false,
	quantity = 1,
	addonGroups = [],
	selectedAddons,
} ) => {
	const [ priceData, setPriceData ] = useState( null );
	const [ loading, setLoading ] = useState( false );

	const visibleAddons = useMemo( () => {
		const visibleGroups = filterVisibleGroups( addonGroups, selectedAddons );
		const visibleIds = new Set();

		visibleGroups.forEach( ( group ) => {
			( group.fields || [] ).forEach( ( field ) => {
				if ( field.id ) {
					visibleIds.add( field.id );
				}
			} );
		} );

		const filtered = {};

		Object.entries( selectedAddons ).forEach( ( [ fieldId, value ] ) => {
			const id = parseInt( fieldId, 10 );

			if ( visibleIds.has( id ) ) {
				filtered[ id ] = value;
			}
		} );

		return filtered;
	}, [ addonGroups, selectedAddons ] );

	// A variable product has no price until the shopper picks a variation;
	// pricing the cheapest one would show a total for something not chosen.
	const awaitingVariation = isVariable && variationId <= 0;

	useEffect( () => {
		if ( awaitingVariation || Object.keys( visibleAddons ).length === 0 ) {
			setPriceData( null );
			return undefined;
		}

		const controller = new AbortController();
		const timeout = setTimeout( async () => {
			setLoading( true );

			try {
				const data = await sauePublicFetch( {
					path: '/saue/v1/price-preview',
					method: 'POST',
					data: {
						product_id: productId,
						variation_id: variationId,
						addons: visibleAddons,
						quantity,
					},
					signal: controller.signal,
				} );

				if ( typeof data?.addons_total === 'undefined' ) {
					setPriceData( null );
					return;
				}

				setPriceData( data );
			} catch ( error ) {
				if ( error.name !== 'AbortError' ) {
					// eslint-disable-next-line no-console
					console.error( 'Price preview failed', error );
				}
			} finally {
				setLoading( false );
			}
		}, 300 );

		return () => {
			clearTimeout( timeout );
			controller.abort();
		};
	}, [ productId, variationId, quantity, visibleAddons, awaitingVariation ] );

	if ( awaitingVariation || ( ! priceData && ! loading ) ) {
		return null;
	}

	const currency = window.SAUE_DATA?.currency || '';

	return (
		<div className="saue-price-summary">
			{ loading ? (
				<span>{ __( 'Calculating price…', 'dhyan-product-options' ) }</span>
			) : (
				<>
					<span className="saue-price-summary__addons">
						{ sprintf(
							/* translators: %s: add-ons total with currency symbol. */
							__( 'Add-ons: %s', 'dhyan-product-options' ),
							`${ currency }${ priceData.addons_total }`
						) }
					</span>
					<span className="saue-price-summary__total">
						{ sprintf(
							/* translators: %s: total price with currency symbol. */
							__( 'Total: %s', 'dhyan-product-options' ),
							`${ currency }${ priceData.total }`
						) }
					</span>
				</>
			) }
		</div>
	);
};

export default PriceSummary;
