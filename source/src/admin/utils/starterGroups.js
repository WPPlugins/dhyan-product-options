/**
 * Starter groups for a first group (onboarding plan W3, §5 S2; approved
 * 2026-11-25). They are data in the admin bundle, not database rows:
 * nothing is written until the merchant saves. Each uses only core field
 * types and fixed prices, starts on "Specific product" with nothing chosen,
 * and is opened in the editor, where the merchant picks the product.
 *
 * A condition between two fields of a starter names its subject by field
 * `name` (`subject_key`), because the fields have no IDs before the first
 * save; withConditionsByKey() and resolveConditionKeys() turn that into the
 * saved field ID after the group is created.
 */
import { __ } from '@wordpress/i18n';
import { DEFAULT_GROUP_PRIORITY } from './groupOrder';
import { newGroupAssignment } from './groupAssignment';

const price = ( amount, quantityMode = 'per_quantity', optionValue = null ) => ( {
	option_value: optionValue,
	pricing_type: 'fixed',
	quantity_mode: quantityMode,
	price: amount,
	formula: '',
	min_quantity: 1,
	max_quantity: null,
} );

const withOrder = ( fields ) => fields.map( ( field, index ) => ( { ...field, sort_order: index } ) );

const group = ( name, fields ) => ( {
	name,
	description: '',
	...newGroupAssignment(),
	status: 'active',
	priority: DEFAULT_GROUP_PRIORITY,
	fields: withOrder( fields ),
} );

/**
 * @return {Array<{id: string, title: string, summary: string, group: Function}>}
 */
export const starterGroups = () => [
	{
		id: 'gift-options',
		title: __( 'Gift options', 'dhyan-product-options' ),
		summary: __( 'A gift-wrap checkbox with a price, and a gift message box that appears only when gift wrap is ticked.', 'dhyan-product-options' ),
		group: () => group( __( 'Gift options', 'dhyan-product-options' ), [
			{
				label: __( 'Gift wrap', 'dhyan-product-options' ),
				name: 'gift_wrap',
				type: 'checkbox',
				required: false,
				options: [],
				pricing: [ price( 5, 'flat' ) ],
			},
			{
				label: __( 'Gift message', 'dhyan-product-options' ),
				name: 'gift_message',
				type: 'textarea',
				required: false,
				options: [],
				pricing: [ price( 0 ) ],
				settings: { validation: { max_length: 200 } },
				conditions: {
					action: 'show',
					logic_operator: 'AND',
					rules: [ { subject_id: '', subject_key: 'gift_wrap', operator: 'checked', value: '' } ],
				},
			},
		] ),
	},
	{
		id: 'engraving',
		title: __( 'Engraving', 'dhyan-product-options' ),
		summary: __( 'An engraving text box limited to 20 characters with a fee, and a choice of font.', 'dhyan-product-options' ),
		group: () => group( __( 'Engraving', 'dhyan-product-options' ), [
			{
				label: __( 'Engraving text', 'dhyan-product-options' ),
				name: 'engraving_text',
				type: 'text',
				required: false,
				options: [],
				pricing: [ price( 10, 'flat' ) ],
				settings: { validation: { max_length: 20 } },
			},
			{
				label: __( 'Font', 'dhyan-product-options' ),
				name: 'font',
				type: 'radio',
				required: false,
				options: [
					{ label: __( 'Classic', 'dhyan-product-options' ), value: 'classic' },
					{ label: __( 'Script', 'dhyan-product-options' ), value: 'script' },
				],
				pricing: [ price( 0, 'per_quantity', 'classic' ), price( 0, 'per_quantity', 'script' ) ],
			},
		] ),
	},
	{
		id: 'upload-design',
		title: __( 'Upload your design', 'dhyan-product-options' ),
		summary: __( 'A required file upload for the shopper\'s artwork, and a print location where each choice has its own price.', 'dhyan-product-options' ),
		group: () => group( __( 'Upload your design', 'dhyan-product-options' ), [
			{
				label: __( 'Your design', 'dhyan-product-options' ),
				name: 'your_design',
				type: 'file',
				required: true,
				options: [],
				pricing: [ price( 0 ) ],
			},
			{
				label: __( 'Print location', 'dhyan-product-options' ),
				name: 'print_location',
				type: 'dropdown',
				required: false,
				options: [
					{ label: __( 'Front', 'dhyan-product-options' ), value: 'front' },
					{ label: __( 'Back', 'dhyan-product-options' ), value: 'back' },
					{ label: __( 'Front and back', 'dhyan-product-options' ), value: 'front_and_back' },
				],
				pricing: [
					price( 0, 'per_quantity', 'front' ),
					price( 3, 'per_quantity', 'back' ),
					price( 5, 'per_quantity', 'front_and_back' ),
				],
			},
		] ),
	},
];

const keyedRules = ( field ) => ( field?.conditions?.rules || [] ).filter( ( rule ) => rule.subject_key && ! Number( rule.subject_id ) );

/** Does this unsaved group have conditions that name their subject by key? */
export const hasConditionKeys = ( groupData ) => ( groupData?.fields || [] ).some( ( field ) => keyedRules( field ).length > 0 );

/**
 * The group without key-based conditions, for the first save (the server
 * only stores rules with a saved field ID).
 *
 * @param {Object} groupData
 * @return {Object}
 */
export const withoutConditionKeys = ( groupData ) => ( {
	...groupData,
	fields: ( groupData.fields || [] ).map( ( field ) => (
		keyedRules( field ).length > 0 ? { ...field, conditions: null } : field
	) ),
} );

/**
 * After the first save: the saved group with the starter's conditions
 * pointing at the new field IDs (matched by field `name`). Returns null when
 * a subject cannot be found, so nothing half-built is sent.
 *
 * @param {Object} draft The unsaved group, with key-based conditions.
 * @param {Object} saved The group the server returned.
 * @return {Object|null}
 */
export function resolveConditionKeys( draft, saved ) {
	const idByName = {};
	( saved?.fields || [] ).forEach( ( field ) => {
		idByName[ field.name ] = field.id;
	} );

	let missing = false;
	const conditionsByName = {};

	( draft?.fields || [] ).forEach( ( field ) => {
		if ( keyedRules( field ).length === 0 ) {
			return;
		}

		conditionsByName[ field.name ] = {
			...field.conditions,
			rules: field.conditions.rules.map( ( rule ) => {
				if ( ! rule.subject_key ) {
					return rule;
				}

				const id = idByName[ rule.subject_key ];

				if ( ! id ) {
					missing = true;
				}

				const { subject_key: subjectKey, ...rest } = rule; // eslint-disable-line no-unused-vars
				return { ...rest, subject_id: id || '' };
			} ),
		};
	} );

	if ( missing ) {
		return null;
	}

	return {
		...saved,
		fields: ( saved?.fields || [] ).map( ( field ) => (
			conditionsByName[ field.name ] ? { ...field, conditions: conditionsByName[ field.name ] } : field
		) ),
	};
}
