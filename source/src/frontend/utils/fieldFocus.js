/**
 * First errored field in on-page order. Object key order can't be used:
 * numeric field IDs are sorted ascending, not in the order they render.
 */
export const firstErrorFieldId = ( groups, fieldErrors = {} ) => {
	for ( const group of groups || [] ) {
		for ( const field of group.fields || [] ) {
			if ( fieldErrors[ field.id ] ) {
				return field.id;
			}
		}
	}

	return null;
};

export const findFieldElement = ( fieldId, root = document ) => (
	root.querySelector( `#saue-field-${ fieldId }` )
	|| root.querySelector( `[name="saue_addons[${ fieldId }]"]` )
	|| root.querySelector( `[name="saue_addons[${ fieldId }][]"]` )
);
