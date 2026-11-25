import { Button } from '@wordpress/components';
import { __ } from '@wordpress/i18n';
import { starterGroups } from '../../utils/starterGroups';

/**
 * The starter cards (onboarding §5 S2). In the empty state a fourth card,
 * "Start blank", opens an empty group; the template modal shows the three
 * starters only.
 *
 * @param {Object}   props
 * @param {Function} props.onUse     Called with a starter, or null for "Start blank".
 * @param {boolean}  [props.withBlank]
 */
const StarterGroups = ( { onUse, withBlank = false } ) => {
	const cards = [
		...starterGroups(),
		...( withBlank ? [ {
			id: 'blank',
			title: __( 'Start blank', 'dhyan-product-options' ),
			summary: __( 'An empty group with one checkbox.', 'dhyan-product-options' ),
			group: null,
		} ] : [] ),
	];

	return (
		<ul className="saue-starters">
			{ cards.map( ( card ) => (
				<li key={ card.id } className="saue-starters__card" data-starter={ card.id }>
					<h3 className="saue-starters__title">{ card.title }</h3>
					<p className="saue-starters__summary">{ card.summary }</p>
					<Button
						variant={ card.group ? 'primary' : 'secondary' }
						onClick={ () => onUse( card.group ? card : null ) }
						aria-label={ `${ __( 'Use this', 'dhyan-product-options' ) }: ${ card.title }` }
					>
						{ __( 'Use this', 'dhyan-product-options' ) }
					</Button>
				</li>
			) ) }
		</ul>
	);
};

export default StarterGroups;
