import { SelectControl, TextControl } from '@wordpress/components';
import { __ } from '@wordpress/i18n';
import FormField from '../ui/FormField';

const presetOptions = () => [
	{ label: __( 'Images (jpg, png, gif, webp)', 'dhyan-product-options' ), value: 'images' },
	{ label: __( 'Documents (pdf, doc, docx, xls, xlsx, csv, txt, rtf, zip)', 'dhyan-product-options' ), value: 'documents' },
	{ label: __( 'Images & documents', 'dhyan-product-options' ), value: 'images_documents' },
	{ label: __( 'Custom extensions', 'dhyan-product-options' ), value: 'custom' },
];

const defaultUploadSettings = () => ( {
	max_size_mb: 5,
	allowed_preset: 'images_documents',
	extensions: [],
} );

const FileUploadSettings = ( { field, onChange } ) => {
	if ( field.type !== 'file' ) {
		return null;
	}

	const upload = {
		...defaultUploadSettings(),
		...( field.settings?.upload || {} ),
	};

	const updateUpload = ( key, value ) => {
		const next = {
			...upload,
			[ key ]: value,
		};

		onChange( {
			...field,
			settings: {
				...( field.settings || {} ),
				upload: next,
			},
		} );
	};

	return (
		<div className="saue-file-upload-settings">
			<p className="saue-validation-rules__title">{ __( 'Upload settings', 'dhyan-product-options' ) }</p>
			<p className="saue-validation-rules__help">
				{ __( 'Control file size and allowed types for this field.', 'dhyan-product-options' ) }
			</p>
			<div className="saue-form-grid saue-form-grid--2">
				<FormField>
					<TextControl
						label={ __( 'Maximum size (MB)', 'dhyan-product-options' ) }
						type="number"
						min={ 1 }
						max={ 50 }
						value={ String( upload.max_size_mb ?? 5 ) }
						onChange={ ( value ) => updateUpload(
							'max_size_mb',
							Math.max( 1, Math.min( 50, parseInt( value, 10 ) || 5 ) )
						) }
					/>
				</FormField>
				<FormField>
					<SelectControl
						label={ __( 'Allowed file types', 'dhyan-product-options' ) }
						value={ upload.allowed_preset || 'images_documents' }
						options={ presetOptions() }
						onChange={ ( value ) => updateUpload( 'allowed_preset', value ) }
					/>
				</FormField>
			</div>
			{ upload.allowed_preset === 'custom' && (
				<FormField>
					<TextControl
						label={ __( 'Custom extensions', 'dhyan-product-options' ) }
						help={ __( 'Comma-separated, without dots. Example: pdf, png, zip', 'dhyan-product-options' ) }
						value={ ( upload.extensions || [] ).join( ', ' ) }
						onChange={ ( value ) => updateUpload(
							'extensions',
							value
								.split( ',' )
								.map( ( item ) => item.trim().toLowerCase().replace( /^\./, '' ) )
								.filter( Boolean )
						) }
					/>
				</FormField>
			) }
		</div>
	);
};

export default FileUploadSettings;
