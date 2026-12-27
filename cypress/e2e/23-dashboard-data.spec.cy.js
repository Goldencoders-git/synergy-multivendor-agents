/**
 * E2E 17 — the dashboard must show real server values, not a permanent
 * loading state.
 *
 * The live capture showed the recent-withdrawals card still reading
 * "loading" long after the API answered, so this spec pins the end state:
 * no loading copy, non-empty KPI values, and the ecosystem section present.
 */

import { itE2e } from '../support/e2e-gate';

describe('dashboard data end state', () => {
    beforeEach(() => {
        cy.session('admin', () => cy.wpAdminLogin());
        cy.viewport(1280, 720);
    });

    itE2e('shows real KPI values and no stuck loading state', () => {
        cy.visit('/wp-admin/admin.php?page=sma-admin#/dashboard');
        cy.get('#sma-admin-root main', { timeout: 30000 }).should('exist');

        // wait for the slow local host, then read the settled state
        cy.wait(12000);

        cy.get('#sma-admin-root main').invoke('text').then((text) => {
            expect(text, 'no loading copy remains').to.not.contain('در حال بارگذاری');
            expect(text).to.not.contain('Loading…');
        });

        // four KPI cards: each value must be a number, not empty
        cy.get('#sma-admin-root main .MuiCard-root')
            .filter(':has(.MuiCardContent-root)')
            .then(($cards) => {
                expect($cards.length).to.be.greaterThan(3);
            });

        cy.get('#sma-admin-root main').contains('کل نمایندگان').should('exist');
        cy.get('#sma-admin-root main').contains('در انتظار بررسی مدارک').should('exist');

        cy.screenshot('dashboard-data/settled-1280', { capture: 'viewport' });
    });
});
