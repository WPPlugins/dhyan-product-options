export const slugifyFilename = ( value ) => (
	String( value || 'addon-group' )
		.toLowerCase()
		.trim()
		.replace( /[^a-z0-9]+/g, '-' )
		.replace( /^-+|-+$/g, '' ) || 'addon-group'
);

export const downloadJson = ( filename, data ) => {
	const blob = new Blob( [ JSON.stringify( data, null, 2 ) ], { type: 'application/json' } );
	const url = URL.createObjectURL( blob );
	const link = document.createElement( 'a' );

	link.href = url;
	link.download = filename.endsWith( '.json' ) ? filename : `${ filename }.json`;
	link.click();

	URL.revokeObjectURL( url );
};

export default downloadJson;
