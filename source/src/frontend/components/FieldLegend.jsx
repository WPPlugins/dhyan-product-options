import { __ } from '@wordpress/i18n';
const FieldLegend = ( { label, required } ) => (
	<legend className="saue-field__label">
		{ label }
		{ required && (
			<>
				<span className="saue-field__required" aria-hidden="true"> *</span>
				<span className="screen-reader-text">{ ' ' }{ __( '(required)', 'dhyan-product-options' ) }</span>
			</>
		) }
	</legend>
);

export default FieldLegend;
