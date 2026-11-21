const FormField = ( { children, className = '' } ) => (
	<div className={ `saue-form-field ${ className }`.trim() }>{ children }</div>
);

export default FormField;
