const FormSection = ( {
	title,
	description,
	children,
	className = '',
	badge = null,
	actions = null,
	icon = null,
} ) => (
	<section className={ `saue-form-section ${ className }`.trim() }>
		{ ( title || description || actions ) && (
			<div className="saue-form-section__intro">
				<div className="saue-form-section__intro-text">
					{ title && (
						<h2 className="saue-form-section__title">
							{ icon && (
								<span className="saue-form-section__icon" aria-hidden="true">
									{ icon }
								</span>
							) }
							<span>{ title }</span>
							{ badge !== null && badge !== undefined && (
								<span className="saue-form-section__count">{ badge }</span>
							) }
						</h2>
					) }
					{ description && (
						<p className="saue-form-section__desc">{ description }</p>
					) }
				</div>
				{ actions && (
					<div className="saue-form-section__actions">{ actions }</div>
				) }
			</div>
		) }
		<div className="saue-form-section__fields">{ children }</div>
	</section>
);

export default FormSection;
