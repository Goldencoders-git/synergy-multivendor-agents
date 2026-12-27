/**
 * Cypress E2E — navigation, RTL rendering, and error surfacing.
 *
 * Status: STRUCTURE IMPLEMENTED, NOT EXECUTED (dedicated test WP needed).
 */

import { itE2e } from '../support/e2e-gate';

describe('navigation, RTL rendering & error surface (Cypress E2E)', () => {
    beforeEach(() => {
        cy.session('admin', () => cy.wpAdminLogin());
    });

    itE2e('the document direction is rtl and the language is the WordPress fa-IR locale', () => {
        cy.visitAdminApp();
        cy.document().its('documentElement').should('have.attr', 'dir', 'rtl');
        // WordPress renders the Persian locale as fa-IR; the app's i18n
        // language is normalized to `fa` separately.
        cy.document().its('documentElement').should('have.attr', 'lang').and('match', /^fa(-IR)?$/);
    });

    itE2e('the Persian font (Vazirmatn) is reachable over the plugin asset path', () => {
        cy.visitAdminApp();
        cy.document()
            .its('fonts')
            .invoke('check', '12px Vazirmatn')
            .should('eq', true);
    });

    itE2e('route navigation works across the manager sections without console errors', () => {
        const consoleErrors = [];
        cy.on('window:before:load', (win) => {
            win.addEventListener('error', (event) => consoleErrors.push(String(event.message)));
        });
        cy.visitAdminApp('#/dashboard');
        // In-app hash navigation after one full page load: each route still
        // mounts its own screen (and lazy chunk). Repeated full page loads of
        // wp-admin exceeded the host page-load budget (2026-12-15).
        ['representatives', 'withdraws', 'products', 'commissions/settings', 'reports'].forEach((section) => {
            cy.window().then((win) => {
                win.location.hash = '#/' + section;
            });
            cy.hash().should('eq', '#/' + section);
            cy.get('#sma-admin-root').should('be.visible');
        });
        cy.wrap(null).then(() => {
            expect(consoleErrors, 'no uncaught JS errors across sections').to.deep.equal([]);
        });
    });

    itE2e('unauthorized REST responses surface the session-expired guidance (fail-closed UI)', () => {
        cy.intercept('GET', '**/wp-json/sma-admin/v1/withdraws*', { statusCode: 401 }).as('expired');
        cy.visitAdminApp('#/withdraws');
        cy.wait('@expired');
        cy.contains('نشست شما منقضی شده است').should('be.visible');
    });
});
