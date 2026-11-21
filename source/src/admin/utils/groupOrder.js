/**
 * Group "Display order" (stored as `priority`). Mirrors
 * AddonValidator::sanitizePriority() and AddonRepository's
 * `ORDER BY priority ASC, id ASC` so the admin list matches the storefront.
 */
export const DEFAULT_GROUP_PRIORITY = 10;

export const MAX_GROUP_PRIORITY = 9999;

export const groupPriority = ( group ) => {
	const value = Number.parseInt( group?.priority, 10 );

	if ( Number.isNaN( value ) ) {
		return DEFAULT_GROUP_PRIORITY;
	}

	return Math.max( 0, Math.min( MAX_GROUP_PRIORITY, value ) );
};

/**
 * Parse the Display order input. Keeps an empty string while the merchant
 * clears the field so typing a new number is not interrupted; the server
 * falls back to the default for blank values.
 */
export const parsePriorityInput = ( value ) => {
	if ( String( value ?? '' ).trim() === '' ) {
		return '';
	}

	return groupPriority( { priority: value } );
};

export const sortGroupsByDisplayOrder = ( groups ) => [ ...( groups || [] ) ].sort(
	( a, b ) => ( groupPriority( a ) - groupPriority( b ) ) || ( ( a?.id || 0 ) - ( b?.id || 0 ) )
);

/**
 * Move one group to a new position and renumber the whole list 1..n.
 *
 * Renumbering rather than nudging one value keeps the stored priorities honest:
 * the list the merchant sees is the order the storefront uses, with no ties to
 * fall back on id order.
 *
 * @return {{ order: Array, changed: Array }} the reordered groups, and only
 * those whose priority actually moved (so the caller saves the minimum).
 */
export const reorderGroups = ( groups, from, to ) => {
	const order = sortGroupsByDisplayOrder( groups );

	if (
		from === to
		|| from < 0 || to < 0
		|| from >= order.length || to >= order.length
	) {
		return { order, changed: [] };
	}

	const [ moved ] = order.splice( from, 1 );
	order.splice( to, 0, moved );

	const renumbered = order.map( ( group, index ) => ( { ...group, priority: index + 1 } ) );
	const changed = renumbered.filter(
		( group, index ) => groupPriority( order[ index ] ) !== group.priority
	);

	return { order: renumbered, changed };
};
