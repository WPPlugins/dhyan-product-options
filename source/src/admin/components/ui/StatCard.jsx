const StatCard = ( { label, value, hint } ) => (
	<div className="saue-stat-card">
		<div className="saue-card__body">
			<p className="saue-stat-card__label">{ label }</p>
			<p className="saue-stat-card__value">{ value }</p>
			{ hint && <p className="saue-stat-card__hint">{ hint }</p> }
		</div>
	</div>
);

export default StatCard;
