import { useEffect, useMemo, useState } from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';
import { __, sprintf } from '@wordpress/i18n';
import { Button, ColorPicker, Dropdown, SelectControl, TextControl } from '@wordpress/components';
import AdminShell from '../ui/AdminShell';
import PageHeader from '../ui/PageHeader';
import FormField from '../ui/FormField';
import FormSection from '../ui/FormSection';
import LoadingState from '../ui/LoadingState';
import Toast from '../ui/Toast';

const DEFAULT_SETTINGS = {
	colors: {
		accent: '#00a3a3',
		accent_dark: '#008585',
		accent_soft: '#effafb',
		// Verified contrast-safe text colour for the shipped accent — see
		// AppearanceSettings::defaults() in PHP. Not merchant-editable; a
		// customised accent/accent_soft pair is derived instead (below).
		accent_text: '#0a7f78',
		text: '#0f172a',
		text_muted: '#64748b',
		border: '#e2e8f0',
		surface: '#fafbfc',
		surface_elevated: '#ffffff',
	},
	typography: {
		font_family: '',
		scale: 'default',
		label_weight: '600',
	},
	layout: {
		density: 'default',
		panel_max_width: '',
		group_style: 'card',
	},
};

const TYPE_PRESETS = {
	compact: {
		font_size_eyebrow: '0.6875rem',
		font_size_title: '1rem',
		font_size_heading: '0.875rem',
		font_size_label: '0.75rem',
		font_size_body: '0.8125rem',
		font_size_caption: '0.6875rem',
		font_size_price: '0.75rem',
	},
	default: {
		font_size_eyebrow: '0.75rem',
		font_size_title: '1.125rem',
		font_size_heading: '0.9375rem',
		font_size_label: '0.8125rem',
		font_size_body: '0.875rem',
		font_size_caption: '0.75rem',
		font_size_price: '0.8125rem',
	},
	comfortable: {
		font_size_eyebrow: '0.8125rem',
		font_size_title: '1.25rem',
		font_size_heading: '1.0625rem',
		font_size_label: '0.875rem',
		font_size_body: '1rem',
		font_size_caption: '0.8125rem',
		font_size_price: '0.875rem',
	},
};

const LAYOUT_PRESETS = {
	compact: {
		space_field: '0.5rem',
		space_group: '0.75rem',
		space_panel: '0.75rem',
		textarea_min_height: '4.5rem',
		control_height: '2.25rem',
	},
	default: {
		space_field: '0.625rem',
		space_group: '1rem',
		space_panel: '0.875rem',
		textarea_min_height: '5.5rem',
		control_height: '2.5rem',
	},
	comfortable: {
		space_field: '0.75rem',
		space_group: '1.25rem',
		space_panel: '1rem',
		textarea_min_height: '6.5rem',
		control_height: '2.75rem',
	},
};

