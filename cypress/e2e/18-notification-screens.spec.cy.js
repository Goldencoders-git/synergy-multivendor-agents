/**
 * E2E 18 — live notification screens (AUD-01 / AUD-02 regression).
 *
 * Runs the real built admin bundle against the live REST contract:
 *   - the configuration screen reaches its real cards (no endless spinner);
 *   - opening analytics issues ZERO CSV export requests, and one explicit
 *     click issues exactly one (AUD-01 live regression);
 *   - the bulk campaign screen renders its real form.
 */

import { itE2e } from '../support/e2e-gate';

const EXPORT_GLOB = '**/notifications/analytics/export*';

describe('notification screens on the live admin app', () => {
    beforeEach(() => {
        cy.session('admin', () => cy.wpAdminLogin());
        cy.viewport(1280, 900);
    });

    itE2e('the configuration screen renders the real configuration instead of spinning', () => {
        cy.visitAdminApp('#/notifications/settings');

        // the real screen reached its sections
        cy.contains('h6', /طبقه‌بندی|دسته‌/, { timeout: 20000 }).should('be.visible');
        cy.contains(/کانال‌ها|شبکه/, { timeout: 20000 }).should('be.visible');
        cy.get('.MuiCircularProgress-root').should('not.exist');

        cy.screenshot('notifications/settings');
    });

    itE2e('AUD-01: analytics requests no CSV on mount and exactly one per click', () => {
        cy.intercept('GET', EXPORT_GLOB).as('export');
        cy.visitAdminApp('#/notifications/analytics');

        // the analytics read completed (real totals, not a skeleton)
        cy.contains('h4', /تحلیل|آمار/, { timeout: 20000 }).should('be.visible');
        cy.contains(/صدور|CSV/, { timeout: 20000 }).should('be.visible');
        cy.wait(1500);

        // no export request before an explicit user action
        cy.get('@export.all').should('have.length', 0);

        cy.contains('button', /CSV|صدور/).click();
        cy.wait('@export').its('response.statusCode').should('eq', 200);
        cy.get('@export.all').should('have.length', 1);

        cy.screenshot('notifications/analytics');
    });

    itE2e('the bulk campaign screen renders its real form', () => {
        cy.visitAdminApp('#/notifications/bulk');

        // wait for the real form (skeletons are the loading phase only)
        cy.get('textarea', { timeout: 20000 }).should('have.length.greaterThan', 0);
        cy.get('.MuiSkeleton-root').should('not.exist');
        cy.contains('button', 'پیش‌نمایش').should('be.visible');
        cy.contains('button', 'اجرا').should('be.visible');
        cy.contains('label', 'دسته').should('be.visible');

        cy.screenshot('notifications/bulk');
    });
});
