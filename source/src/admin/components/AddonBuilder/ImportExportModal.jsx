import { useRef, useState } from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';
import { __ } from '@wordpress/i18n';
import {
	Button,
	Modal,
	Notice,
	TextareaControl,
} from '@wordpress/components';
import { MODAL_OVERLAY_CLASS } from '../ui/ConfirmDialog';
import ProductAddonsImport from './ProductAddonsImport';

/**
 * Whether the "From WooCommerce Product Add-Ons" tab is offered: only while
 * that extension is active (AdminController::scriptData(); wp_localize_script
 * sends true as "1").
 *
 * @return {boolean} Offer the tab.
 */
export const productAddonsImportAvailable = () => {
	const flag = window.SAUE_ADMIN?.productAddonsImport;

	return flag === true || flag === '1' || flag === 1;
};

const TABS = [ 'json', 'product-addons' ];

/**
 * Tab strip in the same style and keyboard behaviour as the field tabs
 * (GroupEditor FieldTabs): Left/Right move, Home/End jump.
 *
 * @param {Object}   props
 * @param {string}   props.current  Selected tab.
 * @param {Function} props.onSelect Called with the tab to select.
 */
const ImportTabs = ( { current, onSelect } ) => {
	const titles = {
		json: __( 'Dhyan Product Options JSON', 'dhyan-product-options' ),
		'product-addons': __( 'From WooCommerce Product Add-Ons', 'dhyan-product-options' ),
	};

	const onKeyDown = ( event ) => {
		const index = TABS.indexOf( current );
		const next = {
			ArrowRight: ( index + 1 ) % TABS.length,
			ArrowLeft: ( index + TABS.length - 1 ) % TABS.length,
			Home: 0,
			End: TABS.length - 1,
		}[ event.key ];

		if ( next === undefined ) {
			return;
		}

		event.preventDefault();
		onSelect( TABS[ next ] );
		document.getElementById( `saue-import-tab-${ TABS[ next ] }` )?.focus();
	};

	return (
		<div className="saue-field-tabs__list saue-import-modal__tabs" role="tablist" onKeyDown={ onKeyDown }>
			{ TABS.map( ( tab ) => (
				<button
					key={ tab }
					type="button"
					role="tab"
					id={ `saue-import-tab-${ tab }` }
					aria-selected={ current === tab }
					aria-controls="saue-import-panel"
					tabIndex={ current === tab ? 0 : -1 }
					className={ `saue-field-tabs__tab${ current === tab ? ' is-active' : '' }` }
					onClick={ () => onSelect( tab ) }
				>
					{ titles[ tab ] }
				</button>
			) ) }
		</div>
	);
};

const ImportExportModal = ( { isOpen, onClose, onImported, initialTab = 'json', onGroupsChanged, onOpenGroup } ) => {
	const fileInputRef = useRef( null );
	const [ tab, setTab ] = useState( null );
	const [ jsonText, setJsonText ] = useState( '' );
	const [ importing, setImporting ] = useState( false );
	const [ error, setError ] = useState( null );

	if ( ! isOpen ) {
		return null;
	}

	const handleClose = () => {
		setJsonText( '' );
		setError( null );
		setTab( null );
		onClose();
	};

	const withProductAddons = productAddonsImportAvailable();
	const currentTab = withProductAddons ? ( tab || initialTab ) : 'json';

	const parsePayload = ( raw ) => {
		const parsed = JSON.parse( raw );

		if ( ! parsed || typeof parsed !== 'object' ) {
			throw new Error( __( 'Import file must contain a JSON object.', 'dhyan-product-options' ) );
		}

		return parsed;
	};

	const handleImport = async () => {
		setImporting( true );
		setError( null );

		try {
			const payload = parsePayload( jsonText );
			const group = payload?.group && typeof payload.group === 'object' ? payload.group : payload;
			const fields = Array.isArray( group?.fields ) ? group.fields : [];

			if ( ! group?.name || typeof group.name !== 'string' || ! group.name.trim() ) {
				throw new Error( __( 'Import JSON must include a group name.', 'dhyan-product-options' ) );
			}

			if ( fields.length === 0 ) {
				throw new Error( __( 'Import must include at least one field in group.fields.', 'dhyan-product-options' ) );
			}

			const response = await apiFetch( {
				path: '/saue/v1/addons/import',
				method: 'POST',
				data: payload,
			} );

			onImported( response.group, Array.isArray( response.warnings ) ? response.warnings : [] );
			handleClose();
		} catch ( importError ) {
			setError( importError?.message || __( 'Import failed. Check the JSON format and try again.', 'dhyan-product-options' ) );
		} finally {
			setImporting( false );
		}
	};

	const handleFileChange = ( event ) => {
		const file = event.target.files?.[ 0 ];

		if ( ! file ) {
			return;
		}

		const reader = new FileReader();

		reader.onload = () => {
			setJsonText( String( reader.result || '' ) );
			setError( null );
		};

		reader.onerror = () => {
			setError( __( 'Could not read the selected file.', 'dhyan-product-options' ) );
		};

		reader.readAsText( file );
		event.target.value = '';
	};

	return (
		<Modal
			title={ withProductAddons ? __( 'Import add-on groups', 'dhyan-product-options' ) : __( 'Import add-on group', 'dhyan-product-options' ) }
			onRequestClose={ handleClose }
			className="saue-import-modal"
			overlayClassName={ MODAL_OVERLAY_CLASS }
		>
			{ withProductAddons && <ImportTabs current={ currentTab } onSelect={ setTab } /> }
			{ currentTab === 'product-addons' ? (
				<div id="saue-import-panel" role="tabpanel" aria-labelledby="saue-import-tab-product-addons">
					<ProductAddonsImport
						onGroupsChanged={ onGroupsChanged }
						onOpenGroup={ onOpenGroup ? ( groupId ) => {
							handleClose();
							onOpenGroup( groupId );
						} : undefined }
					/>
				</div>
			) : (
				<div id="saue-import-panel" role={ withProductAddons ? 'tabpanel' : undefined } aria-labelledby={ withProductAddons ? 'saue-import-tab-json' : undefined }>
			<p className="text-sm text-muted">
				{ __( 'Paste exported Dhyan Product Options JSON or choose a `.json` file. Imported groups are saved as drafts so you can review scope and assignments before publishing.', 'dhyan-product-options' ) }
			</p>

			{ error && (
				<Notice status="error" isDismissible={ false }>
					{ error }
				</Notice>
			) }

			<div className="saue-import-modal__actions">
				<input
					ref={ fileInputRef }
					type="file"
					accept="application/json,.json"
					className="hidden"
					onChange={ handleFileChange }
				/>
				<Button variant="secondary" onClick={ () => fileInputRef.current?.click() }>
					{ __( 'Choose JSON file', 'dhyan-product-options' ) }
				</Button>
			</div>

			<TextareaControl
				label={ __( 'JSON payload', 'dhyan-product-options' ) }
				help={ __( 'Expected format: { schema_version, group: { name, fields, … } }', 'dhyan-product-options' ) }
				value={ jsonText }
				onChange={ setJsonText }
				rows={ 12 }
			/>

			<div className="saue-import-modal__footer">
				<Button variant="primary" isBusy={ importing } onClick={ handleImport } disabled={ ! jsonText.trim() }>
					{ __( 'Import group', 'dhyan-product-options' ) }
				</Button>
				<Button variant="secondary" onClick={ handleClose }>
					{ __( 'Cancel', 'dhyan-product-options' ) }
				</Button>
			</div>
				</div>
			) }
		</Modal>
	);
};

export default ImportExportModal;
