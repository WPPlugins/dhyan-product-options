import { __ } from '@wordpress/i18n';

const statusLabel = () => ( {
	active: __( 'active', 'dhyan-product-options' ),
	inactive: __( 'inactive', 'dhyan-product-options' ),
	draft: __( 'draft', 'dhyan-product-options' ),
	template: __( 'template', 'dhyan-product-options' ),
	completed: __( 'completed', 'dhyan-product-options' ),
} );

const statusClass = {
	active: 'saue-badge--active',
	inactive: 'saue-badge--inactive',
	draft: 'saue-badge--draft',
	template: 'saue-badge--template',
	completed: 'saue-badge--plan',
};

const StatusBadge = ( { status } ) => {
	const normalized = String( status || 'draft' ).toLowerCase();

	return (
		<span className={ `saue-badge ${ statusClass[ normalized ] || 'saue-badge--draft' }` }>
			{ statusLabel()[ normalized ] || normalized }
		</span>
	);
};

export default StatusBadge;
