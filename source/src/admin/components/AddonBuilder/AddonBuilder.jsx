import { useEffect, useMemo, useState } from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';
import { __, _n, sprintf } from '@wordpress/i18n';
import {
	Button,
	DropdownMenu,
	ExternalLink,
	FormToggle,
	MenuGroup,
	MenuItem,
	SearchControl,
	SelectControl,
} from '@wordpress/components';
import GroupEditor from './GroupEditor';
import ImportExportModal, { productAddonsImportAvailable } from './ImportExportModal';
import TemplatePickerModal from './TemplatePickerModal';
import StarterGroups from './StarterGroups';
import AdminShell from '../ui/AdminShell';
import PageHeader from '../ui/PageHeader';
import LoadingState from '../ui/LoadingState';
import ErrorState from '../ui/ErrorState';
import StatusBadge from '../ui/StatusBadge';
import Toast from '../ui/Toast';
import ConfirmDialog from '../ui/ConfirmDialog';
import { downloadJson, slugifyFilename } from '../../utils/downloadJson';
import { hasConditionKeys, resolveConditionKeys, withoutConditionKeys } from '../../utils/starterGroups';
import { demoUrl } from '../../utils/proInfo';
import {
	DEFAULT_GROUP_PRIORITY,
	groupPriority,
	reorderGroups,
	sortGroupsByDisplayOrder,
} from '../../utils/groupOrder';
import {
	assignmentBadge,
	editableGroup,
	idsToName,
	inlineErrorFor,
	isConfirmedStoreWide,
	keepAssignmentsPayload,
	liveMessage,
	missingTarget,
	missingTargetText,
	needsAssignmentToggleText,
	newGroupAssignment,
	saveNeedsStoreWideConfirmation,
	savePayload,
	shownOnLabel,
	storeWideConfirmTexts,
	STATUS_NEEDS_ASSIGNMENT,
	toggleCheck,
} from '../../utils/groupAssignment';

const STATUS_FILTERS = [
	{ label: __( 'All statuses', 'dhyan-product-options' ), value: 'all' },
	{ label: __( 'Active', 'dhyan-product-options' ), value: 'active' },
	{ label: __( 'Draft', 'dhyan-product-options' ), value: 'draft' },
	{ label: __( 'Inactive', 'dhyan-product-options' ), value: 'inactive' },
	{ label: __( 'Template', 'dhyan-product-options' ), value: 'template' },
];

const matchesSearch = ( group, term ) => {
	if ( ! term ) {
		return true;
	}

	const needle = term.trim().toLowerCase();

	return [ group.name, group.description ]
		.filter( Boolean )
		.some( ( value ) => String( value ).toLowerCase().includes( needle ) );
};

// Onboarding W4: a new group starts on "Specific product" with nothing
// chosen (was all products), and its one field is unpriced.
export const emptyGroup = () => ( {
	name: '',
	description: '',
	...newGroupAssignment(),
	status: 'active',
	priority: DEFAULT_GROUP_PRIORITY,
	fields: [
		{
			label: __( 'Gift Wrapping', 'dhyan-product-options' ),
			name: 'gift_wrapping',
			type: 'checkbox',
			required: false,
			options: [],
			pricing: [ { option_value: null, pricing_type: 'fixed', price: 0 } ],
		},
	],
} );

