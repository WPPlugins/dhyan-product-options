/**
 * Where an add-on group appears, as the admin app reads and sends it.
 *
 * Free 1.1.0 (P3 and onboarding W4, approved 2026-11-25): a group is shown on
 * one or more products, one or more categories, or all products, and the
 * choice is always explicit. The server checks every save
 * (includes/Addons/AssignmentRules.php); this file builds what the editor
 * sends, the shared inline wording, and the list labels and badges, so the
 * rules are tested without rendering the screens.
 */
import { __, _n, sprintf } from '@wordpress/i18n';

export const SCOPE_PRODUCT = 'product';
export const SCOPE_CATEGORY = 'category';
export const SCOPE_GLOBAL = 'global';

export const STATUS_OK = 'ok';
export const STATUS_STORE_WIDE_UNCONFIRMED = 'store_wide_unconfirmed';
export const STATUS_NEEDS_ASSIGNMENT = 'needs_assignment';

/** Server codes that mean "nothing chosen": shown as the inline text, not the API message. */
export const TARGET_CODES = [ 'saue_assignment_target_required', 'saue_assignments_required' ];

/** Read-only keys the server adds; never sent back. */
const READ_ONLY_KEYS = [ 'assignment_status', 'effective_scope', 'target_id' ];

/** Options of the "Shown on" select, in the order of onboarding §5 S3 / P3 §5.1. */
export const scopeOptions = () => [
	{ label: __( 'Specific product', 'dhyan-product-options' ), value: SCOPE_PRODUCT },
	{ label: __( 'Product category', 'dhyan-product-options' ), value: SCOPE_CATEGORY },
	{ label: __( 'All products', 'dhyan-product-options' ), value: SCOPE_GLOBAL },
];

const validTypes = [ SCOPE_PRODUCT, SCOPE_CATEGORY, SCOPE_GLOBAL ];

const assignmentsOf = ( group ) => ( Array.isArray( group?.assignments ) ? group.assignments : [] )
	.filter( ( item ) => item && validTypes.includes( item.target_type ) );

const hasGlobalRow = ( group ) => assignmentsOf( group ).some( ( item ) => item.target_type === SCOPE_GLOBAL );

/**
 * The group's status as the server reports it, or worked out the same way
 * (AssignmentRules::status()) when a group has not come from the server.
 *
 * @param {Object} group
 * @return {string} ok | store_wide_unconfirmed | needs_assignment
 */
export function assignmentStatus( group ) {
	if ( group?.assignment_status ) {
		return group.assignment_status;
	}

	if ( hasGlobalRow( group ) ) {
		return group.scope === SCOPE_GLOBAL ? STATUS_OK : STATUS_STORE_WIDE_UNCONFIRMED;
	}

	return assignmentsOf( group ).some( ( item ) => Number( item.target_id ) > 0 )
		? STATUS_OK
		: STATUS_NEEDS_ASSIGNMENT;
}

/** Store-wide on purpose: the scope says "global" and a global row exists. */
export const isConfirmedStoreWide = ( group ) => !! group && group.scope === SCOPE_GLOBAL && hasGlobalRow( group );

/** The storefront shows it on every product (confirmed or not). */
export const isStoreWide = ( group ) => hasGlobalRow( group );

/**
 * A new group: "Specific product" with nothing chosen yet (onboarding W4).
 *
 * @return {{scope: string, assignments: Array}}
 */
export const newGroupAssignment = () => ( { scope: SCOPE_PRODUCT, assignments: [] } );

/**
 * The group as the editor holds it. A group shown on every product without
 * having been confirmed (P3 L2) opens on "All products", which is what
 * shoppers see; saving it that way is the confirmation.
 *
 * @param {Object} group
 * @return {Object}
 */
