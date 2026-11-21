import { createRoot } from '@wordpress/element';
import App from './App';
import installBlockStoreCartBridge from './utils/blockStoreCart';
import { ensureMountInsideForm } from './utils/productForm';

// NOTE: The storefront stylesheet is intentionally NOT imported here.
// It is a standalone, hand-authored design system that ships as
// `assets/style-frontend.css` (built from `src/frontend/style.css` via
// `npm run build:styles`) and is enqueued independently of this bundle.
// Importing it would let `wp-scripts build` overwrite the design system.

const mount = () => {
	const rootEl = document.getElementById( 'saue-addon-root' );

	if ( ! rootEl ) {
		return;
	}

	ensureMountInsideForm();

	const saueData = window.SAUE_DATA || {};
	const config = rootEl.dataset.config
		? JSON.parse( rootEl.dataset.config )
		: saueData;

	if ( saueData.usesBlockCart || saueData.isBlockTheme ) {
		installBlockStoreCartBridge();
	}

	createRoot( rootEl ).render( <App config={ config } /> );
};

if ( document.readyState === 'loading' ) {
	document.addEventListener( 'DOMContentLoaded', mount );
} else {
	mount();
}