const AddonBuilder = () => {
	const [ groups, setGroups ] = useState( [] );
	const [ loading, setLoading ] = useState( true );
	const [ loadError, setLoadError ] = useState( null );
	const [ saving, setSaving ] = useState( false );
	const [ notice, setNotice ] = useState( null );
	const [ editing, setEditing ] = useState( null );
	const [ importOpen, setImportOpen ] = useState( false );
	const [ importTab, setImportTab ] = useState( 'json' );
	const [ templateOpen, setTemplateOpen ] = useState( false );
	const [ pendingDelete, setPendingDelete ] = useState( null );
	const [ deleting, setDeleting ] = useState( false );
	const [ statusFilter, setStatusFilter ] = useState( 'all' );
	const [ search, setSearch ] = useState( '' );
	const [ togglingId, setTogglingId ] = useState( null );
	const [ dragIndex, setDragIndex ] = useState( null );
	const [ dropIndex, setDropIndex ] = useState( null );
	const [ reordering, setReordering ] = useState( false );
	// The group as last loaded or saved (null for a new one): the "All
	// products" confirmation compares against it (P3 §5.2).
	const [ editingOriginal, setEditingOriginal ] = useState( null );
	const [ assignmentError, setAssignmentError ] = useState( null );
	const [ starterName, setStarterName ] = useState( null );
	const [ pendingStoreWide, setPendingStoreWide ] = useState( null );
	// Product and category names for the list and the post-save message:
	// { product: { [id]: { label, url } }, category: { [id]: { label } } }.
	const [ names, setNames ] = useState( { product: {}, category: {} } );

	const rememberNames = ( type, items ) => {
		if ( ! Array.isArray( items ) || items.length === 0 ) {
			return;
		}

		setNames( ( current ) => {
			const next = { ...( current[ type ] || {} ) };
			items.forEach( ( item ) => {
				next[ item.id ] = { label: item.label, url: item.url || null };
			} );
			return { ...current, [ type ]: next };
		} );
	};

	const openEditor = ( group, starter = null ) => {
		setEditing( group.id ? editableGroup( group ) : group );
		setEditingOriginal( group.id ? group : null );
		setAssignmentError( null );
		setStarterName( starter );
	};

	// A starter card (or "Start blank" with null) opens an unsaved group.
	const startFrom = ( starter ) => {
		setNotice( null );
		openEditor( starter ? starter.group() : emptyGroup(), starter ? starter.title : null );
	};

	const openImport = ( tab = 'json' ) => {
		setImportTab( tab );
		setImportOpen( true );
	};

	// A draft made by the Product Add-Ons importer, opened from its report.
	const openImportedGroup = async ( groupId ) => {
		try {
			const response = await apiFetch( { path: `/saue/v1/addons/${ groupId }` } );

			if ( response?.group ) {
				openEditor( response.group );
			}
		} catch ( error ) {
			setNotice( { type: 'error', message: error?.message || __( 'The add-on group could not be loaded.', 'dhyan-product-options' ) } );
		}
	};

	const closeEditor = () => {
		setEditing( null );
		setEditingOriginal( null );
		setAssignmentError( null );
		setStarterName( null );
	};

	// Hooks stay above the `editing` branch below: an early return must not
	// change how many hooks this component runs.
	const visibleGroups = useMemo( () => sortGroupsByDisplayOrder(
		groups.filter( ( group ) => (
			( statusFilter === 'all' || group.status === statusFilter )
			&& matchesSearch( group, search )
		) )
	), [ groups, statusFilter, search ] );

	const loadGroups = async () => {
		setLoading( true );
		setLoadError( null );

		try {
			const response = await apiFetch( { path: '/saue/v1/addons' } );
			setGroups( response.groups || [] );
		} catch ( error ) {
			// Never fall through to the empty state here: "you have no groups"
			// and "we could not reach your site" must not look the same.
			setLoadError( error?.message || __( 'The add-on groups could not be loaded.', 'dhyan-product-options' ) );
		} finally {
			setLoading( false );
		}
	};

	useEffect( () => {
		loadGroups();
	}, [] );

	// Names for the "Shown on" column ("Product: Classic Hoodie"), asked for
	// by ID so a product outside the first results still has its name.
	useEffect( () => {
		const wanted = idsToName( groups );

		[ [ 'product', wanted.products, '/saue/v1/lookup/products', 'products' ], [ 'category', wanted.categories, '/saue/v1/lookup/categories', 'categories' ] ]
			.forEach( ( [ type, ids, path, key ] ) => {
				const missing = ids.filter( ( id ) => ! names[ type ]?.[ id ] ).slice( 0, 100 );

				if ( missing.length === 0 ) {
					return;
				}

				apiFetch( { path: `${ path }?include=${ missing.join( ',' ) }` } )
					.then( ( response ) => rememberNames( type, response[ key ] ) )
					.catch( () => {} );
			} );
	}, [ groups ] );

	const saveGroup = async ( confirmed = false ) => {
		setSaving( true );
		setNotice( null );
		setAssignmentError( null );

		const hexPattern = /^#[0-9a-fA-F]{6}$/;
		const invalidColorOption = ( editing.fields || [] )
			.filter( ( field ) => field.type === 'image_select' )
			.flatMap( ( field ) => ( field.options || [] ).map( ( option ) => ( { field, option } ) ) )
			.find( ( { option } ) => option.color && ! hexPattern.test( String( option.color ).trim() ) );

		if ( invalidColorOption ) {
			const label = invalidColorOption.option.label || invalidColorOption.option.value || __( 'option', 'dhyan-product-options' );
			setNotice( {
				type: 'error',
				message: sprintf(
					/* translators: %s: option label */
					__( 'Invalid color for option "%s". Use a 6-digit hex value like #1a1a1a.', 'dhyan-product-options' ),
					label
				),
			} );
			setSaving( false );
			return;
		}

		// Onboarding W4: a product or category scope needs its target first.
		if ( missingTarget( editing ) ) {
			setAssignmentError( missingTargetText( editing.scope ) );
			setSaving( false );
			return;
		}

		// P3 §5.2: going live on every product is confirmed on purpose.
		if ( ! confirmed && saveNeedsStoreWideConfirmation( editing, editingOriginal ) ) {
			setPendingStoreWide( { kind: 'save', group: editing } );
			setSaving( false );
			return;
		}

		try {
			const isNew = ! editing.id;
			// A starter's condition names its subject field by key (it has
			// no ID yet): create the group, then set the condition on the
			// saved field IDs.
			const twoStep = isNew && hasConditionKeys( editing );
			const response = await apiFetch( {
				path: isNew ? '/saue/v1/addons' : `/saue/v1/addons/${ editing.id }`,
				method: isNew ? 'POST' : 'PUT',
				data: savePayload( twoStep ? withoutConditionKeys( editing ) : editing ),
			} );

			let group = response.group;

			if ( twoStep ) {
				const resolved = resolveConditionKeys( editing, group );

				if ( resolved ) {
					const second = await apiFetch( {
						path: `/saue/v1/addons/${ group.id }`,
						method: 'PUT',
						data: savePayload( { ...editableGroup( resolved ), scope: editing.scope } ),
					} );
					group = second.group;
				}
			}
			const live = liveMessage( group, names );

			setNotice( live
				? {
					type: 'success',
					message: live.message,
					actions: [
						live.productUrl && { label: __( 'View product page', 'dhyan-product-options' ), href: live.productUrl },
						{
							label: __( 'Back to all groups', 'dhyan-product-options' ),
							onClick: () => {
								closeEditor();
								setNotice( null );
							},
						},
					].filter( Boolean ),
				}
				: {
					type: 'success',
					message: isNew ? __( 'Add-on group created.', 'dhyan-product-options' ) : __( 'Add-on group updated.', 'dhyan-product-options' ),
				} );
			setEditing( editableGroup( group ) );
			setEditingOriginal( group );
			setStarterName( null );
			setGroups( ( current ) => {
				const exists = current.some( ( item ) => item.id === group.id );
				return exists
					? current.map( ( item ) => ( item.id === group.id ? group : item ) )
					: [ ...current, group ];
			} );
		} catch ( error ) {
			const inline = inlineErrorFor( error, editing.scope );

			if ( inline ) {
				setAssignmentError( inline );
			} else {
				setNotice( { type: 'error', message: error?.message || __( 'Save failed.', 'dhyan-product-options' ) } );
			}
		} finally {
			setSaving( false );
		}
	};

	const confirmDelete = async () => {
		if ( ! pendingDelete ) {
			return;
		}

		setDeleting( true );

		try {
			await apiFetch( {
				path: `/saue/v1/addons/${ pendingDelete.id }`,
				method: 'DELETE',
			} );
			setGroups( ( current ) => current.filter( ( group ) => group.id !== pendingDelete.id ) );
			/* translators: %s: add-on group name. */
			setNotice( { type: 'success', message: sprintf( __( '"%s" deleted.', 'dhyan-product-options' ), pendingDelete.name ) } );
			setPendingDelete( null );
		} catch ( error ) {
			setNotice( { type: 'error', message: error?.message || __( 'Delete failed.', 'dhyan-product-options' ) } );
		} finally {
			setDeleting( false );
		}
	};

	/**
	 * Flip a group between live on the storefront and not. A draft group turned
	 * on becomes active; the badge beside the name keeps showing the real status.
	 */
	const requestToggle = ( group, live ) => {
		const check = toggleCheck( group, live );

		if ( check === STATUS_NEEDS_ASSIGNMENT ) {
			setNotice( { type: 'error', message: needsAssignmentToggleText( group.name ) } );
			return;
		}

		if ( check === 'confirm' ) {
			setPendingStoreWide( { kind: 'toggle', group } );
			return;
		}

		toggleGroupStatus( group, live );
	};

	// P3 rule U1: no assignments in the body, so the server keeps every
	// stored row (before, this cut a group down to its first assignment).
	const toggleGroupStatus = async ( group, live, confirmStoreWide = false ) => {
		const status = live ? 'active' : 'inactive';
		setTogglingId( group.id );
		setNotice( null );

		try {
			const response = await apiFetch( {
				path: `/saue/v1/addons/${ group.id }`,
				method: 'PUT',
				data: keepAssignmentsPayload( group, { status }, confirmStoreWide && ! isConfirmedStoreWide( group ) ),
			} );

			setGroups( ( current ) => current.map(
				( item ) => ( item.id === group.id ? ( response.group || { ...item, status } ) : item )
			) );
			setNotice( {
				type: 'success',
				message: live
					? sprintf(
						/* translators: %s: add-on group name. */
						__( '"%s" is live on your storefront.', 'dhyan-product-options' ),
						group.name
					)
					: sprintf(
						/* translators: %s: add-on group name. */
						__( '"%s" is hidden from your storefront.', 'dhyan-product-options' ),
						group.name
					),
			} );
		} catch ( error ) {
			setNotice( {
				type: 'error',
				message: error?.code === 'saue_group_needs_assignment'
					? needsAssignmentToggleText( group.name )
					: ( error?.message || __( 'Could not change the status.', 'dhyan-product-options' ) ),
			} );
		} finally {
			setTogglingId( null );
		}
	};

	/**
	 * Move a group in the display order and persist the new numbering.
	 *
	 * The whole list is renumbered 1..n, so only the groups that actually moved
	 * are saved. The list updates first and rolls back if a save fails — the
	 * merchant should never be left looking at an order the storefront will not
	 * use.
	 */
	const moveGroup = async ( from, to ) => {
		const { order, changed } = reorderGroups( groups, from, to );

		if ( changed.length === 0 ) {
			return;
		}

		const previous = groups;
		setGroups( order );
		setReordering( true );
		setNotice( null );

		try {
			for ( const group of changed ) {
				await apiFetch( {
					path: `/saue/v1/addons/${ group.id }`,
					method: 'PUT',
					data: keepAssignmentsPayload( group ),
				} );
			}

			setNotice( { type: 'success', message: __( 'Display order saved.', 'dhyan-product-options' ) } );
		} catch ( error ) {
			setGroups( previous );
			setNotice( {
				type: 'error',
				message: error?.message || __( 'Could not save the new order. The list has been put back.', 'dhyan-product-options' ),
			} );
		} finally {
			setReordering( false );
		}
	};

	const duplicateGroup = async ( groupId ) => {
		setNotice( null );

		try {
			const response = await apiFetch( {
				path: `/saue/v1/addons/${ groupId }/duplicate`,
				method: 'POST',
			} );

			setGroups( ( current ) => [ ...current, response.group ] );
			setNotice( {
				type: 'success',
				message: __( 'Add-on group duplicated and saved as a draft. Activate the copy when it is ready to show on the storefront.', 'dhyan-product-options' ),
			} );
		} catch ( error ) {
			setNotice( { type: 'error', message: error?.message || __( 'Duplicate failed.', 'dhyan-product-options' ) } );
		}
	};

	const exportGroup = async ( group ) => {
		if ( ! group?.id ) {
			return;
		}

		setNotice( null );

		try {
			const payload = await apiFetch( {
				path: `/saue/v1/addons/${ group.id }/export`,
			} );

			downloadJson( `dhyan-product-options-${ slugifyFilename( group.name ) }`, payload );
			/* translators: %s: add-on group name. */
			setNotice( { type: 'success', message: sprintf( __( '"%s" exported.', 'dhyan-product-options' ), group.name ) } );
		} catch ( error ) {
			setNotice( { type: 'error', message: error?.message || __( 'Export failed.', 'dhyan-product-options' ) } );
		}
	};

	// P3 §5.4: an import is a draft; say so, and say when targets that do
	// not exist on this store were left out.
	const handleImported = ( group, warnings = [] ) => {
		setGroups( ( current ) => [ ...current, group ] );
		setNotice( {
			type: warnings.length > 0 ? 'warning' : 'success',
			message: [
				__( 'Imported as a draft. Check where it appears before making it live.', 'dhyan-product-options' ),
				warnings.length > 0
					? __( 'Some products or categories in the file do not exist on this store, so they were left out.', 'dhyan-product-options' )
					: null,
			].filter( Boolean ).join( ' ' ),
		} );
		openEditor( group );
	};

	const saveAsTemplate = async () => {
		if ( ! editing?.id ) {
			return;
		}

		try {
			const response = await apiFetch( {
				path: `/saue/v1/addons/${ editing.id }/template`,
				method: 'POST',
			} );
			setNotice( {
				type: 'success',
				message: sprintf(
					/* translators: %s: template name. */
					__( 'Template "%s" saved from the last saved version of this group. This group is unchanged.', 'dhyan-product-options' ),
					response.template?.name || editing.name
				),
			} );
			loadGroups();
		} catch ( error ) {
			setNotice( { type: 'error', message: error?.message || __( 'Could not save template.', 'dhyan-product-options' ) } );
		}
	};

	const createFromTemplate = async ( template ) => {
		try {
			const response = await apiFetch( {
				path: `/saue/v1/addons/templates/${ template.id }/create`,
				method: 'POST',
				data: {
					/* translators: %s: template name. */
					name: sprintf( __( '%s (new)', 'dhyan-product-options' ), template.name ),
				},
			} );
			setTemplateOpen( false );
			setGroups( ( current ) => [ ...current, response.group ] );
			openEditor( response.group );
			setNotice( { type: 'success', message: __( 'Draft group created from template.', 'dhyan-product-options' ) } );
		} catch ( error ) {
			setNotice( { type: 'error', message: error?.message || __( 'Could not create from template.', 'dhyan-product-options' ) } );
		}
	};

	const storeWideTexts = storeWideConfirmTexts( pendingStoreWide?.group?.name || '' );
	const storeWideDialog = (
		<ConfirmDialog
			isOpen={ !! pendingStoreWide }
			title={ storeWideTexts.title }
			message={ storeWideTexts.message }
			confirmLabel={ storeWideTexts.confirmLabel }
			cancelLabel={ storeWideTexts.cancelLabel }
			onConfirm={ () => {
				const pending = pendingStoreWide;
				setPendingStoreWide( null );

				if ( pending?.kind === 'save' ) {
					saveGroup( true );
				} else if ( pending?.kind === 'toggle' ) {
					toggleGroupStatus( pending.group, true, true );
				}
			} }
			onCancel={ () => setPendingStoreWide( null ) }
		/>
	);

	if ( editing ) {
		return (
			<>
				<GroupEditor
					group={ editing }
					onChange={ setEditing }
					onSave={ () => saveGroup() }
					onCancel={ closeEditor }
					onExport={ () => exportGroup( editing ) }
					onSaveTemplate={ saveAsTemplate }
					saving={ saving }
					notice={ notice }
					onDismissNotice={ () => setNotice( null ) }
					assignmentError={ assignmentError }
					onAssignmentChange={ () => setAssignmentError( null ) }
					starterName={ starterName }
					onDismissStarter={ () => setStarterName( null ) }
					onNames={ rememberNames }
				/>
				{ storeWideDialog }
			</>
		);
	}

	const totalGroups = groups.length;
	const activeGroups = groups.filter( ( group ) => group.status === 'active' ).length;
	const draftGroups = groups.filter( ( group ) => group.status === 'draft' ).length;
	const totalFields = groups.reduce( ( sum, group ) => sum + ( group.fields?.length || 0 ), 0 );

	// Reordering a filtered list would be a guess about where a hidden group
	// belongs, so it is only offered when every group is on screen.
	const canReorder = statusFilter === 'all' && search.trim() === '' && ! reordering;


	return (
		<AdminShell view="dashboard">
			<PageHeader
				title={ __( 'Add-on groups', 'dhyan-product-options' ) }
				description={ __( 'Build conditional add-on groups with per-option pricing for WooCommerce product pages.', 'dhyan-product-options' ) }
				actions={ (
					<>
						<Button variant="secondary" onClick={ () => openImport() }>
							{ productAddonsImportAvailable() ? __( 'Import', 'dhyan-product-options' ) : __( 'Import JSON', 'dhyan-product-options' ) }
						</Button>
						<Button variant="secondary" onClick={ () => setTemplateOpen( true ) }>
							{ __( 'From template', 'dhyan-product-options' ) }
						</Button>
						<Button variant="primary" onClick={ () => openEditor( emptyGroup() ) }>
							{ __( 'Add group', 'dhyan-product-options' ) }
						</Button>
					</>
				) }
			/>

			<Toast notice={ notice } onDismiss={ () => setNotice( null ) } />

			{ loading ? (
				<LoadingState label={ __( 'Loading add-on groups…', 'dhyan-product-options' ) } />
			) : loadError ? (
				<ErrorState
					title={ __( 'Could not load your add-on groups', 'dhyan-product-options' ) }
					message={ sprintf(
						/* translators: %s: error message. */
						__( '%s Nothing has been changed — your groups are still saved.', 'dhyan-product-options' ),
						loadError
					) }
					onRetry={ loadGroups }
				/>
			) : groups.length === 0 ? (
				<section className="saue-card saue-first-group">
					<div className="saue-first-group__header">
						<h2 className="saue-first-group__title">{ __( 'Add options to your first product', 'dhyan-product-options' ) }</h2>
						<p className="saue-first-group__text">
							{ __( 'Pick a starting point. It opens in the editor, where you choose the product and change any label or price. Nothing changes in your store until you save.', 'dhyan-product-options' ) }
						</p>
					</div>
					<StarterGroups withBlank onUse={ startFrom } />
					<p className="saue-first-group__footer">
						<span>{ __( 'Example prices are in your store currency. Check them before you save.', 'dhyan-product-options' ) }</span>
						<Button variant="link" onClick={ () => openImport() }>
							{ __( 'Import a group from a JSON file', 'dhyan-product-options' ) }
						</Button>
						{ productAddonsImportAvailable() && (
							<Button variant="link" onClick={ () => openImport( 'product-addons' ) }>
								{ __( 'Import from WooCommerce Product Add-Ons', 'dhyan-product-options' ) }
							</Button>
						) }
						<ExternalLink href={ demoUrl() }>
							{ __( 'See an example on our demo store', 'dhyan-product-options' ) }
						</ExternalLink>
					</p>
				</section>
			) : (
				<>
					<dl className="saue-summary">
						<div className="saue-summary__item">
							<dt>{ __( 'Groups', 'dhyan-product-options' ) }</dt>
							<dd>{ totalGroups }</dd>
						</div>
						<div className="saue-summary__item">
							<dt>{ __( 'Live on your storefront', 'dhyan-product-options' ) }</dt>
							<dd>{ activeGroups }</dd>
						</div>
						<div className="saue-summary__item">
							<dt>{ __( 'Drafts', 'dhyan-product-options' ) }</dt>
							<dd>{ draftGroups }</dd>
						</div>
						<div className="saue-summary__item">
							<dt>{ __( 'Fields', 'dhyan-product-options' ) }</dt>
							<dd>{ totalFields }</dd>
						</div>
					</dl>

					{ ! canReorder && (
						<p className="saue-listbar__hint">
							{ __( 'Clear the filter to change the display order.', 'dhyan-product-options' ) }
						</p>
					) }

					<div className="saue-listbar">
						<div className="saue-listbar__filter">
							<SelectControl
								label={ __( 'Filter by status', 'dhyan-product-options' ) }
								hideLabelFromVision
								value={ statusFilter }
								options={ STATUS_FILTERS }
								onChange={ setStatusFilter }
								__nextHasNoMarginBottom
							/>
						</div>
						<div className="saue-listbar__search">
							<SearchControl
								label={ __( 'Search add-on groups', 'dhyan-product-options' ) }
								placeholder={ __( 'Search groups…', 'dhyan-product-options' ) }
								value={ search }
								onChange={ setSearch }
								__nextHasNoMarginBottom
							/>
						</div>
						<p className="saue-listbar__count" aria-live="polite">
							{ visibleGroups.length === totalGroups
								? sprintf(
									/* translators: %d: number of add-on groups. */
									_n( '%d group', '%d groups', totalGroups, 'dhyan-product-options' ),
									totalGroups
								)
								: sprintf(
									/* translators: 1: number of groups shown, 2: total number of groups. */
									__( '%1$d of %2$d groups', 'dhyan-product-options' ),
									visibleGroups.length,
									totalGroups
								) }
						</p>
					</div>

					{ visibleGroups.length === 0 ? (
						<div className="saue-list-empty">
							<p className="saue-list-empty__title">{ __( 'No groups match this filter', 'dhyan-product-options' ) }</p>
							<Button
								variant="secondary"
								onClick={ () => {
									setStatusFilter( 'all' );
									setSearch( '' );
								} }
							>
								{ __( 'Clear filters', 'dhyan-product-options' ) }
							</Button>
						</div>
					) : (
						<div className="saue-list">
							<div className="saue-list__head" aria-hidden="true">
								<span className="saue-list__col saue-list__col--handle" />
								<span className="saue-list__col saue-list__col--name">{ __( 'Group', 'dhyan-product-options' ) }</span>
								<span className="saue-list__col saue-list__col--scope">{ __( 'Shown on', 'dhyan-product-options' ) }</span>
								<span className="saue-list__col saue-list__col--num">{ __( 'Fields', 'dhyan-product-options' ) }</span>
								<span className="saue-list__col saue-list__col--num">{ __( 'Order', 'dhyan-product-options' ) }</span>
								<span className="saue-list__col saue-list__col--live">{ __( 'Live', 'dhyan-product-options' ) }</span>
								<span className="saue-list__col saue-list__col--actions" />
							</div>

							{ visibleGroups.map( ( group, position ) => (
								<article
									key={ group.id }
									className={ [
										'saue-list__row',
										dropIndex === position ? 'is-drop-target' : '',
										dragIndex === position ? 'is-dragging' : '',
									].filter( Boolean ).join( ' ' ) }
									onDragOver={ canReorder ? ( event ) => {
										event.preventDefault();
										setDropIndex( position );
									} : undefined }
									onDrop={ canReorder ? () => {
										if ( dragIndex !== null ) {
											moveGroup( dragIndex, position );
										}
										setDragIndex( null );
										setDropIndex( null );
									} : undefined }
								>
									<div className="saue-list__col saue-list__col--handle">
										{ canReorder && (
											<span
												className="saue-list__handle dashicons dashicons-menu"
												draggable
												role="presentation"
												onDragStart={ () => setDragIndex( position ) }
												onDragEnd={ () => {
													setDragIndex( null );
													setDropIndex( null );
												} }
												title={ __( 'Drag to change the display order', 'dhyan-product-options' ) }
											/>
										) }
									</div>

									<div className="saue-list__col saue-list__col--name">
										<div className="saue-list__title-row">
											<button
												type="button"
												className="saue-list__name"
												onClick={ () => openEditor( group ) }
											>
												{ group.name }
											</button>
											{ group.status !== 'active' && (
												<StatusBadge status={ group.status } />
											) }
											{ assignmentBadge( group ) && (
												<span className={ `saue-badge saue-badge--assignment saue-badge--${ assignmentBadge( group ).status }` }>
													{ assignmentBadge( group ).label }
												</span>
											) }
										</div>
										{ group.description && (
											<p className="saue-list__desc">{ group.description }</p>
										) }
									</div>

									<div
										className="saue-list__col saue-list__col--scope"
										data-label={ __( 'Shown on', 'dhyan-product-options' ) }
									>
										{ shownOnLabel( group, names ) }
									</div>

									<div className="saue-list__col saue-list__col--num" data-label={ __( 'Fields', 'dhyan-product-options' ) }>
										{ group.fields?.length || 0 }
									</div>

									<div
										className="saue-list__col saue-list__col--num"
										data-label={ __( 'Order', 'dhyan-product-options' ) }
										title={ __( 'Lower numbers show first when several groups apply to the same product.', 'dhyan-product-options' ) }
									>
										{ groupPriority( group ) }
									</div>

									<div className="saue-list__col saue-list__col--live" data-label={ __( 'Live', 'dhyan-product-options' ) }>
										<FormToggle
											aria-label={ sprintf( /* translators: %s: add-on group name. */ __( 'Show "%s" on the storefront', 'dhyan-product-options' ), group.name ) }
											checked={ group.status === 'active' }
											disabled={ togglingId === group.id }
											onChange={ ( event ) => requestToggle( group, event.target.checked ) }
										/>
									</div>

									<div className="saue-list__col saue-list__col--actions">
										<Button variant="secondary" onClick={ () => openEditor( group ) }>
											{ __( 'Edit', 'dhyan-product-options' ) }
										</Button>
										<DropdownMenu
											icon="ellipsis"
											label={ sprintf( /* translators: %s: name of the add-on group or field */ __( 'More actions for "%s"', 'dhyan-product-options' ), group.name ) }
											popoverProps={ { placement: 'bottom-end' } }
										>
											{ ( { onClose } ) => (
												<>
													{ canReorder && (
														<MenuGroup label={ __( 'Display order', 'dhyan-product-options' ) }>
															<MenuItem
																icon="arrow-up-alt2"
																disabled={ position === 0 || reordering }
																onClick={ () => {
																	moveGroup( position, position - 1 );
																	onClose();
																} }
															>
																{ __( 'Move up', 'dhyan-product-options' ) }
															</MenuItem>
															<MenuItem
																icon="arrow-down-alt2"
																disabled={ position >= visibleGroups.length - 1 || reordering }
																onClick={ () => {
																	moveGroup( position, position + 1 );
																	onClose();
																} }
															>
																{ __( 'Move down', 'dhyan-product-options' ) }
															</MenuItem>
														</MenuGroup>
													) }
													<MenuGroup>
														<MenuItem
															icon="download"
															onClick={ () => {
																exportGroup( group );
																onClose();
															} }
														>
															{ __( 'Export JSON', 'dhyan-product-options' ) }
														</MenuItem>
														<MenuItem
															icon="admin-page"
															onClick={ () => {
																duplicateGroup( group.id );
																onClose();
															} }
														>
															{ __( 'Duplicate', 'dhyan-product-options' ) }
														</MenuItem>
													</MenuGroup>
													<MenuGroup>
														<MenuItem
															icon="trash"
															isDestructive
															onClick={ () => {
																setPendingDelete( { id: group.id, name: group.name } );
																onClose();
															} }
														>
															{ __( 'Delete', 'dhyan-product-options' ) }
														</MenuItem>
													</MenuGroup>
												</>
											) }
										</DropdownMenu>
									</div>
								</article>
							) ) }
						</div>
					) }
				</>
			) }
			<ImportExportModal
				isOpen={ importOpen }
				onClose={ () => setImportOpen( false ) }
				onImported={ handleImported }
				initialTab={ importTab }
				onGroupsChanged={ loadGroups }
				onOpenGroup={ openImportedGroup }
			/>
			<TemplatePickerModal
				isOpen={ templateOpen }
				onClose={ () => setTemplateOpen( false ) }
				onSelect={ createFromTemplate }
				onStarter={ ( starter ) => {
					setTemplateOpen( false );
					startFrom( starter );
				} }
			/>
			{ storeWideDialog }
			<ConfirmDialog
				isOpen={ !! pendingDelete }
				title={ __( 'Delete add-on group?', 'dhyan-product-options' ) }
				message={ pendingDelete
					? sprintf(
						/* translators: %s: add-on group name. */
						__( '"%s" and all of its fields will be permanently removed. This can\'t be undone.', 'dhyan-product-options' ),
						pendingDelete.name
					)
					: '' }
				confirmLabel={ __( 'Delete group', 'dhyan-product-options' ) }
				cancelLabel={ __( 'Keep group', 'dhyan-product-options' ) }
				destructive
				busy={ deleting }
				onConfirm={ confirmDelete }
				onCancel={ () => setPendingDelete( null ) }
			/>
		</AdminShell>
	);
};

export default AddonBuilder;
