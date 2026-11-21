const defaultConfig = require('@wordpress/scripts/config/webpack.config');
const CopyWebpackPlugin = require('copy-webpack-plugin');
const path = require('path');
const {
	withSingleWebpackInstance,
} = require('./scripts/normalize-wp-scripts-plugins');

module.exports = withSingleWebpackInstance({
	...defaultConfig,
	entry: {
		admin: path.resolve(__dirname, 'src/admin/index.js'),
		frontend: path.resolve(__dirname, 'src/frontend/index.js'),
	},
	output: {
		...defaultConfig.output,
		// Not *.min.js and no name ending in "min.js": WordPress.org's
		// translation tools skip or shorten those (D-14A S5.2), so the admin
		// entry is written as admin-app.js. Its stylesheet stays admin.css.
		filename: ( { chunk } ) => ( chunk.name === 'admin' ? 'admin-app.js' : '[name].js' ),
		path: path.resolve(__dirname, 'assets'),
		// Preserve hand-built CSS and static copies; only replace JS bundles + asset.php.
		clean: {
			keep: /(style-frontend.*\.css$|admin\.css$|admin-rtl\.css$|admin-order.*|logo\.png$|images\/|brand\/|fonts\/)/,
		},
	},
	plugins: [
		...defaultConfig.plugins,
		// Static assets (logos, icons, etc.) live in src/static and are copied
		// verbatim into assets/ on every build. wp-scripts wipes assets/ before
		// each build, so anything static must be sourced from here — never
		// hand-placed into assets/.
		new CopyWebpackPlugin({
			patterns: [
				{
					from: path.resolve(__dirname, 'src/static'),
					to: path.resolve(__dirname, 'assets'),
				},
			],
		}),
	],
}, __dirname);
