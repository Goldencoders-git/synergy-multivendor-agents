/**
 * Phase 2 build: the React administration application.
 *
 * Deterministic production output consumed by the WordPress enqueue layer
 * (src\AdminApp\AdminAppAssets.php):
 *
 *     build/admin-app/js/sma-admin.[contenthash].js
 *     build/admin-app/css/sma-admin.[contenthash].css       (logical CSS)
 *     build/admin-app/css/sma-admin.rtl.[contenthash].css   (RTL mirror)
 *     build/admin-app/fonts/…                               (Vazirmatn)
 *
 * The old per-area entry map (freelance/management/invoice/…) built on the
 * retired assets/src tree whose outputs were removed in the Phase 1
 * cleanup; this config replaces it entirely.
 */

const path = require('path');
const MiniCssExtractPlugin = require('mini-css-extract-plugin');
const RtlCssPlugin = require('rtlcss-webpack-plugin');

const isProd = process.env.NODE_ENV === 'production' || process.argv.includes('--mode', 'production');

const webpackConfig = {
    mode: isProd ? 'production' : 'development',
    context: path.resolve(__dirname),
    entry: {
        'sma-admin': './frontend-admin/src/index.js',
    },
    output: {
        path: path.resolve(__dirname, 'build/admin-app'),
        filename: isProd ? 'js/[name].[contenthash].js' : 'js/[name].js',
        assetModuleFilename: 'fonts/[name][ext]',
        clean: true,
        publicPath: '',
    },
    resolve: {
        extensions: ['.js', '.jsx'],
        alias: {
            '@': path.resolve(__dirname, 'frontend-admin/src'),
            '@api': path.resolve(__dirname, 'frontend-admin/src/api'),
            '@app': path.resolve(__dirname, 'frontend-admin/src/app'),
            '@components': path.resolve(__dirname, 'frontend-admin/src/components'),
            '@features': path.resolve(__dirname, 'frontend-admin/src/features'),
            '@hooks': path.resolve(__dirname, 'frontend-admin/src/hooks'),
            '@utils': path.resolve(__dirname, 'frontend-admin/src/utils'),
            '@i18n': path.resolve(__dirname, 'frontend-admin/src/i18n'),
        },
    },
    devtool: isProd ? false : 'source-map',
    optimization: {
        splitChunks: false, // single deterministic bundle for the WP enqueue
        runtimeChunk: false,
    },
    performance: { hints: false },
    module: {
        rules: [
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
                    isProd ? MiniCssExtractPlugin.loader : 'style-loader',
                    { loader: 'css-loader', options: { importLoaders: 2, url: true } },
                    'postcss-loader',
                    'sass-loader',
                ],
            },
        ],
    },
    plugins: [
        new MiniCssExtractPlugin({
            filename: isProd ? 'css/[name].[contenthash].css' : 'css/[name].css',
        }),
        new RtlCssPlugin({
            // rtlcss-webpack-plugin does not implement [contenthash]; the
            // .rtl mirror ships unhashed and relies on the WP-side filemtime
            // cache buster (see AdminAppAssets::asset_version).
            filename: 'css/[name].rtl.css',
        }),
    ],
    stats: { errorDetails: true },
};

module.exports = webpackConfig;
