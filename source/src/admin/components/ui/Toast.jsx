import { useEffect } from '@wordpress/element';
import { __ } from '@wordpress/i18n';

const ICONS = {
	success: '✓',
	error: '!',
	warning: '!',
	info: 'i',
};

const DURATIONS = {
	success: 3500,
	info: 3500,
	warning: 6000,
	error: 7000,
};

const Toast = ( { notice, onDismiss } ) => {
	const type = notice?.type || 'info';

	useEffect( () => {
		if ( ! notice || ! onDismiss ) {
			return undefined;
		}

		const timer = setTimeout( onDismiss, DURATIONS[ type ] || 4000 );
		return () => clearTimeout( timer );
	}, [ notice, type, onDismiss ] );

	if ( ! notice ) {
		return null;
	}

	return (
		<div className="saue-toast-region" role="status" aria-live="polite">
			<div className={ `saue-toast saue-toast--${ type }` }>
				<span className="saue-toast__icon" aria-hidden="true">
					{ ICONS[ type ] || 'i' }
				</span>
				<span className="saue-toast__message">{ notice.message }</span>
				{ onDismiss && (
					<button
						type="button"
						className="saue-toast__close"
						onClick={ onDismiss }
						aria-label={ __( 'Dismiss notification', 'dhyan-product-options' ) }
					>
						×
					</button>
				) }
			</div>
		</div>
	);
};

export default Toast;
