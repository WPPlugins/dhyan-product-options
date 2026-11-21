/**
 * JavaScript extension points of the core storefront app (D-14A S3b).
 *
 * The core app ships no Pro code (WordPress.org guideline 5). An extension
 * such as the Pro module loads its own bundle before this one (PHP filter
 * `saue_frontend_script_dependencies`) and registers callbacks on the hooks
 * below through `@wordpress/hooks`, the shared `wp.hooks` instance. Without
 * an extension every hook leaves the value as it is and every action is a
 * no-op.
 */
export const FRONTEND_HOOKS = {
	/**
	 * Filter, once per mount: per-visitor context an extension keeps for the
	 * page (Pro: A/B variant assignments). Value: `{}`.
	 * Args: `( groups, config )`.
	 */
	context: 'saue.frontend.context',

	/**
	 * Filter: the groups the page works with, before conditional logic.
	 * Value: `groups`. Args: `( context )`.
	 */
	groups: 'saue.frontend.groups',

	/**
	 * Filter: extra hidden inputs posted with the add-to-cart form.
	 * Value: `[{ name, value }]`. Args: `( context )`.
	 */
	hiddenInputs: 'saue.frontend.hiddenInputs',

	/**
	 * Filter: whether a group shows at all, before conditional logic
	 * (Pro: role and schedule visibility). Value: `true`. Args: `( group )`.
	 */
	isGroupVisible: 'saue.frontend.isGroupVisible',

	/**
	 * Filter: how a group is laid out (Pro: accordion). Value: `null` for the
	 * stacked layout, or `{ className, title, showFields }`: an extra class,
	 * a node that replaces the `<h4>` title, and false to leave the fields
	 * unrendered (the core then posts their values from state).
	 * Args: `( { group, fieldErrors, uiState, setUiState } )`; `uiState` is a
	 * per-page object the core keeps for layouts and never reads.
	 */
	groupLayout: 'saue.frontend.groupLayout',

	/**
	 * Filter: `uiState` after add to cart was blocked by field errors, so a
	 * layout can reveal the fields that need attention.
	 * Value: `uiState`. Args: `( groups, fieldErrors )`.
	 */
	revealErrors: 'saue.frontend.revealErrors',

	/**
	 * Action: a shopper interaction (Pro: analytics). Args: `( event, meta )`;
	 * `event` is `{ event_type, product_id, group_id, field_id?, option_value? }`
	 * with `event_type` one of addon_view, addon_select, addon_deselect, and
	 * `meta` is `{ group, fieldType }`.
	 */
	event: 'saue.frontend.event',

	/** Action: focus left the add-on fields (typed values are now settled). */
	fieldsBlurred: 'saue.frontend.fieldsBlurred',

	/**
	 * Filter: the price label next to an option. Value: `undefined` (the
	 * core's own label) or a string. Args: `( rule, currency )`.
	 */
	optionPriceLabel: 'saue.frontend.optionPriceLabel',
};
