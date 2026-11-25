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

	// A notice with links (onboarding S4: "View product page") stays until
	// closed, so the merchant has time to use them.
	const actions = Array.isArray( notice?.actions ) ? notice.actions : [];

	useEffect( () => {
		if ( ! notice || ! onDismiss || actions.length > 0 ) {
			return undefined;
		}

		const timer = setTimeout( onDismiss, DURATIONS[ type ] || 4000 );
		return () => clearTimeout( timer );
	}, [ notice, type, onDismiss, actions.length ] );

	if ( ! notice ) {
		return null;
	}

	return (
		<div className="saue-toast-region" role="status" aria-live="polite">
			<div className={ `saue-toast saue-toast--${ type }` }>
				<span className="saue-toast__icon" aria-hidden="true">
					{ ICONS[ type ] || 'i' }
				</span>
				<span className="saue-toast__message">
					{ notice.message }
					{ actions.length > 0 && (
						<span className="saue-toast__actions">
							{ actions.map( ( action ) => ( action.href ? (
								<a
									key={ action.label }
									className="saue-toast__action"
									href={ action.href }
									target="_blank"
									rel="noopener noreferrer"
								>
									{ action.label }
									<span className="screen-reader-text">
										{ __( '(opens in a new tab)', 'dhyan-product-options' ) }
									</span>
								</a>
							) : (
								<button
									key={ action.label }
									type="button"
									className="saue-toast__action"
									onClick={ action.onClick }
								>
									{ action.label }
								</button>
							) ) ) }
						</span>
					) }
				</span>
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
