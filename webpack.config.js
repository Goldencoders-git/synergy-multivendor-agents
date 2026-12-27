/**
 * Phase 2/8.2 build: the React administration application + the unified
 * Synergy portal application.
 *
 * Two INDEPENDENT builds, each with its own output directory, so the
 * WordPress enqueue layers resolve their own artifacts deterministically:
 *
 *   build/admin-app/js/sma-admin.[contenthash].js        (src\AdminApp\AdminAppAssets.php)
 *   build/admin-app/css/sma-admin.[contenthash].css
 *   build/admin-app/css/sma-admin.rtl.[contenthash].css   (RTL mirror)
 *   build/admin-app/fonts/…                               (Vazirmatn)
 *
 *   build/portal-app/js/sma-portal.[contenthash].js       (src\Portal\AgentPortalAssets.php)
 *   build/portal-app/css/sma-portal.[contenthash].css
 *   build/portal-app/css/sma-portal.rtl.css               (RTL mirror)
 *   build/portal-app/fonts/…                              (Vazirmatn)
 *
 * `clean: true` is scoped to each compiler's own output.path, so the
 * portal build never touches the admin artifacts and vice versa.
 *
 * The old per-area entry map (freelance/management/invoice/…) built on the
 * retired assets/src tree whose outputs were removed in the Phase 1
 * cleanup; this config replaces it entirely.
 *
 * Consumers that expect a SINGLE config object (cypress.config.js) read
 * the first compiler through an Array.isArray guard.
 */

const path = require('path');
const MiniCssExtractPlugin = require('mini-css-extract-plugin');
const RtlCssPlugin = require('rtlcss-webpack-plugin');

const isProd = process.env.NODE_ENV === 'production' || process.argv.includes('--mode', 'production');

const sharedRules = [
    {
        test: /\.(js|jsx)$/i,
        exclude: /node_modules/,
        loader: 'babel-loader',
    },
    {
        test: /\.(woff2?|ttf|eot)$/i,
        type: 'asset/resource',
    },
    {
        test: /\.(png|jpe?g|gif|svg)$/i,
        type: 'asset/resource',
        generator: { filename: 'images/[name][ext]' },
    },
    {
        test: /\.s?css$/i,
        use: [
            isProd
                ? { loader: MiniCssExtractPlugin.loader, options: { publicPath: '../' } }
                : 'style-loader',
            { loader: 'css-loader', options: { importLoaders: 2, url: true } },
            'postcss-loader',
            'sass-loader',
        ],
    },
];

const adminAliases = {
    '@': path.resolve(__dirname, 'frontend-admin/src'),
    '@api': path.resolve(__dirname, 'frontend-admin/src/api'),
    '@app': path.resolve(__dirname, 'frontend-admin/src/app'),
    '@components': path.resolve(__dirname, 'frontend-admin/src/components'),
    '@features': path.resolve(__dirname, 'frontend-admin/src/features'),
    '@hooks': path.resolve(__dirname, 'frontend-admin/src/hooks'),
    '@utils': path.resolve(__dirname, 'frontend-admin/src/utils'),
    '@i18n': path.resolve(__dirname, 'frontend-admin/src/i18n'),
    // Phase 8.2 — available to component specs, never shadowing '@…'.
    '@portal': path.resolve(__dirname, 'frontend-portal/src'),
};

const portalAliases = {
    '@portal': path.resolve(__dirname, 'frontend-portal/src'),
    '@portal-api': path.resolve(__dirname, 'frontend-portal/src/api'),
    '@portal-app': path.resolve(__dirname, 'frontend-portal/src/app'),
    '@portal-components': path.resolve(__dirname, 'frontend-portal/src/components'),
    '@portal-hooks': path.resolve(__dirname, 'frontend-portal/src/hooks'),
    '@portal-utils': path.resolve(__dirname, 'frontend-portal/src/utils'),
    '@portal-i18n': path.resolve(__dirname, 'frontend-portal/src/i18n'),
    // The administration aliases stay resolvable (a portal test may reuse
    // a shared module boundary); both trees are additive.
    '@': path.resolve(__dirname, 'frontend-admin/src'),
};

/**
 * Creates one deterministic compiler.
 *
 * @param {Object} options
 * @param {string} options.name      Entry + asset base name.
 * @param {string} options.entry     Entry module path.
 * @param {string} options.outputDir Output directory (relative to the plugin root).
 * @param {Object} options.aliases   Resolve aliases for this application.
 * @returns {Object} Webpack configuration.
 */
function createCompiler({ name, entry, outputDir, aliases }) {
    return {
        name,
        mode: isProd ? 'production' : 'development',
        context: path.resolve(__dirname),
        entry: {
            [name]: entry,
        },
        output: {
            path: path.resolve(__dirname, outputDir),
            filename: isProd ? 'js/[name].[contenthash].js' : 'js/[name].js',
            assetModuleFilename: 'fonts/[name][ext]',
            clean: true,
            publicPath: '',
        },
        resolve: {
            extensions: ['.js', '.jsx'],
            alias: aliases,
        },
        devtool: isProd ? false : 'source-map',
        optimization: {
            splitChunks: false, // single deterministic bundle for the WP enqueue
            runtimeChunk: false,
        },
        performance: { hints: false },
        module: {
            rules: sharedRules,
        },
        plugins: [
            new MiniCssExtractPlugin({
                filename: isProd ? 'css/[name].[contenthash].css' : 'css/[name].css',
            }),
            new RtlCssPlugin({
                // rtlcss-webpack-plugin does not implement [contenthash]; the
                // .rtl mirror ships unhashed and relies on the WP-side
                // filemtime cache buster (AdminAppAssets / AgentPortalAssets).
                filename: 'css/[name].rtl.css',
            }),
        ],
        stats: { errorDetails: true },
    };
}

module.exports = [
    createCompiler({
        name: 'sma-admin',
        entry: './frontend-admin/src/index.js',
        outputDir: 'build/admin-app',
        aliases: adminAliases,
    }),
    createCompiler({
        name: 'sma-portal',
        entry: './frontend-portal/src/index.js',
        outputDir: 'build/portal-app',
        aliases: portalAliases,
    }),
];