export function editableGroup( group ) {
	if ( hasGlobalRow( group ) ) {
		return { ...group, scope: SCOPE_GLOBAL };
	}

	const firstType = assignmentsOf( group )[ 0 ]?.target_type;
	const scope = validTypes.includes( group?.scope ) && group.scope !== SCOPE_GLOBAL
		? group.scope
		: ( firstType || SCOPE_PRODUCT );

	return { ...group, scope };
}

/**
 * Assignments that match the chosen "Shown on" value.
 *
 * @param {Object} group Editor group.
 * @return {Array<{target_type: string, target_id: number|null}>}
 */
export function targetsFor( group ) {
	if ( group?.scope === SCOPE_GLOBAL ) {
		return [ { target_type: SCOPE_GLOBAL, target_id: null } ];
	}

	const seen = new Set();

	return assignmentsOf( group )
		.filter( ( item ) => item.target_type === group?.scope && Number( item.target_id ) > 0 )
		.map( ( item ) => ( { target_type: item.target_type, target_id: Number( item.target_id ) } ) )
		.filter( ( item ) => {
			if ( seen.has( item.target_id ) ) {
				return false;
			}
			seen.add( item.target_id );
			return true;
		} );
}

/** IDs chosen for the current scope (product or category). */
export const targetIds = ( group ) => targetsFor( group )
	.filter( ( item ) => item.target_id )
	.map( ( item ) => item.target_id );

/**
 * "Shown on" changed: keep the stored rows (switching back restores them);
 * the payload only takes rows of the chosen type.
 *
 * @param {Object} group
 * @param {string} scope
 * @return {Object}
 */
export const changeScope = ( group, scope ) => ( { ...group, scope } );

/**
 * The picker chose one product or category (or cleared it). Replaces the
 * rows of that type; rows of other types are dropped too, since a group is
 * shown on one kind of target.
 *
 * @param {Object}      group
 * @param {number|null} id
 * @return {Object}
 */
export function pickTarget( group, id ) {
	const targetId = Number( id ) > 0 ? Number( id ) : null;

	return {
		...group,
		assignments: targetId ? [ { target_type: group.scope, target_id: targetId } ] : [],
	};
}

/** Product or category scope with nothing chosen. */
export const missingTarget = ( group ) => group?.scope !== SCOPE_GLOBAL && targetsFor( group ).length === 0;

/**
 * The shared inline wording (onboarding §5 S3, P3 §5.1).
 *
 * @param {string} scope
 * @return {string|null}
 */
export function missingTargetText( scope ) {
	if ( scope === SCOPE_PRODUCT ) {
		return __( 'Choose a product, or change "Shown on" to a category or All products.', 'dhyan-product-options' );
	}

	if ( scope === SCOPE_CATEGORY ) {
		return __( 'Choose a category, or change "Shown on" to a product or All products.', 'dhyan-product-options' );
	}

	return null;
}

/**
 * A server error shown inline under the picker, or null when it belongs in
 * the error toast with its own message (P3 §5.1).
 *
 * @param {Object|null} error apiFetch error ({ code, message }).
 * @param {string}      scope
 * @return {string|null}
 */
export function inlineErrorFor( error, scope ) {
	return error && TARGET_CODES.includes( error.code ) ? missingTargetText( scope ) : null;
}

const withoutReadOnly = ( group ) => {
	const copy = { ...group };
	READ_ONLY_KEYS.forEach( ( key ) => delete copy[ key ] );
	return copy;
};

/**
 * Body of the editor's save: every stored row of the chosen type goes back
 * (P3 §5.4), and the scope sent matches them.
 *
 * @param {Object} group Editor group.
 * @return {Object}
 */
export const savePayload = ( group ) => ( {
	...withoutReadOnly( group ),
	scope: group.scope,
	assignments: targetsFor( group ),
} );

/**
 * Body of a status toggle or a reorder: no assignments and no scope, so the
 * server keeps what is stored (P3 rule U1). `confirmStoreWide` is the
 * "Show on all products" answer for a group that was store-wide by default.
 *
 * @param {Object}  group
 * @param {Object}  [changes]
 * @param {boolean} [confirmStoreWide]
 * @return {Object}
 */
