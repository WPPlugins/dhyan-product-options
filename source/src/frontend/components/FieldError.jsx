const FieldError = ( { error } ) => {
	if ( ! error ) {
		return null;
	}

	return (
		<p className="saue-field__error" role="alert">
			{ error }
		</p>
	);
};

export default FieldError;
