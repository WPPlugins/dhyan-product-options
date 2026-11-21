import { useEffect, useState } from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';
import { Button, Modal, Spinner } from '@wordpress/components';
import { __ } from '@wordpress/i18n';
import { MODAL_OVERLAY_CLASS } from '../ui/ConfirmDialog';

const TemplatePickerModal = ( { isOpen, onClose, onSelect } ) => {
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
			{ loading ? (
				<Spinner />
			) : templates.length === 0 ? (
				<p>{ __( 'No templates yet. Save an existing group as a template first.', 'dhyan-product-options' ) }</p>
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
