import { Spinner } from '@wordpress/components';
import { __ } from '@wordpress/i18n';

const LoadingState = ( { label = __( 'Loading…', 'dhyan-product-options' ) } ) => (
	<div className="flex flex-col items-center justify-center py-16 text-center">
		<Spinner />
		<p className="mt-4 text-sm text-muted">{ label }</p>
	</div>
);

export default LoadingState;
