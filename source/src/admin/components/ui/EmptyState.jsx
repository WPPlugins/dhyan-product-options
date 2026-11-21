import { brandAssetUrl } from '../../utils/adminNav';

/**
 * Empty states teach the first step rather than announcing that nothing is here.
 * The product symbol sits behind the text as a quiet watermark; pass
 * `icon` to use a dashicon name instead on screens where the symbol is noise.
 */
const EmptyState = ( { icon = null, title, description, action = null } ) => (
	<div className="saue-empty">
		<div className="saue-empty__body">
			{ icon ? (
				<span className={ `saue-empty__icon dashicons dashicons-${ icon }` } aria-hidden="true" />
			) : (
				<img
					className="saue-empty__mark"
					src={ brandAssetUrl( 'smart-addons-mark.svg' ) }
					alt=""
					aria-hidden="true"
					width="48"
					height="48"
				/>
			) }
			<h2 className="saue-empty__title">{ title }</h2>
			{ description && <p className="saue-empty__text">{ description }</p> }
			{ action && <div className="saue-empty__actions">{ action }</div> }
		</div>
	</div>
);

export default EmptyState;
