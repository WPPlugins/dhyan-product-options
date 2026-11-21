import { TextControl } from '@wordpress/components';
import { __ } from '@wordpress/i18n';
import FormField from '../ui/FormField';

const defaultDateSettings = () => ( {
	min_date: '',
	max_date: '',
} );

const DateFieldSettings = ( { field, onChange } ) => {
	if ( field.type !== 'date' ) {
		return null;
	}

	const dateSettings = {
		...defaultDateSettings(),
		...( field.settings?.date || {} ),
	};

	const updateDateSetting = ( key, value ) => {
		onChange( {
			...field,
			settings: {
				...( field.settings || {} ),
				date: {
					...dateSettings,
					[ key ]: value,
				},
			},
		} );
	};

	return (
		<div className="saue-date-field-settings">
			<p className="saue-validation-rules__title">{ __( 'Date settings', 'dhyan-product-options' ) }</p>
			<p className="saue-validation-rules__help">
				{ __( 'Optionally restrict which dates customers can choose.', 'dhyan-product-options' ) }
			</p>
			<div className="saue-form-grid saue-form-grid--2">
				<FormField>
					<TextControl
						label={ __( 'Earliest date', 'dhyan-product-options' ) }
						type="date"
						help={ __( 'Leave empty for no minimum.', 'dhyan-product-options' ) }
						value={ dateSettings.min_date || '' }
						onChange={ ( value ) => updateDateSetting( 'min_date', value ) }
					/>
				</FormField>
				<FormField>
					<TextControl
						label={ __( 'Latest date', 'dhyan-product-options' ) }
						type="date"
						help={ __( 'Leave empty for no maximum.', 'dhyan-product-options' ) }
						value={ dateSettings.max_date || '' }
						onChange={ ( value ) => updateDateSetting( 'max_date', value ) }
					/>
				</FormField>
			</div>
		</div>
	);
};

export default DateFieldSettings;
