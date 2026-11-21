import { useEffect, useState } from '@wordpress/element';
import { Button, TextControl } from '@wordpress/components';
import { __ } from '@wordpress/i18n';
import OptionImagePicker from './OptionImagePicker';

const HEX_PATTERN = /^#[0-9a-fA-F]{6}$/;
const DEFAULT_COLOR = '#1a1a1a';

const normalizeHex = ( value ) => {
	const trimmed = String( value || '' ).trim();

	if ( HEX_PATTERN.test( trimmed ) ) {
		return trimmed.toLowerCase();
	}

	return null;
};

const detectMode = ( option ) => {
	if ( option.image_id || option.image_url ) {
		return 'image';
	}

	if ( option.color ) {
		return 'color';
	}

	return 'image';
};

/**
 * Per-option Image / Color swatch editor for image_select fields.
 * Image wins over color when both are somehow present (server + storefront).
 */
const OptionSwatchEditor = ( { option, onChange } ) => {
	const [ mode, setModeState ] = useState( () => detectMode( option ) );
	const colorValue = normalizeHex( option.color ) || DEFAULT_COLOR;

	useEffect( () => {
		setModeState( detectMode( option ) );
	}, [ option.image_id, option.image_url, option.color ] );

	const setMode = ( nextMode ) => {
		setModeState( nextMode );

		if ( nextMode === 'color' ) {
			onChange( {
				image_id: null,
				image_url: '',
				color: normalizeHex( option.color ) || DEFAULT_COLOR,
			} );
			return;
		}

		onChange( {
			color: undefined,
			image_id: option.image_id ?? null,
			image_url: option.image_url ?? '',
		} );
	};

	const updateColor = ( raw ) => {
		const normalized = normalizeHex( raw );

		onChange( {
			image_id: null,
			image_url: '',
			color: normalized || String( raw || '' ).trim(),
		} );
	};

	return (
		<div className="saue-option-swatch-editor">
			<div className="saue-option-swatch-editor__modes" role="group" aria-label={ __( 'Swatch mode', 'dhyan-product-options' ) }>
				<Button
					variant={ mode === 'image' ? 'primary' : 'secondary' }
					isSmall
					aria-pressed={ mode === 'image' }
					onClick={ () => setMode( 'image' ) }
				>
					{ __( 'Image', 'dhyan-product-options' ) }
				</Button>
				<Button
					variant={ mode === 'color' ? 'primary' : 'secondary' }
					isSmall
					aria-pressed={ mode === 'color' }
					onClick={ () => setMode( 'color' ) }
				>
					{ __( 'Color', 'dhyan-product-options' ) }
				</Button>
			</div>

			{ mode === 'image' ? (
				<OptionImagePicker
					option={ option }
					onChange={ ( imageData ) => onChange( { ...imageData, color: undefined } ) }
				/>
			) : (
				<div className="saue-option-color-picker">
					<input
						type="color"
						className="saue-option-color-picker__native"
						value={ colorValue }
						aria-label={ __( 'Color swatch', 'dhyan-product-options' ) }
						onChange={ ( event ) => updateColor( event.target.value ) }
					/>
					<TextControl
						label={ __( 'Hex', 'dhyan-product-options' ) }
						hideLabelFromVision
						value={ option.color || '' }
						placeholder="#1a1a1a"
						onChange={ updateColor }
					/>
					{ option.color && ! normalizeHex( option.color ) && (
						<p className="saue-option-color-picker__hint">
							{ __( 'Use a 6-digit hex value like #1a1a1a.', 'dhyan-product-options' ) }
						</p>
					) }
				</div>
			) }
		</div>
	);
};

export default OptionSwatchEditor;
