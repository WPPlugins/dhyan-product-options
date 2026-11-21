import { createRoot } from '@wordpress/element';
import App from './App';
import './tailwind.css';
import './wp-components.css';

/**
 * REST calls use `@wordpress/api-fetch` as a webpack external (`wp.apiFetch`).
 * WordPress core attaches nonce + root-URL middleware when `wp-api-fetch` is
 * enqueued — do not register a competing path→URL rewrite here.
 *
 * Host/port alignment for local tunnels is handled in PHP via the `rest_url`
 * filter in Plugin::alignRestUrlWithRequestHost().
 *
 * Each admin page prints one root, `<div id="saue-…-root" data-view="…">`,
 * inside `.saue-admin` (AdminController::renderPage()). Extension screens
 * are mounted the same way; their components come from `saue.admin.views`.
 */
document.addEventListener( 'DOMContentLoaded', () => {
	// AdminShell reads this to mark the current tab in the plugin's tab bar.
	const mount = ( root, view ) => {
		window.SAUE_ADMIN_VIEW = view;
		createRoot( root ).render( <App view={ view } /> );
	};

	document.querySelectorAll( '.saue-admin > [data-view]' ).forEach( ( root ) => {
		mount( root, root.dataset.view || 'dashboard' );
	} );
} );
