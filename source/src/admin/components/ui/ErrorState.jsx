import { Button } from '@wordpress/components';
import { __ } from '@wordpress/i18n';

/**
 * Shown when a screen could not load its data.
 *
 * This is deliberately NOT the empty state: "nothing here yet" and "we could not
 * reach the server" look identical to a merchant, and only one of them means
 * their work is safe.
 */
const ErrorState = ( {
	title = __( 'Could not load this screen', 'dhyan-product-options' ),
	message,
	onRetry = null,
	retrying = false,
} ) => (
	<div className="saue-empty saue-empty--error">
		<div className="saue-empty__body">
			<span className="saue-empty__icon dashicons dashicons-warning" aria-hidden="true" />
			<h2 className="saue-empty__title">{ title }</h2>
			<p className="saue-empty__text">
				{ message || __( 'The request did not come back. Your saved data is untouched.', 'dhyan-product-options' ) }
			</p>
			{ onRetry && (
				<div className="saue-empty__actions">
					<Button
						variant="primary"
						onClick={ onRetry }
						isBusy={ retrying }
						disabled={ retrying }
					>
						{ retrying ? __( 'Trying again…', 'dhyan-product-options' ) : __( 'Try again', 'dhyan-product-options' ) }
					</Button>
				</div>
			) }
		</div>
	</div>
);

export default ErrorState;
