import { Modal, Button } from '@wordpress/components';
import { __ } from '@wordpress/i18n';

/**
 * WordPress renders a Modal at the end of <body>, outside the page's
 * `.saue-admin` wrapper. The overlay carries the same class so the dialog
 * gets the admin's colour tokens and button styles; without it the red
 * confirm button had no background and white text (invisible).
 */
export const MODAL_OVERLAY_CLASS = 'saue-admin saue-modal-overlay';

const ConfirmDialog = ( {
	isOpen,
	title = __( 'Are you sure?', 'dhyan-product-options' ),
	message,
	confirmLabel = __( 'Confirm', 'dhyan-product-options' ),
	cancelLabel = __( 'Cancel', 'dhyan-product-options' ),
	destructive = false,
	busy = false,
	onConfirm,
	onCancel,
} ) => {
	if ( ! isOpen ) {
		return null;
	}

	return (
		<Modal
			title={ title }
			onRequestClose={ busy ? undefined : onCancel }
			className={ `saue-confirm-modal${ destructive ? ' saue-confirm-modal--danger' : '' }` }
			overlayClassName={ MODAL_OVERLAY_CLASS }
			shouldCloseOnClickOutside={ ! busy }
			shouldCloseOnEsc={ ! busy }
			size="small"
		>
			<div className="saue-confirm">
				<span className="saue-confirm__icon" aria-hidden="true">
					<span className={ `dashicons dashicons-${ destructive ? 'trash' : 'info-outline' }` } />
				</span>
				{ message && <p className="saue-confirm__message">{ message }</p> }
			</div>
			<div className="saue-confirm__actions">
				<Button variant="secondary" onClick={ onCancel } disabled={ busy }>
					{ cancelLabel }
				</Button>
				<Button
					variant="primary"
					isDestructive={ destructive }
					onClick={ onConfirm }
					isBusy={ busy }
					disabled={ busy }
				>
					{ busy ? __( 'Working…', 'dhyan-product-options' ) : confirmLabel }
				</Button>
			</div>
		</Modal>
	);
};

export default ConfirmDialog;