// Mirrors AppearanceCssGenerator's WCAG derivation in PHP so the admin
// preview shows the same --saue-accent-text the storefront will render.
// --saue-accent itself is never touched here either.
const hexToRgb = ( hex ) => {
	let value = String( hex || '' )
		.trim()
		.replace( /^#/, '' );

	if ( /^[a-fA-F0-9]{3}$/.test( value ) ) {
		value =
			value[ 0 ] +
			value[ 0 ] +
			value[ 1 ] +
			value[ 1 ] +
			value[ 2 ] +
			value[ 2 ];
	}

	if ( ! /^[a-fA-F0-9]{6}$/.test( value ) ) {
		return null;
	}

	return [
		parseInt( value.slice( 0, 2 ), 16 ),
		parseInt( value.slice( 2, 4 ), 16 ),
		parseInt( value.slice( 4, 6 ), 16 ),
	];
};

const relativeLuminance = ( [ r, g, b ] ) => {
	const channel = ( v ) => {
		const c = v / 255;
		return c <= 0.03928 ? c / 12.92 : ( ( c + 0.055 ) / 1.055 ) ** 2.4;
	};
	return (
		0.2126 * channel( r ) + 0.7152 * channel( g ) + 0.0722 * channel( b )
	);
};

const contrastRatio = ( rgbA, rgbB ) => {
	const lA = relativeLuminance( rgbA );
	const lB = relativeLuminance( rgbB );
	const lighter = Math.max( lA, lB );
	const darker = Math.min( lA, lB );
	return ( lighter + 0.05 ) / ( darker + 0.05 );
};

const rgbToHsl = ( [ r8, g8, b8 ] ) => {
	const r = r8 / 255;
	const g = g8 / 255;
	const b = b8 / 255;
	const max = Math.max( r, g, b );
	const min = Math.min( r, g, b );
	const l = ( max + min ) / 2;

	if ( max === min ) {
		return [ 0, 0, l ];
	}

	const d = max - min;
	const s = l > 0.5 ? d / ( 2 - max - min ) : d / ( max + min );
	let h;

	if ( max === r ) {
		h = ( ( g - b ) / d ) % 6;
	} else if ( max === g ) {
		h = ( b - r ) / d + 2;
	} else {
		h = ( r - g ) / d + 4;
	}

	h *= 60;

	if ( h < 0 ) {
		h += 360;
	}

	return [ h, s, l ];
};

const hslToRgb = ( h, s, l ) => {
	if ( s === 0 ) {
		const v = Math.round( l * 255 );
		return [ v, v, v ];
	}

	const c = ( 1 - Math.abs( 2 * l - 1 ) ) * s;
	const x = c * ( 1 - Math.abs( ( ( h / 60 ) % 2 ) - 1 ) );
	const m = l - c / 2;
	let r;
	let g;
	let b;

	if ( h < 60 ) {
		[ r, g, b ] = [ c, x, 0 ];
	} else if ( h < 120 ) {
		[ r, g, b ] = [ x, c, 0 ];
	} else if ( h < 180 ) {
		[ r, g, b ] = [ 0, c, x ];
	} else if ( h < 240 ) {
		[ r, g, b ] = [ 0, x, c ];
	} else if ( h < 300 ) {
		[ r, g, b ] = [ x, 0, c ];
	} else {
		[ r, g, b ] = [ c, 0, x ];
	}

	return [
		Math.round( ( r + m ) * 255 ),
		Math.round( ( g + m ) * 255 ),
		Math.round( ( b + m ) * 255 ),
	];
};

const rgbToHex = ( [ r, g, b ] ) =>
	'#' +
	[ r, g, b ].map( ( v ) => v.toString( 16 ).padStart( 2, '0' ) ).join( '' );

const deriveTextSafeColor = ( hex, backgroundHex, minContrast, fallback ) => {
	const rgb = hexToRgb( hex );
	const bgRgb = hexToRgb( backgroundHex );

	if ( ! rgb || ! bgRgb ) {
		return fallback;
	}

	if ( contrastRatio( rgb, bgRgb ) >= minContrast ) {
		return hex.toLowerCase();
	}

	const [ h, s, l ] = rgbToHsl( rgb );

	for ( let step = 1; step <= 100; step++ ) {
		const candidateL = Math.max( 0, l - step / 100 );
		const candidateRgb = hslToRgb( h, s, candidateL );

		if ( contrastRatio( candidateRgb, bgRgb ) >= minContrast ) {
			return rgbToHex( candidateRgb );
		}

		if ( candidateL <= 0 ) {
			break;
		}
	}

	return fallback;
};

const accentTextColor = ( accent, accentSoft ) => {
	const isDefaultPair =
		accent.toLowerCase() === DEFAULT_SETTINGS.colors.accent.toLowerCase() &&
		accentSoft.toLowerCase() ===
			DEFAULT_SETTINGS.colors.accent_soft.toLowerCase();

	if ( isDefaultPair ) {
		return DEFAULT_SETTINGS.colors.accent_text;
	}

	return deriveTextSafeColor(
		accent,
		accentSoft,
		4.5,
		DEFAULT_SETTINGS.colors.accent_text
	);
};

const mergeSettings = ( base, override ) => ( {
	colors: { ...base.colors, ...( override?.colors || {} ) },
	typography: { ...base.typography, ...( override?.typography || {} ) },
	layout: { ...base.layout, ...( override?.layout || {} ) },
} );

const buildPreviewStyle = ( settings ) => {
	const scale = TYPE_PRESETS[ settings.typography.scale ] || TYPE_PRESETS.default;
	const density = LAYOUT_PRESETS[ settings.layout.density ] || LAYOUT_PRESETS.default;
	const { colors, typography, layout } = settings;

	return {
		'--saue-accent': colors.accent,
		'--saue-accent-dark': colors.accent_dark,
		'--saue-accent-soft': colors.accent_soft,
		'--saue-accent-text': accentTextColor(
			colors.accent,
			colors.accent_soft
		),
		'--saue-border': colors.border,
		'--saue-text': colors.text,
		'--saue-text-muted': colors.text_muted,
		'--saue-surface': colors.surface,
		'--saue-surface-elevated': colors.surface_elevated,
		'--saue-font-family': typography.font_family || 'inherit',
		'--saue-font-size-eyebrow': scale.font_size_eyebrow,
		'--saue-font-size-title': scale.font_size_title,
		'--saue-font-size-heading': scale.font_size_heading,
		'--saue-font-size-label': scale.font_size_label,
		'--saue-font-size-body': scale.font_size_body,
		'--saue-font-size-caption': scale.font_size_caption,
		'--saue-font-size-price': scale.font_size_price,
		'--saue-font-weight-label': typography.label_weight,
		'--saue-space-field': density.space_field,
		'--saue-space-group': density.space_group,
		'--saue-space-panel': density.space_panel,
		'--saue-control-height': density.control_height,
		'--saue-textarea-min-height': density.textarea_min_height,
		'--saue-panel-max-width': layout.panel_max_width || '100%',
	};
};

/**
 * A colour is a swatch you click, not a 200 px saturation square that is always
 * open. Eight open pickers used to push the Save button 3 460 px down the page.
 */
const ColorField = ( { label, value, onChange } ) => {
	const hex = String( value || '' ).toUpperCase();

	return (
		<div className="saue-color-field">
			<span className="saue-color-field__label">{ label }</span>
			<Dropdown
				popoverProps={ { placement: 'bottom-start' } }
				renderToggle={ ( { isOpen, onToggle } ) => (
					<button
						type="button"
						className="saue-color-field__swatch"
						onClick={ onToggle }
						aria-expanded={ isOpen }
						aria-label={ sprintf(
							/* translators: 1: colour setting name, 2: current hex value. */
							__( '%1$s, currently %2$s. Choose a colour', 'dhyan-product-options' ),
							label,
							hex
						) }
					>
						<span
							className="saue-color-field__chip"
							style={ { background: value } }
							aria-hidden="true"
						/>
						<span className="saue-color-field__value">{ hex }</span>
					</button>
				) }
				renderContent={ () => (
					<div className="saue-color-field__panel">
						<ColorPicker
							color={ value }
							onChange={ ( newColor ) => onChange(
								typeof newColor === 'string' ? newColor : ( newColor?.hex || value )
							) }
							enableAlpha={ false }
						/>
						<TextControl
							/* translators: %s: colour setting name. */
							label={ sprintf( __( '%s hex value', 'dhyan-product-options' ), label ) }
							value={ value }
							onChange={ onChange }
							__nextHasNoMarginBottom
						/>
					</div>
				) }
			/>
		</div>
	);
};

/*
 * Mirrors the real markup rendered by AddOnGroup.jsx / the field components /
 * PriceSummary.jsx on the storefront (not an idealized mockup) so this preview
 * matches what merchants actually see on the product page.
 */
const AppearancePreview = ( { style } ) => (
	<div
		className="saue-appearance-preview"
		role="group"
		aria-label={ __( 'Preview of the add-on panel as shoppers see it', 'dhyan-product-options' ) }
	>
		<div className="saue-addon-wrapper" style={ style }>
			<div className="saue-addon-group">
				<div className="saue-addon-group__header">
					<p className="saue-addon-group__title">{ __( 'Gift options', 'dhyan-product-options' ) }</p>
					<p className="saue-addon-group__description">{ __( 'Choose how we should package your item.', 'dhyan-product-options' ) }</p>
					<p className="saue-addon-group__required-note">
						<span className="saue-field__required" aria-hidden="true">*</span> { __( 'Required fields', 'dhyan-product-options' ) }
					</p>
				</div>
				<div className="saue-addon-group__fields">
					<fieldset className="saue-field saue-field--checkbox-group saue-field--required">
						<legend className="saue-field__label">
							{ __( 'Dietary preferences', 'dhyan-product-options' ) }
							<span className="saue-field__required" aria-hidden="true"> *</span>
						</legend>
						<p className="saue-field__description">{ __( 'We will substitute items where possible.', 'dhyan-product-options' ) }</p>
						<div className="saue-field__options">
							<label className="saue-field__option-row">
								<input type="checkbox" className="saue-field__checkbox" readOnly checked />
								<span className="saue-field__option">
									<span>{ __( 'Gluten-free', 'dhyan-product-options' ) }</span>
									<span className="saue-option-price">+$2.00</span>
								</span>
							</label>
							<label className="saue-field__option-row">
								<input type="checkbox" className="saue-field__checkbox" readOnly />
								<span className="saue-field__option">
									<span>{ __( 'Nut-free', 'dhyan-product-options' ) }</span>
									<span className="saue-option-price">+$1.00</span>
								</span>
							</label>
						</div>
					</fieldset>
					<div className="saue-field saue-field--textarea">
						<label className="saue-field__label" htmlFor="saue-preview-note">{ __( 'Delivery note', 'dhyan-product-options' ) }</label>
						<textarea
							id="saue-preview-note"
							className="saue-field__control"
							readOnly
							placeholder={ __( 'Leave at door, ring bell, etc.', 'dhyan-product-options' ) }
							defaultValue=""
						/>
					</div>
				</div>
			</div>
			<div className="saue-price-summary">
				<span className="saue-price-summary__addons">
					{ sprintf(
						/* translators: %s: add-ons total with currency symbol. */
						__( 'Add-ons: %s', 'dhyan-product-options' ),
						'$3.00'
					) }
				</span>
				<span className="saue-price-summary__total">
					{ sprintf(
						/* translators: %s: total price with currency symbol. */
						__( 'Total: %s', 'dhyan-product-options' ),
						'$24.00'
					) }
				</span>
			</div>
		</div>
	</div>
);

const AppearanceSettings = () => {
	const [ settings, setSettings ] = useState( DEFAULT_SETTINGS );
	const [ loading, setLoading ] = useState( true );
	const [ saving, setSaving ] = useState( false );
	const [ notice, setNotice ] = useState( null );

	const previewStyle = useMemo( () => buildPreviewStyle( settings ), [ settings ] );

	useEffect( () => {
		const load = async () => {
			try {
				const response = await apiFetch( { path: '/saue/v1/appearance' } );
				setSettings( mergeSettings( DEFAULT_SETTINGS, response.settings ) );
			} catch {
				setNotice( { type: 'error', message: __( 'Could not load appearance settings.', 'dhyan-product-options' ) } );
			} finally {
				setLoading( false );
			}
		};

		load();
	}, [] );

	const updateColor = ( key, value ) => {
		setSettings( ( current ) => ( {
			...current,
			colors: { ...current.colors, [ key ]: value },
		} ) );
	};

	const updateTypography = ( key, value ) => {
		setSettings( ( current ) => ( {
			...current,
			typography: { ...current.typography, [ key ]: value },
		} ) );
	};

	const updateLayout = ( key, value ) => {
		setSettings( ( current ) => ( {
			...current,
			layout: { ...current.layout, [ key ]: value },
		} ) );
	};

	const save = async () => {
		setSaving( true );
		setNotice( null );

		try {
			const response = await apiFetch( {
				path: '/saue/v1/appearance',
				method: 'PUT',
				data: settings,
			} );
			setSettings( mergeSettings( DEFAULT_SETTINGS, response.settings ) );
			setNotice( { type: 'success', message: __( 'Appearance settings saved.', 'dhyan-product-options' ) } );
		} catch ( error ) {
			setNotice( {
				type: 'error',
				message: error?.message || __( 'Could not save appearance settings.', 'dhyan-product-options' ),
			} );
		} finally {
			setSaving( false );
		}
	};

	const reset = () => {
		setSettings( DEFAULT_SETTINGS );
	};

	if ( loading ) {
		return (
			<AdminShell>
				<PageHeader
					title={ __( 'Appearance', 'dhyan-product-options' ) }
					description={ __( 'Customize colors, typography, and layout for add-on fields on product pages. Changes apply store-wide.', 'dhyan-product-options' ) }
				/>
				<LoadingState label={ __( 'Loading appearance settings…', 'dhyan-product-options' ) } />
			</AdminShell>
		);
	}

	return (
		<AdminShell>
			<PageHeader
				title={ __( 'Appearance', 'dhyan-product-options' ) }
				description={ __( 'Customize colors, typography, and layout for add-on fields on product pages. Changes apply store-wide.', 'dhyan-product-options' ) }
			/>

			<Toast notice={ notice } onDismiss={ () => setNotice( null ) } />

			<div className="saue-appearance-layout">
				<div className="saue-appearance-layout__settings">
					<FormSection
						title={ __( 'Brand colors', 'dhyan-product-options' ) }
						description={ __( 'Accent colors used for selected options, prices, and focus states.', 'dhyan-product-options' ) }
					>
						<div className="saue-color-grid">
							<ColorField label={ __( 'Accent', 'dhyan-product-options' ) } value={ settings.colors.accent } onChange={ ( v ) => updateColor( 'accent', v ) } />
							<ColorField label={ __( 'Accent hover', 'dhyan-product-options' ) } value={ settings.colors.accent_dark } onChange={ ( v ) => updateColor( 'accent_dark', v ) } />
							<ColorField label={ __( 'Selected background', 'dhyan-product-options' ) } value={ settings.colors.accent_soft } onChange={ ( v ) => updateColor( 'accent_soft', v ) } />
							<ColorField label={ __( 'Text', 'dhyan-product-options' ) } value={ settings.colors.text } onChange={ ( v ) => updateColor( 'text', v ) } />
							<ColorField label={ __( 'Muted text', 'dhyan-product-options' ) } value={ settings.colors.text_muted } onChange={ ( v ) => updateColor( 'text_muted', v ) } />
							<ColorField label={ __( 'Borders', 'dhyan-product-options' ) } value={ settings.colors.border } onChange={ ( v ) => updateColor( 'border', v ) } />
						</div>
					</FormSection>

					<FormSection
						title={ __( 'Backgrounds', 'dhyan-product-options' ) }
						description={ __( 'Panel background sits behind group headers and the price summary. Field background is used for cards, option rows, and inputs. Keep these in contrast with your Text color above — Text does not change these, so a light Text color needs a dark background here (and vice versa) or labels will be unreadable.', 'dhyan-product-options' ) }
					>
						<div className="saue-color-grid">
							<ColorField label={ __( 'Panel background', 'dhyan-product-options' ) } value={ settings.colors.surface } onChange={ ( v ) => updateColor( 'surface', v ) } />
							<ColorField label={ __( 'Field background', 'dhyan-product-options' ) } value={ settings.colors.surface_elevated } onChange={ ( v ) => updateColor( 'surface_elevated', v ) } />
						</div>
					</FormSection>

					<FormSection
						title={ __( 'Typography', 'dhyan-product-options' ) }
						description={ __( 'Control type scale and label weight. Font family inherits from your theme when left empty.', 'dhyan-product-options' ) }
					>
						<div className="saue-form-grid saue-form-grid--2">
							<FormField>
								<SelectControl
									label={ __( 'Type scale', 'dhyan-product-options' ) }
									value={ settings.typography.scale }
									options={ [
										{ label: __( 'Compact', 'dhyan-product-options' ), value: 'compact' },
										{ label: __( 'Default', 'dhyan-product-options' ), value: 'default' },
										{ label: __( 'Comfortable', 'dhyan-product-options' ), value: 'comfortable' },
									] }
									onChange={ ( value ) => updateTypography( 'scale', value ) }
								/>
							</FormField>
							<FormField>
								<SelectControl
									label={ __( 'Label weight', 'dhyan-product-options' ) }
									value={ settings.typography.label_weight }
									options={ [
										{ label: __( 'Medium (500)', 'dhyan-product-options' ), value: '500' },
										{ label: __( 'Semibold (600)', 'dhyan-product-options' ), value: '600' },
										{ label: __( 'Bold (700)', 'dhyan-product-options' ), value: '700' },
									] }
									onChange={ ( value ) => updateTypography( 'label_weight', value ) }
								/>
							</FormField>
							<FormField className="saue-form-grid__full">
								<TextControl
									label={ __( 'Font family (optional)', 'dhyan-product-options' ) }
									value={ settings.typography.font_family }
									onChange={ ( value ) => updateTypography( 'font_family', value ) }
									placeholder={ __( 'inherit from theme', 'dhyan-product-options' ) }
									help={ __( 'Font names separated by commas, for example: Inter, system-ui, sans-serif. Put a name with spaces in single quotes. Only letters, numbers, spaces, hyphens and single quotes are saved.', 'dhyan-product-options' ) }
								/>
							</FormField>
						</div>
					</FormSection>

					<FormSection
						title={ __( 'Layout', 'dhyan-product-options' ) }
						description={ __( 'Spacing density and maximum width for the add-on panel on product pages.', 'dhyan-product-options' ) }
					>
						<div className="saue-form-grid saue-form-grid--2">
							<FormField>
								<SelectControl
									label={ __( 'Density', 'dhyan-product-options' ) }
									value={ settings.layout.density }
									options={ [
										{ label: __( 'Compact', 'dhyan-product-options' ), value: 'compact' },
										{ label: __( 'Default', 'dhyan-product-options' ), value: 'default' },
										{ label: __( 'Comfortable', 'dhyan-product-options' ), value: 'comfortable' },
									] }
									onChange={ ( value ) => updateLayout( 'density', value ) }
								/>
							</FormField>
							<FormField>
								<TextControl
									label={ __( 'Max panel width', 'dhyan-product-options' ) }
									value={ settings.layout.panel_max_width }
									onChange={ ( value ) => updateLayout( 'panel_max_width', value ) }
									placeholder="100%"
									help={ __( 'Optional. Examples: 42rem, 640px, 100%', 'dhyan-product-options' ) }
								/>
							</FormField>
						</div>
					</FormSection>

					<div className="saue-actions-bar">
						<div className="saue-actions-bar__inner">
							<Button variant="primary" onClick={ save } isBusy={ saving } disabled={ saving }>
								{ saving ? __( 'Saving…', 'dhyan-product-options' ) : __( 'Save appearance', 'dhyan-product-options' ) }
							</Button>
							<Button variant="secondary" onClick={ reset } disabled={ saving }>
								{ __( 'Reset to defaults', 'dhyan-product-options' ) }
							</Button>
						</div>
					</div>
				</div>

				<div className="saue-appearance-layout__preview">
					<FormSection
						title={ __( 'Live preview', 'dhyan-product-options' ) }
						description={ __( 'Preview updates as you change settings. Save to apply on the storefront.', 'dhyan-product-options' ) }
					>
						<AppearancePreview style={ previewStyle } />
					</FormSection>
				</div>
			</div>
		</AdminShell>
	);
};

export default AppearanceSettings;
