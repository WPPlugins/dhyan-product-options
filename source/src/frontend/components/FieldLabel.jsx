import { __ } from '@wordpress/i18n';
const FieldLabel = ( { label, required, htmlFor } ) => {
	const Tag = htmlFor ? 'label' : 'span';
	const props = htmlFor ? { htmlFor } : {};

	return (
		<Tag className="saue-field__label" { ...props }>
			{ label }
			{ required && (
				<>
					<span className="saue-field__required" aria-hidden="true"> *</span>
					<span className="screen-reader-text">{ ' ' }{ __( '(required)', 'dhyan-product-options' ) }</span>
				</>
			) }
		</Tag>
	);
};

export default FieldLabel;
