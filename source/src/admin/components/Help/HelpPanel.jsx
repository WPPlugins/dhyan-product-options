import { ExternalLink } from '@wordpress/components';
import { applyFilters } from '@wordpress/hooks';
import { __, sprintf } from '@wordpress/i18n';
import AdminShell from '../ui/AdminShell';
import PageHeader from '../ui/PageHeader';
import { brandAssetUrl, navUrl } from '../../utils/adminNav';
import { ADMIN_HOOKS } from '../../extensionPoints';
import { demoUrl, forumUrl, proInfoUrl, showProInfo } from '../../utils/proInfo';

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
				id: 'demo',
				icon: 'store',
				title: __( 'Try the demo store', 'dhyan-product-options' ),
				body: __( 'A demo store with a sample product and an option group you can edit.', 'dhyan-product-options' ),
				href: demoUrl(),
				label: __( 'Open the demo store', 'dhyan-product-options' ),
				external: true,
			},
			{
				id: 'forum',
				icon: 'format-chat',
				title: __( 'Support forum', 'dhyan-product-options' ),
				body: __( 'Ask a question on the WordPress.org support forum.', 'dhyan-product-options' ),
				href: forumUrl(),
				label: __( 'Open the forum', 'dhyan-product-options' ),
				external: true,
			},
			{
				id: 'support',
				icon: 'sos',
				title: __( 'Support', 'dhyan-product-options' ),
				body: __( 'Email us with your site URL and a short description of what you need.', 'dhyan-product-options' ),
				href: `mailto:${ supportEmail }`,
				label: sprintf( /* translators: %s: support email address. */ __( 'Email %s', 'dhyan-product-options' ), supportEmail ),
				external: true,
			},
		],
		// Every step points at a page that exists; nothing here is aspirational.
		steps: [
			{
				title: __( 'Create an add-on group', 'dhyan-product-options' ),
				body: __( 'A group is a set of options shown on a product page — gift wrap, engraving, a size choice. Start from one of the starter groups on the Add-on groups page, or from a blank group.', 'dhyan-product-options' ),
				view: 'dashboard',
				linkLabel: __( 'Go to Add-on groups', 'dhyan-product-options' ),
			},
			{
				title: __( 'Choose where it shows', 'dhyan-product-options' ),
				body: __( 'Choose where each group appears: one product, a product category, or all products. New groups start on one product; widen one to a category or the whole store when you need to. A group with nothing chosen is never shown. Several groups can apply to the same product; Display order decides which comes first.', 'dhyan-product-options' ),
				view: 'dashboard',
				linkLabel: null,
			},
			{
				title: __( 'Match your theme', 'dhyan-product-options' ),
				body: __( 'Set the accent colour, type scale and spacing so add-on fields look like the rest of your product page.', 'dhyan-product-options' ),
				view: 'appearance',
				linkLabel: __( 'Go to Appearance', 'dhyan-product-options' ),
			},
			// Importer plan §4.2: the import reads the extension's REST API v2.
			{
				title: __( 'Coming from WooCommerce Product Add-Ons?', 'dhyan-product-options' ),
				body: __( 'Import its groups as drafts from Add-on groups → Import → From WooCommerce Product Add-Ons. To import from WooCommerce Product Add-Ons, keep it active (version 6.9.0 or newer) until the import is done. Headings and quantity fields are not imported.', 'dhyan-product-options' ),
				view: 'dashboard',
				linkLabel: __( 'Go to Add-on groups', 'dhyan-product-options' ),
			},
		],
		notices: [],
	};
};

/**
 * What is free, and what Pro adds (onboarding §5 S5 and the §5.1 table).
 * Only while Pro is not active. No prices, no buttons styled as ads.
 */
export const freeAndPro = () => ( {
	free: [
		__( '10 field types, including file upload, image select and date', 'dhyan-product-options' ),
		__( 'Fixed or percentage prices, per item or once per line', 'dhyan-product-options' ),
		__( 'Required fields and length, format or pattern checks', 'dhyan-product-options' ),
		__( 'Show or hide fields based on other answers (AND/OR)', 'dhyan-product-options' ),
		__( 'Groups for one product, a category or the whole store', 'dhyan-product-options' ),
		__( 'Live total on the product page, in the classic and block checkout', 'dhyan-product-options' ),
		__( 'Templates, duplicate, import and export', 'dhyan-product-options' ),
		__( 'Appearance settings to match your theme', 'dhyan-product-options' ),
	],
	pro: [
		__( 'Formula pricing, for prices worked out from the shopper\'s answers', 'dhyan-product-options' ),
		__( 'Show a group only to chosen customer roles, or only between two dates', 'dhyan-product-options' ),
		__( 'A collapsible (accordion) layout for long groups', 'dhyan-product-options' ),
		__( 'Reports on the revenue your options bring in', 'dhyan-product-options' ),
		__( 'A/B tests of option groups', 'dhyan-product-options' ),
		__( 'Priority email support', 'dhyan-product-options' ),
	],
} );

export const FreeAndProSection = () => {
	if ( ! showProInfo() ) {
		return null;
	}

	const { free, pro } = freeAndPro();

	return (
		<section className="saue-card saue-free-pro" data-testid="saue-free-pro">
			<div className="saue-card__header">
				<h2 className="saue-card__title">{ __( 'What is free, and what Pro adds', 'dhyan-product-options' ) }</h2>
			</div>
			<div className="saue-free-pro__body">
				<p className="saue-free-pro__intro">
					{ __( 'Everything on these screens is free: no trial, nothing that expires, and no limit on groups, fields or products. Dhyan Product Options Pro is a separate, paid add-on plugin for stores that need more.', 'dhyan-product-options' ) }
				</p>
				<div className="saue-free-pro__lists">
					<div>
						<h3 className="saue-free-pro__heading">{ __( 'Free', 'dhyan-product-options' ) }</h3>
						<ul className="saue-free-pro__list">
							{ free.map( ( item ) => <li key={ item }>{ item }</li> ) }
						</ul>
					</div>
					<div>
						<h3 className="saue-free-pro__heading">{ __( 'Dhyan Product Options Pro adds', 'dhyan-product-options' ) }</h3>
						<ul className="saue-free-pro__list">
							{ pro.map( ( item ) => <li key={ item }>{ item }</li> ) }
						</ul>
					</div>
				</div>
				<ExternalLink href={ proInfoUrl() } className="saue-help-link">
					{ __( 'See what Pro adds', 'dhyan-product-options' ) }
				</ExternalLink>
				<p className="saue-free-pro__last">
					{ __( 'Your options keep working whether or not you buy Pro.', 'dhyan-product-options' ) }
				</p>
			</div>
		</section>
	);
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

			<FreeAndProSection />
		</AdminShell>
	);
};

export default HelpPanel;
