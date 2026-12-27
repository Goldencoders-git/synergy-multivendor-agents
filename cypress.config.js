/**
 * Phase 3.2 testing standardization: Cypress is the project's approved
 * frontend test framework (owner mandate) for component testing and E2E.
 *
 * - component: mounts the REAL React module graph (same webpack aliases +
 *   babel rule as the production build) through @cypress/webpack-dev-server.
 * - e2e: real-WordPress workflows; every spec is env-gated through
 *   SMA_E2E_BASE_URL — without it every test SELF-SKIPS and is never
 *   counted as passing (mirrors the Playwright contract F-2 semantics
 *   that the project already documents).
 *
 * Environment restriction honored: no browser is downloaded here. The
 * Cypress runtime is the already-installed binary cache
 * (%LOCALAPPDATA%\Cypress\Cache\15.17.0, Electron-bundled Chromium).
 */

const { defineConfig } = require('cypress');
const webpackCompilers = require('./webpack.config');
const path = require('path');

/* webpack.config.js exports an ARRAY (Phase 8.2: admin app + Synergy portal
 * are independent compilers). Component tests bundle against the SAME
 * shared rules/aliases as the admin app, so the first compiler is the
 * reference — unchanged behaviour for every pre-8.2 spec. */
const baseWebpackConfig = Array.isArray(webpackCompilers) ? webpackCompilers[0] : webpackCompilers;

/* TEST-ONLY module-boundary shims (the jest.mock dashboard/reports chart
 * equivalents). Exact-PATH alias keys replace the resolved production
 * file with the cypress shim — production sources stay untouched.
 * jest equivalent: jest.mock('@features/DashboardEcharts'|'@features/ReportsECharts'). */
const feSrc = path.join(__dirname, 'frontend-admin', 'src');
const moduleBoundaryAlias = {
    [path.join(feSrc, 'features', 'DashboardEcharts.jsx')]: path.join(__dirname, 'cypress', 'support', 'shims', 'DashboardEcharts.mock.jsx'),
    [path.join(feSrc, 'features', 'ReportsECharts.jsx')]: path.join(__dirname, 'cypress', 'support', 'shims', 'ReportsECharts.mock.jsx'),
};

/* Component-testing bundler: derived from the SAME webpack.config the
 * production build uses (aliases/@-imports, babel-loader, dev-mode
 * style-loader css rule). The MiniCssExtract/RtlCss plugins and the
 * single-file output rules are production-build-only and are dropped for
 * the in-browser dev server. */
const componentWebpackConfig = {
    mode: 'development',
    devtool: 'inline-source-map',
    target: 'web',
    resolve: {
        extensions: baseWebpackConfig.resolve.extensions,
        alias: {
            ...baseWebpackConfig.resolve.alias,
            ...moduleBoundaryAlias,
        },
    },
    module: {
        rules: baseWebpackConfig.module.rules,
    },
    performance: { hints: false },
    plugins: [],
};

module.exports = defineConfig({
	allowCypressEnv: false,

    expose: {
        smaE2eAdminSlug: process.env.SMA_E2E_ADMIN_SLUG || 'sma-admin',
        smaE2eAdminPath: process.env.SMA_E2E_ADMIN_PATH || '/wp-admin/',
        /* Optional configuration marker for the audited Dokan-absent window;
         * the gated spec self-skips with an explicit reason otherwise. */
        smaDokanState: process.env.SMA_DOKAN_STATE || null,
    },
    e2e: {
        baseUrl: process.env.SMA_E2E_BASE_URL || null,
        specPattern: 'cypress/e2e/**/*.spec.cy.js',
        supportFile: 'cypress/support/e2e.js',
        fixturesFolder: 'cypress/fixtures',
        viewportWidth: 1280,
        viewportHeight: 800,
        /* Live-instance budgets. The local WordPress REST bootstrap answers in
         * ~2-3s and a full admin screen (bundle + principals + context
         * validation + data) needs ~25s, so Cypress' 4s/5s defaults abort
         * every assertion before the app can render. These are waited-for
         * budgets only: no assertion is relaxed or skipped. */
        defaultCommandTimeout: 25000,
        requestTimeout: 45000,
        responseTimeout: 60000,
        /* The local host answers in 1-25 s per request; a full admin screen
         * can exceed 60 s under load. This is a wait budget only. */
        pageLoadTimeout: 120000,
        /* The WP admin app needs a real host; anything else is skipped,
         * never counted as pass. */
        setupNodeEvents(on, config) {
            config.env.smaE2eUser = process.env.SMA_E2E_USER || null;
            config.env.smaE2ePassword = process.env.SMA_E2E_PASSWORD || null;

            return config;
        },
    },
    component: {
        devServer: {
            /* React + webpack is the approved harness combination for the
             * project bundler (Cypress 15's webpack dev-server presets). */
            framework: 'react',
            bundler: 'webpack',
            webpackConfig: componentWebpackConfig,
        },
        specPattern: [
            'cypress/components/**/*.cy.jsx',
            'cypress/unit/**/*.cy.jsx',
        ],
        supportFile: 'cypress/support/component.js',
        indexHtmlFile: 'cypress/support/component-index.html',
        fixturesFolder: 'cypress/fixtures',
        viewportWidth: 1280,
        viewportHeight: 800,
    },
});
