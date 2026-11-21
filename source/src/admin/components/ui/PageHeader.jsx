/**
 * Page title, one sentence of explanation, and the screen's primary action.
 *
 * The product brand is NOT repeated here — it lives once in the shell's brand
 * bar (see AdminShell). `back` renders a quiet breadcrumb above the title for
 * screens reached from a list.
 */
const PageHeader = ( { title, description, actions = null, back = null } ) => (
	<header className="saue-page-header">
		{ back && (
			<button type="button" className="saue-page-header__back" onClick={ back.onClick }>
				<span className="dashicons dashicons-arrow-left-alt2" aria-hidden="true" />
				{ back.label }
			</button>
		) }
		<div className="saue-page-header__main">
			<div className="saue-page-header__text">
				<h1 className="saue-page-header__title">{ title }</h1>
				{ description && (
					<p className="saue-page-header__desc">{ description }</p>
				) }
			</div>
			{ actions && (
				<div className="saue-page-header__actions">{ actions }</div>
			) }
		</div>
	</header>
);

export default PageHeader;
