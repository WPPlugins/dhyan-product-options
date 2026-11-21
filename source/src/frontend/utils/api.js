import apiFetch from '@wordpress/api-fetch';
import { __ } from '@wordpress/i18n';

/**
 * Authenticated storefront REST client.
 *
 * Uses WordPress core `wp-api-fetch` nonce middleware (`X-WP-Nonce`).
 * Reserved for CSRF-protected endpoints such as file upload.
 *
 * @param {Object} options apiFetch options (`path`, `method`, `data`, …).
 * @return {Promise<*>}
 */
export function saueAuthFetch( options ) {
	return apiFetch( options );
}

/**
 * Authenticated storefront REST helper (alias of `saueAuthFetch`).
 * Used by upload and any CSRF-protected storefront calls.
 *
 * @param {Object} options apiFetch options.
 * @return {Promise<*>}
 */
export default function saueApiFetch( options ) {
	return saueAuthFetch( options );
}

/**
 * Resolve the REST root URL for anonymous storefront requests.
 *
 * @return {string}
 */
function getRestRoot() {
	const data = window.SAUE_DATA || {};
	const root = typeof data.restUrl === 'string' ? data.restUrl : '/wp-json/';

	return root.endsWith( '/' ) ? root : `${ root }/`;
}

/**
 * Build a full REST URL from an apiFetch-style path.
 *
 * @param {string} path e.g. `/saue/v1/price-preview`
 * @return {string}
 */
function resolvePublicUrl( path ) {
	const normalized = String( path || '' ).replace( /^\//, '' );

	return getRestRoot() + normalized;
}

/**
 * Public storefront REST client.
 *
 * Intentionally omits `X-WP-Nonce` so WordPress `rest_cookie_check_errors()`
 * treats the request as anonymous. Use only for routes with
 * `permission_callback => __return_true` (price-preview, analytics/events,
 * etc.). Never use for upload or admin routes.
 *
 * Credentials stay `same-origin` (not `omit`): some hosts front the site with
 * an edge bot-challenge that only trusts requests carrying the cookie it set
 * on page load, so dropping all cookies gets this call blocked at the edge
 * before it ever reaches WordPress. `same-origin` still never leaks cookies
 * cross-origin and does not reintroduce the nonce bug, since no `X-WP-Nonce`
 * header is sent either way.
 *
 * @param {Object} options
 * @param {string} [options.path]
 * @param {string} [options.url]
 * @param {string} [options.method]
 * @param {Object} [options.data]
 * @param {AbortSignal} [options.signal]
 * @param {boolean} [options.keepalive]
 * @return {Promise<*>}
 */
export async function sauePublicFetch( options = {} ) {
	const {
		path,
		url,
		method = 'GET',
		data,
		signal,
		keepalive = false,
	} = options;

	const headers = {
		Accept: 'application/json, */*;q=0.1',
	};

	const fetchOptions = {
		method,
		credentials: 'same-origin',
		headers,
	};

	if ( signal ) {
		fetchOptions.signal = signal;
	}

	if ( keepalive ) {
		fetchOptions.keepalive = true;
	}

	if ( data !== undefined ) {
		headers[ 'Content-Type' ] = 'application/json';
		fetchOptions.body = JSON.stringify( data );
	}

	const response = await window.fetch(
		url || resolvePublicUrl( path ),
		fetchOptions
	);

	const text = await response.text();
	let payload = null;

	if ( text ) {
		try {
			payload = JSON.parse( text );
		} catch {
			payload = { code: 'invalid_json', message: text };
		}
	}

	if ( ! response.ok ) {
		const error = {
			code: payload?.code || 'fetch_error',
			message: payload?.message || response.statusText || __( 'Request failed.', 'dhyan-product-options' ),
			data: payload?.data,
			name: 'SauePublicFetchError',
		};

		throw error;
	}

	return payload;
}
