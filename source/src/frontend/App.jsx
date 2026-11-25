import { useEffect, useMemo, useRef, useState } from '@wordpress/element';
import { applyFilters, doAction } from '@wordpress/hooks';
import AddOnGroup from './components/AddOnGroup';
import PriceSummary from './components/PriceSummary';
import useProductQuantity from './hooks/useProductQuantity';
import useVariationPrice from './hooks/useVariationPrice';
import { filterVisibleGroups } from './utils/evaluateConditions';
import { validateAddonFields } from './utils/validateAddons';
import { findProductForm } from './utils/productForm';
import { findFieldElement, firstErrorFieldId } from './utils/fieldFocus';
import { FRONTEND_HOOKS } from './extensionPoints';

const App = ( { config } ) => {
	const saueData = window.SAUE_DATA || {};
	const isVariable = Boolean( config.isVariable ?? saueData.isVariable );
	const [ selectedAddons, setSelectedAddons ] = useState( {} );
	const [ fieldErrors, setFieldErrors ] = useState( {} );
	// Group layout state (Pro: which accordion groups are open) lives here
	// rather than in AddOnGroup so a blocked add-to-cart can reveal the
	// groups whose fields need attention. Only layouts read it.
	const [ groupUi, setGroupUi ] = useState( {} );
	const [ focusRequest, setFocusRequest ] = useState( null );
	const wrapperRef = useRef( null );
	const quantity = useProductQuantity();
	const variationId = useVariationPrice( isVariable );

	// Built once per mount (Pro: the A/B variant this visitor keeps; the
	// server sends both groups of a test so cached pages stay shared).
	const [ extensionContext ] = useState(
		() => applyFilters( FRONTEND_HOOKS.context, {}, config.addonGroups || [], config )
	);
	const addonGroups = useMemo(
		() => applyFilters( FRONTEND_HOOKS.groups, config.addonGroups || [], extensionContext ),
		[ config.addonGroups, extensionContext ]
	);
	const hiddenInputs = useMemo(
		() => applyFilters( FRONTEND_HOOKS.hiddenInputs, [], extensionContext ),
		[ extensionContext ]
	);

	const groupsById = useMemo( () => {
		const byId = {};

		addonGroups.forEach( ( group ) => {
			byId[ group.id ] = group;
		} );

		return byId;
	}, [ addonGroups ] );

	const visibleGroups = useMemo(
		() => filterVisibleGroups( addonGroups, selectedAddons ),
		[ addonGroups, selectedAddons ]
	);

	const fieldTypes = useMemo( () => {
		const types = {};

		addonGroups.forEach( ( group ) => {
			( group.fields || [] ).forEach( ( field ) => {
				types[ field.id ] = field.type;
			} );
		} );

		return types;
	}, [ addonGroups ] );

	useEffect( () => {
		addonGroups.forEach( ( group ) => {
			doAction( FRONTEND_HOOKS.event, {
				event_type: 'addon_view',
				product_id: config.productId,
				group_id: group.id,
			}, { group } );
		} );
	}, [ config.productId, addonGroups ] );

	useEffect( () => {
		const form = findProductForm();

		if ( ! form ) {
			return undefined;
		}

		// A layout may leave a group's fields unrendered (a collapsed accordion),
		// so the errored field may not exist yet: let the layout reveal it, then
		// focus the field once that render has committed (the focusRequest
		// effect below).
		const showErrors = ( errors ) => {
			setFieldErrors( errors );
			setGroupUi( ( prev ) => applyFilters( FRONTEND_HOOKS.revealErrors, prev, visibleGroups, errors ) );
			setFocusRequest( { fieldId: firstErrorFieldId( visibleGroups, errors ) } );
		};

		const handleSubmit = ( event ) => {
			const errors = validateAddonFields( addonGroups, selectedAddons );

			if ( Object.keys( errors ).length === 0 ) {
				setFieldErrors( {} );
				return;
			}

			event.preventDefault();
			event.stopImmediatePropagation();
			showErrors( errors );
		};

		const handleBlockAddToCart = ( event ) => {
			const button = event.target.closest(
				'.wp-block-woocommerce-add-to-cart-with-options .wc-block-components-product-button__button, .wc-block-add-to-cart-form .single_add_to_cart_button'
			);

			if ( ! button || button.disabled ) {
				return;
			}

			const errors = validateAddonFields( addonGroups, selectedAddons );

			if ( Object.keys( errors ).length === 0 ) {
				setFieldErrors( {} );
				return;
			}

			event.preventDefault();
			event.stopImmediatePropagation();
			showErrors( errors );
		};

		form.addEventListener( 'submit', handleSubmit, true );
		document.addEventListener( 'click', handleBlockAddToCart, true );

		return () => {
			form.removeEventListener( 'submit', handleSubmit, true );
			document.removeEventListener( 'click', handleBlockAddToCart, true );
		};
	}, [ addonGroups, selectedAddons, visibleGroups ] );

	useEffect( () => {
		if ( ! focusRequest ) {
			return;
		}

		setFocusRequest( null );

		if ( focusRequest.fieldId === null ) {
			return;
		}

		const firstField = findFieldElement( focusRequest.fieldId, wrapperRef.current || document );

		firstField?.focus?.( { preventScroll: true } );
		firstField?.scrollIntoView?.( { behavior: 'smooth', block: 'center' } );
	}, [ focusRequest ] );

	const handleChange = ( fieldId, value, groupId ) => {
		setSelectedAddons( ( prev ) => ( {
			...prev,
			[ fieldId ]: value,
		} ) );

		setFieldErrors( ( prev ) => {
			if ( ! prev[ fieldId ] ) {
				return prev;
			}

			const next = { ...prev };
			delete next[ fieldId ];
			return next;
		} );

		const hasValue = Array.isArray( value ) ? value.length > 0 : Boolean( value );

		doAction( FRONTEND_HOOKS.event, {
			event_type: hasValue ? 'addon_select' : 'addon_deselect',
			product_id: config.productId,
			group_id: groupId,
			field_id: fieldId,
			option_value: Array.isArray( value ) ? value.join( ',' ) : String( value ),
		}, { group: groupsById[ groupId ], fieldType: fieldTypes[ fieldId ] } );
	};

	return (
		<div className="saue-addon-wrapper" ref={ wrapperRef } onBlur={ () => doAction( FRONTEND_HOOKS.fieldsBlurred ) }>
			{ hiddenInputs.map( ( { name, value } ) => (
				<input key={ name } type="hidden" name={ name } value={ value } />
			) ) }
			{ visibleGroups.map( ( group ) => (
				<AddOnGroup
					key={ group.id }
					group={ group }
					selectedAddons={ selectedAddons }
					fieldErrors={ fieldErrors }
					uiState={ groupUi }
					setUiState={ setGroupUi }
					onChange={ ( fieldId, value ) => handleChange( fieldId, value, group.id ) }
				/>
			) ) }
			<PriceSummary
				productId={ config.productId }
				variationId={ variationId }
				isVariable={ isVariable }
				quantity={ quantity }
				addonGroups={ addonGroups }
				selectedAddons={ selectedAddons }
			/>
		</div>
	);
};

export default App;
