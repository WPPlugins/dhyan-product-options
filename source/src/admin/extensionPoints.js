/**
 * JavaScript extension points of the core admin app (D-14A S3b).
 *
 * The core app ships no Pro code (WordPress.org guideline 5). An extension
 * such as the Pro module loads its own bundle before this one (PHP filter
 * `saue_admin_script_dependencies`) and registers callbacks on the hooks
 * below through `@wordpress/hooks`, the shared `wp.hooks` instance. Every hook
 * is read while rendering, so anything registered before the app mounts on
 * DOMContentLoaded takes effect.
 */
import { applyFilters } from '@wordpress/hooks';

export const ADMIN_HOOKS = {
	/**
	 * Filter: screens by `data-view`. Value: `{ [view]: Component }`.
	 * Unknown views fall back to the add-on groups screen.
	 */
	views: 'saue.admin.views',

	/**
	 * Filter: components rendered at the start of the brand bar's links,
	 * before Documentation and Support. Value: `Component[]`.
	 */
	brandBarItems: 'saue.admin.brandBarItems',

	/**
	 * Filter: Help & Support page content.
	 * Value: `{ description, cards: [{ id, icon, title, body, href, label }],
	 * steps: [{ title, body, view, linkLabel }], notices: Component[] }`.
	 */
	help: 'saue.admin.help',

	/**
	 * Filter: panels between the group's General section and its Fields.
	 * Value: `Component[]`; each gets `{ group, onChange, appendField }`.
	 */
	groupPanels: 'saue.admin.groupEditor.panels',

	/**
	 * Filter: options of a field's "Price type" select.
	 * Value: `[{ label, value }]`. Args: `{ pricingType, field }`.
	 */
	pricingTypeOptions: 'saue.admin.pricingTypeOptions',

	/**
	 * Filter: help text under "Price type". Value: `string|undefined`.
	 * Args: `{ pricingType, field }`.
	 */
	pricingTypeHelp: 'saue.admin.pricingTypeHelp',

	/**
	 * Filter: an editor that replaces the amount input for a price type.
	 * Value: `Component|null`; it gets `{ field, onChange, defaultRow }`.
	 * Args: `{ pricingType, field }`.
	 */
	priceEditor: 'saue.admin.priceEditor',

	/**
	 * Filter: the price summary on a collapsed field row.
	 * Value: `string|null` (null = the core's own label).
	 * Args: `{ pricingType, field }`.
	 */
	priceSummary: 'saue.admin.priceSummary',
};

/**
 * Renders the components an extension added to a list hook, each with the
 * given props. Renders nothing when no extension is loaded.
 *
 * @param {Object} props
 * @param {string} props.hook Filter name; its value is an array of components.
 * @param {Object} [props.context] Passed to the filter as its second argument.
 */
export const ExtensionItems = ( { hook, context = {}, ...props } ) => {
	const items = applyFilters( hook, [], context );

	if ( ! Array.isArray( items ) || items.length === 0 ) {
		return null;
	}

	return (
		<>
			{ items.map( ( Item, index ) => (
				<Item key={ index } { ...props } />
			) ) }
		</>
	);
};
