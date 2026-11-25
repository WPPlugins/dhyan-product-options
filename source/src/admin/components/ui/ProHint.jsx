import { ExternalLink } from '@wordpress/components';
import { __ } from '@wordpress/i18n';
import { proInfoUrl, showProInfo } from '../../utils/proInfo';

/**
 * A one-line hint under a setting, shown only while Pro is not active
 * (onboarding §5 S3). Plain text and a normal link: no badge, no button.
 *
 * @param {Object} props
 * @param {string} props.text
 */
const ProHint = ( { text } ) => (
	<span className="saue-pro-hint">
		{ text }{ ' ' }
		<ExternalLink href={ proInfoUrl() }>
			{ __( 'What Pro adds', 'dhyan-product-options' ) }
		</ExternalLink>
	</span>
);

/** Pro hint 1, under "Price type", or undefined while Pro is active. */
export const formulaHint = () => ( showProInfo()
	? <ProHint text={ __( 'Need a price worked out from the shopper\'s answers, such as width times height? Formula pricing is part of Dhyan Product Options Pro.', 'dhyan-product-options' ) } />
	: undefined );

/** Pro hint 2, under the group's Status, or undefined while Pro is active. */
export const visibilityHint = () => ( showProInfo()
	? <ProHint text={ __( 'Showing a group only to some customer roles, or only between two dates, is part of Dhyan Product Options Pro.', 'dhyan-product-options' ) } />
	: undefined );

export default ProHint;
