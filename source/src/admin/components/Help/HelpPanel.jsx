import { ExternalLink } from '@wordpress/components';
import { applyFilters } from '@wordpress/hooks';
import { __, sprintf } from '@wordpress/i18n';
import AdminShell from '../ui/AdminShell';
import PageHeader from '../ui/PageHeader';
import { brandAssetUrl, navUrl } from '../../utils/adminNav';
import { ADMIN_HOOKS } from '../../extensionPoints';

/**
 * The core's Help & Support content. Extensions (Pro: licence activation,
 * ticketing and the Dhyan Cloud account) adjust it through `saue.admin.help`.
 */
export const coreHelpContent = () => {
	const docsUrl = window.SAUE_ADMIN?.docsUrl || 'https://dhyansoftware.com/docs/smart-addons/';
	const supportEmail = window.SAUE_ADMIN?.supportEmail || 'support@dhyansoftware.com';

	return {
		description: __( 'Documentation and first steps for Dhyan Product Options.', 'dhyan-product-options' ),
		cards: [
			{
				id: 'docs',
				icon: 'book-alt',
				title: __( 'Documentation', 'dhyan-product-options' ),
				body: __( 'Install guides, the add-on builder, and WooCommerce compatibility notes.', 'dhyan-product-options' ),
				href: docsUrl,
				label: __( 'Browse the docs', 'dhyan-product-options' ),
				external: true,
			},
			{
				id: 'support',
				icon: 'sos',
				title: __( 'Support', 'dhyan-product-options' ),
				body: __( 'Email us with your site URL and a short description of what you need.', 'dhyan-product-options' ),
				href: `mailto:${ supportEmail }`,
				/* translators: %s: support email address. */
				label: sprintf( __( 'Email %s', 'dhyan-product-options' ), supportEmail ),
				external: true,
			},
		],
		// Every step points at a page that exists; nothing here is aspirational.
		steps: [
			{
				title: __( 'Create an add-on group', 'dhyan-product-options' ),
				body: __( 'A group is a set of options shown on a product page — gift wrap, engraving, a size choice. Start from a template if you prefer.', 'dhyan-product-options' ),
				view: 'dashboard',
				linkLabel: __( 'Go to Add-on groups', 'dhyan-product-options' ),
			},
			{
				title: __( 'Choose where it shows', 'dhyan-product-options' ),
				body: __( 'Scope a group to every product, one product, or a product category. Several groups can apply to the same product; Display order decides which comes first.', 'dhyan-product-options' ),
				view: 'dashboard',
				linkLabel: null,
			},
			{
				title: __( 'Match your theme', 'dhyan-product-options' ),
				body: __( 'Set the accent colour, type scale and spacing so add-on fields look like the rest of your product page.', 'dhyan-product-options' ),
				view: 'appearance',
				linkLabel: __( 'Go to Appearance', 'dhyan-product-options' ),
			},
		],
		notices: [],
	};
};

const HelpPanel = () => {
	const { description, cards, steps, notices } = applyFilters( ADMIN_HOOKS.help, coreHelpContent() );

	return (
		<AdminShell>
			<div className="saue-hero">
				<img
					className="saue-hero__art"
					src={ brandAssetUrl( 'smart-addons-admin-header.svg' ) }
					alt=""
					aria-hidden="true"
				/>
			</div>

			<PageHeader
				title={ __( 'Help & Support', 'dhyan-product-options' ) }
				description={ description }
			/>

			{ ( notices || [] ).map( ( HelpNotice, index ) => (
				<HelpNotice key={ index } />
			) ) }

			<div className="saue-help-grid">
				{ ( cards || [] ).map( ( card ) => (
					<div key={ card.title } className="saue-help-card">
						<span
							className={ `saue-help-card__icon dashicons dashicons-${ card.icon }` }
							aria-hidden="true"
						/>
						<h2 className="saue-help-card__title">{ card.title }</h2>
						<p className="saue-help-card__body">{ card.body }</p>
						<ExternalLink href={ card.href } className="saue-help-link">
							{ card.label }
						</ExternalLink>
					</div>
				) ) }
			</div>

			<section className="saue-card saue-steps">
				<div className="saue-card__header">
					<h2 className="saue-card__title">{ __( 'First steps', 'dhyan-product-options' ) }</h2>
				</div>
				<ol className="saue-steps__list">
					{ ( steps || [] ).map( ( step, index ) => {
						const href = navUrl( step.view );

						return (
							<li key={ step.title } className="saue-steps__item">
								<span className="saue-steps__number" aria-hidden="true">{ index + 1 }</span>
								<div className="saue-steps__text">
									<h3 className="saue-steps__title">{ step.title }</h3>
									<p className="saue-steps__body">{ step.body }</p>
									{ step.linkLabel && href && (
										<a className="saue-help-link" href={ href }>{ step.linkLabel }</a>
									) }
								</div>
							</li>
						);
					} ) }
				</ol>
			</section>
		</AdminShell>
	);
};

export default HelpPanel;
