import { useEffect, useState } from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';
import { Button, Modal, Spinner } from '@wordpress/components';
import { __ } from '@wordpress/i18n';
import { MODAL_OVERLAY_CLASS } from '../ui/ConfirmDialog';
import StarterGroups from './StarterGroups';

// Onboarding S2: the starters sit above the merchant's own templates, so the
// modal never opens on "No templates yet" alone.
const TemplatePickerModal = ( { isOpen, onClose, onSelect, onStarter = null } ) => {
	const [ templates, setTemplates ] = useState( [] );
	const [ loading, setLoading ] = useState( false );

	useEffect( () => {
		if ( ! isOpen ) {
			return;
		}

		setLoading( true );
		apiFetch( { path: '/saue/v1/addons/templates' } )
			.then( ( response ) => setTemplates( response.templates || [] ) )
			.finally( () => setLoading( false ) );
	}, [ isOpen ] );

	if ( ! isOpen ) {
		return null;
	}

	return (
		<Modal
			title={ __( 'Create from template', 'dhyan-product-options' ) }
			onRequestClose={ onClose }
			overlayClassName={ MODAL_OVERLAY_CLASS }
		>
			{ onStarter && (
				<section className="saue-template-section">
					<h2 className="saue-template-section__title">{ __( 'Starter groups', 'dhyan-product-options' ) }</h2>
					<StarterGroups onUse={ onStarter } />
				</section>
			) }
			<h2 className="saue-template-section__title">{ __( 'Your templates', 'dhyan-product-options' ) }</h2>
			{ loading ? (
				<Spinner />
			) : templates.length === 0 ? (
				<p className="text-sm text-muted">{ __( 'No templates yet. Save an existing group as a template first.', 'dhyan-product-options' ) }</p>
			) : (
				<ul className="saue-template-list">
					{ templates.map( ( template ) => (
						<li key={ template.id } className="saue-template-list__item">
							<div>
								<strong>{ template.name }</strong>
								{ template.description && (
									<p className="text-sm text-muted">{ template.description }</p>
								) }
							</div>
							<Button
								variant="secondary"
								onClick={ () => onSelect( template ) }
							>
								{ __( 'Use template', 'dhyan-product-options' ) }
							</Button>
						</li>
					) ) }
				</ul>
			) }
		</Modal>
	);
};

export default TemplatePickerModal;
