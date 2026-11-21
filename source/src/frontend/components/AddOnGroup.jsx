import { applyFilters } from '@wordpress/hooks';
import { __ } from '@wordpress/i18n';
import CheckboxField from './fields/CheckboxField';
import CheckboxGroupField from './fields/CheckboxGroupField';
import RadioField from './fields/RadioField';
import DropdownField from './fields/DropdownField';
import TextField from './fields/TextField';
import TextareaField from './fields/TextareaField';
import ImageSelectField from './fields/ImageSelectField';
import FileUploadField from './fields/FileUploadField';
import DateField from './fields/DateField';
import CustomPriceField from './fields/CustomPriceField';
import { groupHasRequiredFields } from '../utils/fieldRequired';
import collapsedFieldEntries from '../utils/collapsedFieldValues';
import { FRONTEND_HOOKS } from '../extensionPoints';

const fieldComponents = {
	checkbox: CheckboxField,
	checkbox_group: CheckboxGroupField,
	radio: RadioField,
	dropdown: DropdownField,
	text: TextField,
	textarea: TextareaField,
	file: FileUploadField,
	image_select: ImageSelectField,
	date: DateField,
	custom_price: CustomPriceField,
};

const AddOnGroup = ( { group, selectedAddons, fieldErrors, uiState, setUiState, onChange } ) => {
	const hasRequiredFields = groupHasRequiredFields( group );
	// Stacked unless an extension lays the group out (Pro: accordion).
	const layout = applyFilters( FRONTEND_HOOKS.groupLayout, null, {
		group,
		fieldErrors,
		uiState,
		setUiState,
	} ) || {};
	const showFields = layout.showFields !== false;

	return (
		<div className={ `saue-addon-group${ layout.className ? ` ${ layout.className }` : '' }` }>
			<div className="saue-addon-group__header">
				{ layout.title || (
					<h4 className="saue-addon-group__title">{ group.name }</h4>
				) }
				{ group.description && (
					<p className="saue-addon-group__description">{ group.description }</p>
				) }
				{ hasRequiredFields && (
					<p className="saue-addon-group__required-note">
						<span className="saue-field__required" aria-hidden="true">*</span>
						{' '}
						{ __( 'Required fields', 'dhyan-product-options' ) }
					</p>
				) }
			</div>
			{ /* Unrendered fields still post their values, from state. */ }
			{ ! showFields && ( group.fields || [] ).flatMap( ( field ) => (
				collapsedFieldEntries( field, selectedAddons[ field.id ] ).map( ( [ name, value ], index ) => (
					<input key={ `${ field.id }-${ index }` } type="hidden" name={ name } value={ value } />
				) )
			) ) }
			{ showFields && (
				<div className="saue-addon-group__fields">
					{ ( group.fields || [] ).map( ( field ) => {
						const Component = fieldComponents[ field.type ] || TextField;

						return (
							<Component
								key={ field.id }
								field={ field }
								value={ selectedAddons[ field.id ] }
								error={ fieldErrors[ field.id ] }
								onChange={ ( value ) => onChange( field.id, value ) }
							/>
						);
					} ) }
				</div>
			) }
		</div>
	);
};

export default AddOnGroup;
