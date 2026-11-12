/**
 * Component-test mount helper: composes the EXACT provider stack the WP
 * host uses (runtime config → i18n fa → RTK store → RTL theme →
 * notistack → optional router) so features run through their real code
 * path and the HTTP layer is stubbed with cy.intercept.
 *
 * Contract constants mirror frontend-admin/src/__tests__/msw-support.js
 * (msw itself is NOT imported: the jest harness must stay jest-only).
 */

import React from 'react';
import { mount } from 'cypress/react';
import { Provider } from 'react-redux';
import { ThemeProvider } from '@mui/material/styles';
import { SnackbarProvider } from 'notistack';
import { MemoryRouter } from 'react-router-dom';

import i18nInit, { initI18n } from '@i18n';
import { createAppTheme } from '@app/theme';
import { createStore } from '@app/store';
import { appConfig } from '@utils/config-runtime';

export const WP_HOST = 'http://wp.test';
export const REST_ROOT = WP_HOST + '/wp-json/sma-admin/v1';
export const REST_SYNERGY = WP_HOST + '/wp-json/synergy/v1';
export const ADMIN_AJAX_URL = WP_HOST + '/wp-admin/admin-ajax.php';
export const REST_NONCE = 'cy-rest-nonce-1';
export const REP_ADMIN_NONCE = 'cy-rep-nonce-1';

const theme = createAppTheme('rtl', 'light');

/**
 * @param {React.ReactNode} ui
 * @param {Object} [options]
 * @param {String} [options.route]   MemoryRouter initial entry
 * @param {Boolean} [options.router] wrap in MemoryRouter (default true)
 * @param {Object} [options.store]   inject a caller-owned RTK store (hook
 *                                   probes that must share the store with
 *                                   the test); default creates a fresh one
 */
export function mountWithProviders(ui, { route = '/dashboard', router = true, store = null } = {}) {
    const boot = initI18n({ i18nLanguage: 'fa' }).then(() => i18nInit.changeLanguage('fa')).then(() => {
        appConfig.set({
            restRoot: REST_ROOT,
            wpRestNonce: REST_NONCE,
            adminAjax: ADMIN_AJAX_URL,
            repAdminNonce: REP_ADMIN_NONCE,
            currencySymbol: 'تومان',
            i18nLanguage: 'fa',
            assetBaseUrl: WP_HOST + '/wp-content/plugins/synergy-multivendor-agents/build/admin-app/',
        });
    });
    /* The i18n/i18next boot is genuinely async; it is chained through
     * cy.wrap so mount stays inside the Cypress command queue (an
     * async/await wrapper would mix a returned promise with cy
     * commands and fail the spec). */
    return cy.wrap(boot, { log: false }).then(() => {
        const activeStore = store || createStore();
        const providers = (node) => (
            <Provider store={activeStore}>
                <ThemeProvider theme={theme}>
                    <SnackbarProvider maxSnack={3}>
                        {router ? <MemoryRouter initialEntries={[route]}>{node}</MemoryRouter> : node}
                    </SnackbarProvider>
                </ThemeProvider>
            </Provider>
        );
        return mount(providers(ui), { log: false });
    });
}
