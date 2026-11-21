import { useEffect, useMemo, useState } from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';
import { __, _n, sprintf } from '@wordpress/i18n';
import {
	Button,
	DropdownMenu,
	FormToggle,
	MenuGroup,
	MenuItem,
	SearchControl,
	SelectControl,
} from '@wordpress/components';
import GroupEditor from './GroupEditor';
import ImportExportModal from './ImportExportModal';
import TemplatePickerModal from './TemplatePickerModal';
import AdminShell from '../ui/AdminShell';
import PageHeader from '../ui/PageHeader';
import EmptyState from '../ui/EmptyState';
import LoadingState from '../ui/LoadingState';
import ErrorState from '../ui/ErrorState';
import StatusBadge from '../ui/StatusBadge';
import Toast from '../ui/Toast';
import ConfirmDialog from '../ui/ConfirmDialog';
import { downloadJson, slugifyFilename } from '../../utils/downloadJson';
import {
	DEFAULT_GROUP_PRIORITY,
	groupPriority,
	reorderGroups,
	sortGroupsByDisplayOrder,
} from '../../utils/groupOrder';

const SCOPE_LABELS = {
	global: __( 'All products', 'dhyan-product-options' ),
	product: __( 'Specific product', 'dhyan-product-options' ),
	category: __( 'Product category', 'dhyan-product-options' ),
};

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

