/**
 * Component-test mount helper for the Synergy client portal (Phase 8.4).
 *
 * Mounts the REAL ClientPortalApp with the REAL i18n bootstrap and the same
 * runtime-config shape ClientPortalAssets injects. Only the network
 * boundary is stubbed by the specs.
 *
 * Contract constants mirror src/Portal/ClientPortalAssets::runtime_config().
 */

import React from 'react';
import { mount } from 'cypress/react';

import { initI18n } from '../../frontend-portal/src/i18n';

export const CLIENT_WP_HOST = 'http://wp.test';
export const CLIENT_REST_ROOT = CLIENT_WP_HOST + '/wp-json/sma-commercial/v1';
export const CLIENT_NONCE = 'cy-client-nonce-1';
export const CLIENT_MY_ACCOUNT = CLIENT_WP_HOST + '/my-account/';
export const CLIENT_ORDERS_PATH = CLIENT_REST_ROOT + '/portal/client-orders';

/**
 * Runtime configuration shaped exactly like the WordPress localization.
 *
 * @param {Object} [overrides]
 * @returns {Object}
 */
export function clientConfig(overrides = {}) {
    return {
        restRoot: CLIENT_REST_ROOT,
        wpRestNonce: CLIENT_NONCE,
        myAccountUrl: CLIENT_MY_ACCOUNT,
        i18nLanguage: 'fa',
        endpoint: 'synergy-client',
        ...overrides,
    };
}

/**
 * Mounts client UI with the portal i18n instance active.
 *
 * @param {React.ReactNode} ui
 * @param {{language?: string}} [options]
 * @returns {Cypress.Chainable}
 */
export function mountClient(ui, { language = 'fa' } = {}) {
    const boot = initI18n({ i18nLanguage: language });
    return cy.wrap(boot, { log: false }).then(() => mount(ui, { log: false }));
}
