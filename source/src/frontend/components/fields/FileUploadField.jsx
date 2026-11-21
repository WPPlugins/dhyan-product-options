import { useEffect, useRef, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import FieldLabel from '../FieldLabel';
import FieldError from '../FieldError';
import saueApiFetch from '../../utils/api';
import isFieldRequired from '../../utils/fieldRequired';

const getSaueData = () => window.SAUE_DATA || {};

const formatAllowedTypes = ( field ) => {
	const preset = field.settings?.upload?.allowed_preset || 'images_documents';

	if ( preset === 'images' ) {
		return 'jpg, jpeg, png, gif, webp';
	}

	if ( preset === 'documents' ) {
		return 'pdf, doc, docx, xls, xlsx, csv, txt, rtf, zip';
	}

	if ( preset === 'custom' ) {
		return ( field.settings?.upload?.extensions || [] ).join( ', ' );
	}

	return 'jpg, jpeg, png, gif, webp, pdf, doc, docx, xls, xlsx, csv, txt, rtf, zip';
};

/**
 * Extension -> the `accept` attribute's matching value, so the OS file
 * picker itself filters to allowed types instead of only finding out after
 * a full upload round trip that the file was rejected server-side. Falls
 * back to the bare extension for anything not listed - still narrows the
 * picker, just without an explicit mime hint.
 */
const EXTENSION_ACCEPT = {
	jpg: 'image/jpeg',
	jpeg: 'image/jpeg',
	png: 'image/png',
	gif: 'image/gif',
	webp: 'image/webp',
	pdf: 'application/pdf',
	doc: 'application/msword',
	docx: 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
	xls: 'application/vnd.ms-excel',
	xlsx: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
	csv: 'text/csv',
	txt: 'text/plain',
	rtf: 'application/rtf',
	zip: 'application/zip',
};

const buildAcceptAttribute = ( field ) => {
	const extensions = formatAllowedTypes( field )
		.split( ',' )
		.map( ( item ) => item.trim().toLowerCase() )
		.filter( Boolean );

	const values = extensions.flatMap( ( ext ) => {
		const mime = EXTENSION_ACCEPT[ ext ];
		return mime ? [ mime, `.${ ext }` ] : [ `.${ ext }` ];
	} );

	return [ ...new Set( values ) ].join( ',' );
};

/**
 * Small set of file-type badges (label + accent color) so a PDF, a Word
 * doc, a spreadsheet, and a zip read as visibly different things in the
 * list, not just as unlabeled generic-file icons. One shared glyph shape,
 * colored/labeled per category - cheaper to maintain than a distinct SVG
 * per extension while still giving each category its own identity.
 */
const FILE_TYPE_BADGES = {
	pdf: { label: 'PDF', color: '#dc2626' },
	doc: { label: 'DOC', color: '#2563eb' },
	docx: { label: 'DOC', color: '#2563eb' },
	xls: { label: 'XLS', color: '#16a34a' },
	xlsx: { label: 'XLS', color: '#16a34a' },
	csv: { label: 'CSV', color: '#16a34a' },
	zip: { label: 'ZIP', color: '#d97706' },
	txt: { label: 'TXT', color: '#64748b' },
	rtf: { label: 'RTF', color: '#64748b' },
	// Only reached for an image restored from a saved cart/session (no local
	// File object to build an instant object-URL thumbnail from - see
	// previewUrl below) - a labeled badge beats no visual at all here.
	jpg: { label: 'IMG', color: '#7c3aed' },
	jpeg: { label: 'IMG', color: '#7c3aed' },
	png: { label: 'IMG', color: '#7c3aed' },
	gif: { label: 'IMG', color: '#7c3aed' },
	webp: { label: 'IMG', color: '#7c3aed' },
};

const getExtension = ( name ) => (
	name && name.includes( '.' ) ? name.split( '.' ).pop().toLowerCase() : ''
);

const FileTypeIcon = ( { filename } ) => {
	const badge = FILE_TYPE_BADGES[ getExtension( filename ) ] || { label: 'FILE', color: '#64748b' };

	return (
		<span
			className="saue-file-upload__icon"
			style={ { '--saue-file-icon-color': badge.color } }
			aria-hidden="true"
		>
			<svg viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
				<path
					d="M6 2.5h8l4 4V20a1.5 1.5 0 0 1-1.5 1.5h-11A1.5 1.5 0 0 1 4 20V4a1.5 1.5 0 0 1 1.5-1.5Z"
					stroke="currentColor"
					strokeWidth="1.5"
					strokeLinejoin="round"
				/>
				<path d="M14 2.5V6a1 1 0 0 0 1 1h3.5" stroke="currentColor" strokeWidth="1.5" strokeLinejoin="round" />
			</svg>
			<span className="saue-file-upload__icon-label">{ badge.label }</span>
		</span>
	);
};

/**
 * Upload token -> filename. The field unmounts when its accordion group is
 * collapsed while the token stays in App's state, so without this the
 * reopened field would offer an empty dropzone for a file that's still attached.
 */
const uploadedFilenames = new Map();

const FileUploadField = ( { field, value, onChange, error } ) => {
	const inputId = `saue-field-${ field.id }`;
	const fileInputRef = useRef( null );
	const [ uploading, setUploading ] = useState( false );
	const [ uploadError, setUploadError ] = useState( '' );
	const [ filename, setFilename ] = useState( () => ( value && uploadedFilenames.get( value ) ) || '' );
	// Object URL for an instant client-side image thumbnail - built from the
	// File the browser already has locally, no server round trip needed to
	// show it. Revoked below whenever it's replaced or the field unmounts,
	// since these hold onto memory until explicitly released.
	const [ previewUrl, setPreviewUrl ] = useState( '' );
	const required = isFieldRequired( field );
	const maxMb = field.settings?.upload?.max_size_mb || 5;
	const displayError = error || uploadError;

	useEffect( () => {
		return () => {
			if ( previewUrl ) {
				URL.revokeObjectURL( previewUrl );
			}
		};
	}, [ previewUrl ] );

	const removeUpload = async ( token ) => {
		const data = getSaueData();

		uploadedFilenames.delete( token );

		if ( ! token || ! data.productId ) {
			return;
		}

		try {
			await saueApiFetch( {
				path: `/saue/v1/upload/${ encodeURIComponent( token ) }`,
				method: 'DELETE',
				data: {
					field_id: field.id,
					session_id: data.sessionId,
				},
			} );
		} catch {
			// Best-effort cleanup; cart validation will reject stale tokens.
		}
	};

	const handleFile = async ( file ) => {
		const data = getSaueData();

		if ( ! file || ! data.productId ) {
			return;
		}

		setUploadError( '' );

		// Checked here, before touching the network, so a file that's the
		// wrong type or too large is rejected instantly instead of only
		// failing after fully uploading (slow and wasteful on a large file,
		// and on a slow connection the customer would sit through the whole
		// upload just to be told no at the very end).
		const extension = file.name.includes( '.' )
			? file.name.split( '.' ).pop().toLowerCase()
			: '';
		const allowedExtensions = formatAllowedTypes( field )
			.split( ',' )
			.map( ( item ) => item.trim().toLowerCase() )
			.filter( Boolean );

		if ( ! extension || ! allowedExtensions.includes( extension ) ) {
			setUploadError( sprintf(
				/* translators: %s: comma-separated list of allowed extensions */
				__( 'File type not allowed. Allowed types: %s.', 'dhyan-product-options' ),
				allowedExtensions.join( ', ' )
			) );
			return;
		}

		if ( file.size > maxMb * 1024 * 1024 ) {
			setUploadError( sprintf(
				/* translators: %s: maximum file size in megabytes. */
				__( 'File exceeds the maximum allowed size of %s MB.', 'dhyan-product-options' ),
				maxMb
			) );
			return;
		}

		setUploading( true );

		if ( file.type && file.type.startsWith( 'image/' ) ) {
			setPreviewUrl( URL.createObjectURL( file ) );
		} else {
			setPreviewUrl( '' );
		}

		if ( value ) {
			await removeUpload( value );
		}

		const formData = new FormData();
		formData.append( 'file', file );
		formData.append( 'field_id', String( field.id ) );
		formData.append( 'product_id', String( data.productId ) );
		formData.append( 'session_id', data.sessionId );

		try {
			const payload = await saueApiFetch( {
				path: '/saue/v1/upload',
				method: 'POST',
				body: formData,
			} );

			setFilename( payload.filename || file.name );
			uploadedFilenames.set( payload.token, payload.filename || file.name );
			onChange( payload.token );
		} catch ( uploadFailure ) {
			setFilename( '' );
			setPreviewUrl( '' );
			onChange( '' );
			setUploadError( uploadFailure.message || __( 'Upload failed.', 'dhyan-product-options' ) );
		} finally {
			setUploading( false );
		}
	};

	const handleRemove = async () => {
		if ( value ) {
			await removeUpload( value );
		}

		setFilename( '' );
		setPreviewUrl( '' );
		setUploadError( '' );
		onChange( '' );

		if ( fileInputRef.current ) {
			fileInputRef.current.value = '';
		}
	};

	const handleDrop = ( event ) => {
		event.preventDefault();
		event.stopPropagation();

		const file = event.dataTransfer?.files?.[ 0 ];

		if ( file ) {
			handleFile( file );
		}
	};

	return (
		<div className={ `saue-field saue-field--file${ required ? ' saue-field--required' : '' }${ displayError ? ' saue-field--error' : '' }` }>
			<FieldLabel label={ field.label } required={ required } htmlFor={ inputId } />
			{ field.description && (
				<p className="saue-field__description">{ field.description }</p>
			) }

			<input
				type="hidden"
				name={ `saue_addons[${ field.id }]` }
				value={ value || '' }
			/>

			{ value && filename ? (
				<div className="saue-file-upload__preview">
					{ previewUrl ? (
						<img
							src={ previewUrl }
							alt=""
							className="saue-file-upload__thumb"
						/>
					) : (
						<FileTypeIcon filename={ filename } />
					) }
					<span className="saue-file-upload__filename">{ filename }</span>
					<button
						type="button"
						className="saue-file-upload__remove"
						onClick={ handleRemove }
						disabled={ uploading }
					>
						{ __( 'Remove', 'dhyan-product-options' ) }
					</button>
				</div>
			) : (
				<div
					className={ `saue-file-upload__dropzone${ uploading ? ' is-uploading' : '' }` }
					onDragOver={ ( event ) => {
						event.preventDefault();
						event.stopPropagation();
					} }
					onDrop={ handleDrop }
				>
					<input
						ref={ fileInputRef }
						id={ inputId }
						className="saue-file-upload__input"
						type="file"
						accept={ buildAcceptAttribute( field ) }
						disabled={ uploading }
						onChange={ ( event ) => handleFile( event.target.files?.[ 0 ] ) }
					/>
					<label htmlFor={ inputId } className="saue-file-upload__label">
						{ uploading ? __( 'Uploading…', 'dhyan-product-options' ) : __( 'Choose a file or drag it here', 'dhyan-product-options' ) }
					</label>
					<p className="saue-file-upload__hint">
						{ sprintf(
							/* translators: 1: maximum file size in megabytes, 2: comma-separated list of allowed file extensions. */
							__( 'Max %1$s MB · Allowed: %2$s', 'dhyan-product-options' ),
							maxMb,
							formatAllowedTypes( field )
						) }
					</p>
				</div>
			) }

			<FieldError error={ displayError } />
		</div>
	);
};

export default FileUploadField;
