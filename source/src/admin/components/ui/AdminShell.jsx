import { __ } from '@wordpress/i18n';
import { brandAssetUrl, currentView, navItems, navUrl } from '../../utils/adminNav';
import { ADMIN_HOOKS, ExtensionItems } from '../../extensionPoints';

const BrandBar = () => {
	const {
		brandName = __( 'Dhyan Product Options', 'dhyan-product-options' ),
		brandVendor = __( 'by Dhyan Software', 'dhyan-product-options' ),
		docsUrl,
		supportUrl,
		supportEmail,
	} = ( typeof window !== 'undefined' && window.SAUE_ADMIN ) || {};

	const home = navUrl( 'dashboard' );
	const supportHref = supportUrl || ( supportEmail ? `mailto:${ supportEmail }` : null );

	const lockup = (
		<img
			className="saue-brandbar__logo"
			src={ brandAssetUrl( 'smart-addons-horizontal.svg' ) }
			alt={ brandName }
			width="161"
			height="34"
		/>
	);

	return (
		<div className="saue-brandbar">
			{ home ? (
				<a className="saue-brandbar__brand" href={ home }>
					{ lockup }
				</a>
			) : (
				<span className="saue-brandbar__brand">{ lockup }</span>
			) }
			<span className="saue-brandbar__vendor">{ brandVendor }</span>

			<div className="saue-brandbar__meta">
				<ExtensionItems hook={ ADMIN_HOOKS.brandBarItems } />
				{ docsUrl && (
					<a className="saue-brandbar__link" href={ docsUrl } target="_blank" rel="noreferrer">
						{ __( 'Documentation', 'dhyan-product-options' ) }
					</a>
				) }
				{ supportHref && (
					<a className="saue-brandbar__link" href={ supportHref }>
						{ __( 'Support', 'dhyan-product-options' ) }
					</a>
				) }
			</div>
		</div>
	);
};

const AdminNav = ( { active } ) => {
	const items = navItems();

	if ( items.length === 0 ) {
		return null;
	}

	return (
		<nav className="saue-tabs" aria-label={ __( 'Dhyan Product Options pages', 'dhyan-product-options' ) }>
			<ul className="saue-tabs__list">
				{ items.map( ( item ) => {
					const isCurrent = item.view === active;

					return (
						<li key={ item.view } className="saue-tabs__item">
							<a
								className={ `saue-tab${ isCurrent ? ' is-current' : '' }` }
								href={ item.url }
								aria-current={ isCurrent ? 'page' : undefined }
							>
								{ item.icon && (
									<span
										className={ `saue-tab__icon dashicons dashicons-${ item.icon }` }
										aria-hidden="true"
									/>
								) }
								<span>{ item.label }</span>
							</a>
						</li>
					);
				} ) }
			</ul>
		</nav>
	);
};

const AdminShell = ( { children, view } ) => (
	<div className="saue-admin-shell">
		<BrandBar />
		<AdminNav active={ view || currentView() } />
		<div className="saue-admin-shell__body">{ children }</div>
	</div>
);

export default AdminShell;
