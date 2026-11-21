import { applyFilters } from '@wordpress/hooks';
import { FRONTEND_HOOKS } from '../extensionPoints';

const defaultValueForField = ( field ) => {
	if ( ! field ) {
		return '';
	}

	if ( field.type === 'checkbox_group' ) {
		return [];
	}

	return field.type === 'checkbox' ? '0' : '';
};

const isTruthy = ( value ) => {
	if ( typeof value === 'boolean' ) {
		return value;
	}

	const normalized = String( value ?? '' ).trim().toLowerCase();

	return ! [ '', '0', 'false', 'no', 'off' ].includes( normalized );
};

const getFieldValue = ( fieldId, selectedAddons, field ) => {
	if ( Object.prototype.hasOwnProperty.call( selectedAddons, fieldId ) ) {
		return selectedAddons[ fieldId ];
	}

	if ( Object.prototype.hasOwnProperty.call( selectedAddons, String( fieldId ) ) ) {
		return selectedAddons[ String( fieldId ) ];
	}

	return defaultValueForField( field );
};

const matchesEquals = ( actual, expected, field ) => {
	if ( Array.isArray( actual ) ) {
		return actual.map( String ).includes( expected );
	}

	if ( field?.type === 'checkbox' ) {
		return isTruthy( actual ) === isTruthy( expected );
	}

	return String( actual ) === expected;
};

const matchesContains = ( actual, expected ) => {
	if ( expected === '' ) {
		return false;
	}

	if ( Array.isArray( actual ) ) {
		return actual.some( ( value ) => String( value ).toLowerCase().includes( expected.toLowerCase() ) );
	}

	return String( actual ).toLowerCase().includes( expected.toLowerCase() );
};

const isEmpty = ( actual, field ) => {
	if ( Array.isArray( actual ) ) {
		return actual.length === 0;
	}

	if ( field?.type === 'checkbox' ) {
		return ! isTruthy( actual );
	}

	return String( actual ?? '' ).trim() === '';
};

const isChecked = ( actual, field ) => {
	if ( Array.isArray( actual ) ) {
		return actual.length > 0;
	}

	if ( field?.type === 'checkbox' ) {
		return isTruthy( actual );
	}

	return ! isEmpty( actual, field );
};

export const indexFieldsById = ( groups ) => {
	const indexed = {};

	( groups || [] ).forEach( ( group ) => {
		( group.fields || [] ).forEach( ( field ) => {
			if ( field?.id ) {
				indexed[ field.id ] = field;
			}
		} );
	} );

	return indexed;
};

export const evaluateRule = ( rule, selectedAddons, fieldsById ) => {
	const subjectId = parseInt( rule.subject_id, 10 );
	const operator = rule.operator || 'equals';
	const expected = String( rule.value ?? '' );
	const subjectField = fieldsById[ subjectId ];
	const actual = getFieldValue( subjectId, selectedAddons, subjectField );

	switch ( operator ) {
		case 'equals':
			return matchesEquals( actual, expected, subjectField );
		case 'not_equals':
			return ! matchesEquals( actual, expected, subjectField );
		case 'contains':
			return matchesContains( actual, expected );
		case 'not_contains':
			return ! matchesContains( actual, expected );
		case 'empty':
			return isEmpty( actual, subjectField );
		case 'not_empty':
			return ! isEmpty( actual, subjectField );
		case 'checked':
			return isChecked( actual, subjectField );
		case 'not_checked':
			return ! isChecked( actual, subjectField );
		default:
			return false;
	}
};

export const evaluateCondition = ( condition, selectedAddons, fieldsById ) => {
	if ( ! condition || ! ( condition.rules || [] ).length ) {
		return true;
	}

	const results = condition.rules.map( ( rule ) => evaluateRule( rule, selectedAddons, fieldsById ) );

	if ( ! results.length ) {
		return true;
	}

	const matched = condition.logic_operator === 'OR'
		? results.some( Boolean )
		: results.every( Boolean );

	return condition.action === 'hide' ? ! matched : matched;
};

export const shouldShowField = ( field, selectedAddons, fieldsById ) => (
	evaluateCondition( field.conditions, selectedAddons, fieldsById )
);

export const shouldShowGroup = ( group, selectedAddons, fieldsById ) => (
	evaluateCondition( group.conditions, selectedAddons, fieldsById )
);

export const filterVisibleGroups = ( groups, selectedAddons ) => {
	const fieldsById = indexFieldsById( groups );
	const visible = [];

	( groups || [] ).forEach( ( group ) => {
		// Extensions can hide a group outright (Pro: role and schedule visibility).
		if ( ! applyFilters( FRONTEND_HOOKS.isGroupVisible, true, group ) ) {
			return;
		}

		if ( ! shouldShowGroup( group, selectedAddons, fieldsById ) ) {
			return;
		}

		const fields = ( group.fields || [] ).filter( ( field ) => (
			shouldShowField( field, selectedAddons, fieldsById )
		) );

		if ( fields.length === 0 ) {
			return;
		}

		visible.push( { ...group, fields } );
	} );

	return visible;
};

export const getVisibleFieldIds = ( groups, selectedAddons ) => {
	const ids = new Set();

	filterVisibleGroups( groups, selectedAddons ).forEach( ( group ) => {
		( group.fields || [] ).forEach( ( field ) => {
			if ( field.id ) {
				ids.add( field.id );
			}
		} );
	} );

	return ids;
};

export default filterVisibleGroups;
