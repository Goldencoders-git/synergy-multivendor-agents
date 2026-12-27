/**
 * Component-test mount helper for the Synergy portal (Phase 8.2).
 *
 * Mounts the REAL portal components with the REAL i18n bootstrap. Unlike
 * the admin helper there is no redux/MUI/router stack: the portal is a
 * lightweight read-only app, so the only host concern is language and the
 * runtime config (which the spec injects directly — no wp_localize_script
 * in a browser test).
 *
 * Contract constants mirror src/Portal/AgentPortalAssets::runtime_config().
 */

import React from 'react';
import { mount } from 'cypress/react';

import { initI18n } from '../../frontend-portal/src/i18n';

export const PORTAL_WP_HOST = 'http://wp.test';
export const PORTAL_REST_ROOT = PORTAL_WP_HOST + '/wp-json/sma-commercial/v1';
export const PORTAL_NONCE = 'cy-portal-nonce-1';
export const PORTAL_MY_ACCOUNT = PORTAL_WP_HOST + '/my-account/';

/**
 * Runtime configuration shaped exactly like the WordPress localization.
 *
 * @param {Object} [overrides]
 * @returns {Object}
 */
export function portalConfig(overrides = {}) {
    return {
        restRoot: PORTAL_REST_ROOT,
        wpRestNonce: PORTAL_NONCE,
        currencySymbol: 'USD',
        myAccountUrl: PORTAL_MY_ACCOUNT,
        assetBaseUrl: PORTAL_WP_HOST + '/wp-content/plugins/synergy-multivendor-agents/build/portal-app/',
        i18nLanguage: 'fa',
        endpoint: 'synergy-portal',
        ...overrides,
    };
}

/**
 * Mounts portal UI with the portal i18n instance active.
 *
 * @param {React.ReactNode} ui
 * @param {{language?: string}} [options]
 * @returns {Cypress.Chainable}
 */
export function mountPortal(ui, { language = 'fa' } = {}) {
    const boot = initI18n({ i18nLanguage: language });
    /* i18next boot is genuinely async — chained through cy.wrap so the
     * mount stays inside the Cypress command queue. */
    return cy.wrap(boot, { log: false }).then(() => mount(ui, { log: false }));
}