export function keepAssignmentsPayload( group, changes = {}, confirmStoreWide = false ) {
	const payload = { ...withoutReadOnly( group ), ...changes };

	delete payload.assignments;
	delete payload.scope;

	if ( confirmStoreWide ) {
		payload.scope = SCOPE_GLOBAL;
		payload.assignments = [ { target_type: SCOPE_GLOBAL, target_id: null } ];
	}

	return payload;
}

/**
 * Ask "Show this group on every product?" before this save (P3 §5.2): saved
 * live on all products, and it was not live and store-wide on purpose before.
 *
 * @param {Object}      group    Editor group about to be saved.
 * @param {Object|null} original The group as last loaded, null when new.
 * @return {boolean}
 */
export function saveNeedsStoreWideConfirmation( group, original ) {
	if ( group?.scope !== SCOPE_GLOBAL || group?.status !== 'active' ) {
		return false;
	}

	return ! original || ! isConfirmedStoreWide( original ) || original.status !== 'active';
}

/**
 * What switching a group live from the list needs first.
 *
 * @param {Object}  group
 * @param {boolean} live
 * @return {string|null} 'needs_assignment', 'confirm' or null.
 */
export function toggleCheck( group, live ) {
	if ( ! live || group?.status === 'active' ) {
		return null;
	}

	if ( assignmentStatus( group ) === STATUS_NEEDS_ASSIGNMENT ) {
		return STATUS_NEEDS_ASSIGNMENT;
	}

	return isStoreWide( group ) ? 'confirm' : null;
}

/** Error toast for switching an unassigned group live (P3 §5.3). */
export const needsAssignmentToggleText = ( name ) => sprintf(
	/* translators: %s: add-on group name. */
	__( '“%s” has no product or category yet. Open it and choose where it appears before making it live.', 'dhyan-product-options' ),
	name
);

/** Texts of the "All products" confirmation (P3 §5.2). */
export const storeWideConfirmTexts = ( name ) => ( {
	title: __( 'Show this group on every product?', 'dhyan-product-options' ),
	message: sprintf(
		/* translators: %s: add-on group name. */
		__( '“%s” will appear on every product page in your store, including products you add later. Shoppers will see its fields and prices everywhere.', 'dhyan-product-options' ),
		name
	),
	confirmLabel: __( 'Show on all products', 'dhyan-product-options' ),
	cancelLabel: __( 'Go back', 'dhyan-product-options' ),
} );

/**
 * Product and category IDs used by these groups, to look their names up.
 *
 * @param {Array} groups
 * @return {{products: number[], categories: number[]}}
 */
export function idsToName( groups ) {
	const products = new Set();
	const categories = new Set();

	( groups || [] ).forEach( ( group ) => assignmentsOf( group ).forEach( ( item ) => {
		const id = Number( item.target_id );

		if ( id > 0 && item.target_type === SCOPE_PRODUCT ) {
			products.add( id );
		} else if ( id > 0 && item.target_type === SCOPE_CATEGORY ) {
			categories.add( id );
		}
	} ) );

	return { products: [ ...products ], categories: [ ...categories ] };
}

const nameOf = ( names, type, id ) => names?.[ type ]?.[ id ]?.label || `#${ id }`;

/**
 * The list's "Shown on" text, from the assignment rows (P3 §5.3).
 *
 * @param {Object} group
 * @param {Object} [names] { product: { [id]: { label, url } }, category: { … } }
 * @return {string}
 */