const emptyGroup = () => ( {
	name: '',
	description: '',
	scope: 'global',
	status: 'active',
	priority: DEFAULT_GROUP_PRIORITY,
	assignments: [ { target_type: 'global', target_id: null } ],
	fields: [
		{
			label: __( 'Gift Wrapping', 'dhyan-product-options' ),
			name: 'gift_wrapping',
			type: 'checkbox',
			required: false,
			options: [],
			pricing: [ { option_value: null, pricing_type: 'fixed', price: 4.99 } ],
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
	const [ templateOpen, setTemplateOpen ] = useState( false );
	const [ pendingDelete, setPendingDelete ] = useState( null );
	const [ deleting, setDeleting ] = useState( false );
	const [ statusFilter, setStatusFilter ] = useState( 'all' );
	const [ search, setSearch ] = useState( '' );
	const [ togglingId, setTogglingId ] = useState( null );
	const [ dragIndex, setDragIndex ] = useState( null );
	const [ dropIndex, setDropIndex ] = useState( null );
	const [ reordering, setReordering ] = useState( false );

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

	const saveGroup = async () => {
		setSaving( true );
		setNotice( null );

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

		try {
			const isNew = ! editing.id;
			const response = await apiFetch( {
				path: isNew ? '/saue/v1/addons' : `/saue/v1/addons/${ editing.id }`,
				method: isNew ? 'POST' : 'PUT',
				data: {
					...editing,
					assignments: [ {
						target_type: editing.scope || 'global',
						target_id: editing.scope === 'global'
							? null
							: ( editing.target_id || editing.assignments?.[ 0 ]?.target_id || null ),
					} ],
				},
			} );

			setNotice( {
				type: 'success',
				message: isNew ? __( 'Add-on group created.', 'dhyan-product-options' ) : __( 'Add-on group updated.', 'dhyan-product-options' ),
			} );
			setEditing( response.group );
			setGroups( ( current ) => {
				const group = response.group;
				const exists = current.some( ( item ) => item.id === group.id );
				return exists
					? current.map( ( item ) => ( item.id === group.id ? group : item ) )
					: [ ...current, group ];
			} );
		} catch ( error ) {
			setNotice( { type: 'error', message: error?.message || __( 'Save failed.', 'dhyan-product-options' ) } );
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
	const toggleGroupStatus = async ( group, live ) => {
		const status = live ? 'active' : 'inactive';
		setTogglingId( group.id );
		setNotice( null );

		try {
			const response = await apiFetch( {
				path: `/saue/v1/addons/${ group.id }`,
				method: 'PUT',
				data: {
					...group,
					status,
					assignments: [ {
						target_type: group.scope || 'global',
						target_id: group.scope === 'global'
							? null
							: ( group.target_id || group.assignments?.[ 0 ]?.target_id || null ),
					} ],
				},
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
			setNotice( { type: 'error', message: error?.message || __( 'Could not change the status.', 'dhyan-product-options' ) } );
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
					data: {
						...group,
						assignments: [ {
							target_type: group.scope || 'global',
							target_id: group.scope === 'global'
								? null
								: ( group.target_id || group.assignments?.[ 0 ]?.target_id || null ),
						} ],
					},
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

	const handleImported = ( group ) => {
		setGroups( ( current ) => [ ...current, group ] );
		setNotice( { type: 'success', message: __( 'Add-on group imported as draft.', 'dhyan-product-options' ) } );
		setEditing( group );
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
					scope: 'global',
				},
			} );
			setTemplateOpen( false );
			setGroups( ( current ) => [ ...current, response.group ] );
			setEditing( response.group );
			setNotice( { type: 'success', message: __( 'Draft group created from template.', 'dhyan-product-options' ) } );
		} catch ( error ) {
			setNotice( { type: 'error', message: error?.message || __( 'Could not create from template.', 'dhyan-product-options' ) } );
		}
	};

	if ( editing ) {
		return (
			<GroupEditor
				group={ editing }
				onChange={ setEditing }
				onSave={ saveGroup }
				onCancel={ () => setEditing( null ) }
				onExport={ () => exportGroup( editing ) }
				onSaveTemplate={ saveAsTemplate }
				saving={ saving }
				notice={ notice }
				onDismissNotice={ () => setNotice( null ) }
			/>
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
						<Button variant="secondary" onClick={ () => setImportOpen( true ) }>
							{ __( 'Import JSON', 'dhyan-product-options' ) }
						</Button>
						<Button variant="secondary" onClick={ () => setTemplateOpen( true ) }>
							{ __( 'From template', 'dhyan-product-options' ) }
						</Button>
						<Button variant="primary" onClick={ () => setEditing( emptyGroup() ) }>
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
				<EmptyState
					title={ __( 'No add-on groups yet', 'dhyan-product-options' ) }
					description={ __( 'A group is a set of options shown on a product page — gift wrap, engraving, a size chart. Start with a template, or build one from scratch.', 'dhyan-product-options' ) }
					action={ (
						<>
							<Button variant="primary" onClick={ () => setEditing( emptyGroup() ) }>
								{ __( 'Create your first group', 'dhyan-product-options' ) }
							</Button>
							<Button variant="secondary" onClick={ () => setTemplateOpen( true ) }>
								{ __( 'Start from a template', 'dhyan-product-options' ) }
							</Button>
						</>
					) }
				/>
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
												onClick={ () => setEditing( group ) }
											>
												{ group.name }
											</button>
											{ group.status !== 'active' && (
												<StatusBadge status={ group.status } />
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
										{ SCOPE_LABELS[ group.scope ] || group.scope }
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
											/* translators: %s: add-on group name. */
											aria-label={ sprintf( __( 'Show "%s" on the storefront', 'dhyan-product-options' ), group.name ) }
											checked={ group.status === 'active' }
											disabled={ togglingId === group.id }
											onChange={ ( event ) => toggleGroupStatus( group, event.target.checked ) }
										/>
									</div>

									<div className="saue-list__col saue-list__col--actions">
										<Button variant="secondary" onClick={ () => setEditing( group ) }>
											{ __( 'Edit', 'dhyan-product-options' ) }
										</Button>
										<DropdownMenu
											icon="ellipsis"
											/* translators: %s: name of the add-on group or field */
											label={ sprintf( __( 'More actions for "%s"', 'dhyan-product-options' ), group.name ) }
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
			/>
			<TemplatePickerModal
				isOpen={ templateOpen }
				onClose={ () => setTemplateOpen( false ) }
				onSelect={ createFromTemplate }
			/>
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
