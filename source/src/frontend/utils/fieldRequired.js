export const isFieldRequired = ( field ) => Boolean( field?.required || field?.settings?.required );

export const groupHasRequiredFields = ( group ) => (
	( group?.fields || [] ).some( ( field ) => isFieldRequired( field ) )
);

export default isFieldRequired;
