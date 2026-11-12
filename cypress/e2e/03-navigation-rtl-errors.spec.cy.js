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

    itE2e('the document direction is rtl and the language is fa', () => {
        cy.visitAdminApp();
        cy.document().its('documentElement').should('have.attr', 'dir', 'rtl');
        cy.document().its('documentElement').should('have.attr', 'lang', 'fa');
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
        ['representatives', 'withdraws', 'products', 'commissions/settings', 'reports'].forEach((section) => {
            cy.visitAdminApp('#/' + section);
            cy.get('body').should('be.visible');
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
