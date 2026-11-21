const config = () => ( typeof window !== 'undefined' && window.SAUE_ADMIN ) || {};

/**
 * The plugin's own pages, in menu order, as localized by AdminController.
 * Returns an empty list when the admin was rendered without them, so the shell
 * simply skips the tab bar rather than guessing URLs.
 */
export const navItems = () => {
	const items = config().menu;

	return Array.isArray( items )
		? items.filter( ( item ) => item && item.view && item.url && item.label )
		: [];
};

/** The view index.js mounted, so AdminShell can mark the current tab. */
export const currentView = () =>
	( typeof window !== 'undefined' && window.SAUE_ADMIN_VIEW ) || 'dashboard';

export const navUrl = ( view ) =>
	navItems().find( ( item ) => item.view === view )?.url || null;

/** URL of a generated brand file shipped in assets/brand/. */
export const brandAssetUrl = ( file ) =>
	`${ String( config().pluginUrl || '' ).replace( /\/?$/, '/' ) }assets/brand/${ file }`;