export function shownOnLabel( group, names = {} ) {
	if ( hasGlobalRow( group ) ) {
		return __( 'All products', 'dhyan-product-options' );
	}

	const products = assignmentsOf( group ).filter( ( item ) => item.target_type === SCOPE_PRODUCT && Number( item.target_id ) > 0 );
	const categories = assignmentsOf( group ).filter( ( item ) => item.target_type === SCOPE_CATEGORY && Number( item.target_id ) > 0 );

	if ( products.length === 1 ) {
		return sprintf( /* translators: %s: product name. */ __( 'Product: %s', 'dhyan-product-options' ), nameOf( names, SCOPE_PRODUCT, products[ 0 ].target_id ) );
	}

	if ( products.length > 1 ) {
		return sprintf( /* translators: %d: number of products. */ _n( '%d product', '%d products', products.length, 'dhyan-product-options' ), products.length );
	}

	if ( categories.length === 1 ) {
		return sprintf( /* translators: %s: product category name. */ __( 'Category: %s', 'dhyan-product-options' ), nameOf( names, SCOPE_CATEGORY, categories[ 0 ].target_id ) );
	}

	if ( categories.length > 1 ) {
		return sprintf( /* translators: %d: number of product categories. */ _n( '%d category', '%d categories', categories.length, 'dhyan-product-options' ), categories.length );
	}

	return '—';
}

/**
 * The list badge for a group that needs a look, or null (P3 §5.3).
 *
 * @param {Object} group
 * @return {{status: string, label: string}|null}
 */
export function assignmentBadge( group ) {
	const status = assignmentStatus( group );

	if ( status === STATUS_NEEDS_ASSIGNMENT ) {
		return { status, label: __( 'Needs a product or category', 'dhyan-product-options' ) };
	}

	if ( status === STATUS_STORE_WIDE_UNCONFIRMED ) {
		return { status, label: __( 'All products — please confirm', 'dhyan-product-options' ) };
	}

	return null;
}

/**
 * The message after a group is saved live (onboarding §5 S4), or null when
 * it is not live.
 *
 * @param {Object} group Saved group (server response).
 * @param {Object} [names] As for shownOnLabel().
 * @return {{message: string, productUrl: string|null}|null}
 */
export function liveMessage( group, names = {} ) {
	if ( ! group || group.status !== 'active' || assignmentStatus( group ) === STATUS_NEEDS_ASSIGNMENT ) {
		return null;
	}

	if ( hasGlobalRow( group ) ) {
		return {
			/* translators: %s: add-on group name. */
			message: sprintf( __( '"%s" is live on all products.', 'dhyan-product-options' ), group.name ),
			productUrl: null,
		};
	}

	const products = targetsFor( { ...group, scope: SCOPE_PRODUCT } );

	if ( products.length === 1 ) {
		const id = products[ 0 ].target_id;

		return {
			message: sprintf(
				/* translators: 1: add-on group name, 2: product name. */
				__( '"%1$s" is live on "%2$s".', 'dhyan-product-options' ),
				group.name,
				nameOf( names, SCOPE_PRODUCT, id )
			),
			productUrl: names?.[ SCOPE_PRODUCT ]?.[ id ]?.url || null,
		};
	}

	if ( products.length > 1 ) {
		return {
			message: sprintf(
				/* translators: 1: add-on group name, 2: number of products. */
				_n( '"%1$s" is live on %2$d product.', '"%1$s" is live on %2$d products.', products.length, 'dhyan-product-options' ),
				group.name,
				products.length
			),
			productUrl: null,
		};
	}

	const categories = targetsFor( { ...group, scope: SCOPE_CATEGORY } );

	return {
		message: categories.length === 1
			? sprintf(
				/* translators: 1: add-on group name, 2: product category name. */
				__( '"%1$s" is live on products in "%2$s".', 'dhyan-product-options' ),
				group.name,
				nameOf( names, SCOPE_CATEGORY, categories[ 0 ].target_id )
			)
			: sprintf(
				/* translators: 1: add-on group name, 2: number of product categories. */
				_n( '"%1$s" is live on products in %2$d category.', '"%1$s" is live on products in %2$d categories.', categories.length, 'dhyan-product-options' ),
				group.name,
				categories.length
			),
		productUrl: null,
	};
}
