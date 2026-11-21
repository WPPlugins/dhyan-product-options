import { Button } from '@wordpress/components';
import { __ } from '@wordpress/i18n';

const OptionImagePicker = ( { option, onChange } ) => {
	const pickImage = () => {
		if ( ! window.wp?.media ) {
			return;
		}

		const frame = window.wp.media( {
			title: __( 'Select option image', 'dhyan-product-options' ),
			button: { text: __( 'Use image', 'dhyan-product-options' ) },
			multiple: false,
			library: { type: 'image' },
		} );

		frame.on( 'select', () => {
			const attachment = frame.state().get( 'selection' ).first().toJSON();
			const imageUrl = attachment?.sizes?.thumbnail?.url || attachment?.url || '';

			onChange( {
				image_id: attachment.id,
				image_url: imageUrl,
			} );
		} );

		frame.open();
	};

	const clearImage = () => {
		onChange( {
			image_id: null,
			image_url: '',
		} );
	};

	return (
		<div className="saue-option-image-picker">
			{ option.image_url ? (
				<div className="saue-option-image-picker__preview">
					<img src={ option.image_url } alt="" />
					<div className="saue-option-image-picker__actions">
						<Button variant="secondary" isSmall onClick={ pickImage }>
							{ __( 'Replace', 'dhyan-product-options' ) }
						</Button>
						<Button variant="secondary" isSmall isDestructive onClick={ clearImage }>
							{ __( 'Remove', 'dhyan-product-options' ) }
						</Button>
					</div>
				</div>
			) : (
				<Button variant="secondary" isSmall onClick={ pickImage }>
					{ __( 'Select image', 'dhyan-product-options' ) }
				</Button>
			) }
		</div>
	);
};

export default OptionImagePicker;
