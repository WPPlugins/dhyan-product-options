/**
 * Re-bind wp-scripts webpack plugins to the same webpack instance webpack-cli uses.
 *
 * pnpm can install multiple webpack copies; DefinePlugin from @wordpress/scripts
 * may not match the Compiler class used by webpack-cli in the same build.
 */
const path = require('path');

/**
 * @param {string} [baseDir] Package root (defaults to cwd when wp-scripts runs).
 * @returns {typeof import('webpack')}
 */
function resolveBuildWebpack(baseDir = process.cwd()) {
	const scriptsRoot = path.dirname(
		require.resolve('@wordpress/scripts/package.json', { paths: [baseDir] })
	);
	const webpackCliRoot = path.dirname(
		require.resolve('webpack-cli/package.json', { paths: [scriptsRoot] })
	);

	return require(require.resolve('webpack', { paths: [webpackCliRoot] }));
}

/**
 * @param {import('webpack').WebpackPluginInstance[] | undefined} plugins
 * @param {string} [baseDir]
 * @returns {import('webpack').WebpackPluginInstance[]}
 */
function normalizeWpScriptsPlugins(plugins, baseDir) {
	const webpack = resolveBuildWebpack(baseDir);

	return (plugins ?? []).map((plugin) => {
		if (!plugin?.constructor?.name) {
			return plugin;
		}

		switch (plugin.constructor.name) {
			case 'DefinePlugin':
				return new webpack.DefinePlugin(plugin.definitions ?? {});
			case 'ProvidePlugin':
				return new webpack.ProvidePlugin(plugin.definitions ?? {});
			case 'EnvironmentPlugin': {
				const keys = plugin.keys ?? Object.keys(plugin.defaultValues ?? {});

				return new webpack.EnvironmentPlugin(keys);
			}
			default:
				return plugin;
		}
	});
}

/**
 * @param {import('webpack').Configuration} config
 * @param {string} [baseDir]
 * @returns {import('webpack').Configuration}
 */
function withSingleWebpackInstance(config, baseDir) {
	return {
		...config,
		plugins: normalizeWpScriptsPlugins(config.plugins, baseDir),
	};
}

module.exports = {
	resolveBuildWebpack,
	normalizeWpScriptsPlugins,
	withSingleWebpackInstance,
};
