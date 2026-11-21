/**
 * Form entries ([name, value]) that stand in for a field while its group's
 * layout leaves it unrendered (Pro: a collapsed accordion), so the classic
 * form POST and collectAddonValues() still see the shopper's selections.
 *
 * Mirrors what the rendered field contributes: one saue_addons[id][] entry
 * per ticked checkbox_group option, a checkbox as '1' or '0', radio-style
 * fields only once something is picked, and every other field's value.
 *
 * @param {Object} field
 * @param {*}      value Current value from App's selectedAddons.
 * @return {Array<[string, string]>}
 */
export const collapsedFieldEntries = ( field, value ) => {
	const name = `saue_addons[${ field.id }]`;

	switch ( field.type ) {
		case 'checkbox_group':
			return ( Array.isArray( value ) ? value : [] ).map( ( item ) => [ `${ name }[]`, String( item ) ] );
		case 'checkbox':
			return [ [ name, value ? '1' : '0' ] ];
		case 'radio':
		case 'image_select':
			return value ? [ [ name, String( value ) ] ] : [];
		default:
			return [ [ name, value ? String( value ) : '' ] ];
	}
};

export default collapsedFieldEntries;
