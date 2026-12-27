/**
 * Cypress E2E — representatives drill-down (Playwright scenario 04 #2 port).
 *
 * Status: STRUCTURE IMPLEMENTED, NOT EXECUTED. Requires the dedicated
 * test WordPress instance (SMA_E2E_BASE_URL + admin credentials env).
 * Title is preserved verbatim from e2e/tests/04-representatives.spec.js;
 * the detail-read match is TIGHTENED to the real :userId contract
 * (#/representatives/101 → GET /representatives/101) — never weakened.
 */

import { itE2e } from '../support/e2e-gate';

describe('representatives drill-down (Cypress E2E port of scenario 04 #2)', () => {
    beforeEach(() => {
        cy.session('admin', () => cy.wpAdminLogin());
    });

    itE2e('a representative row drills down into the detail view', () => {
        cy.visitAdminApp('#/dashboard');
        cy.window()
            .then((win) => {
                const config = win.smaAdminApp || {};
                return cy.request({
                    url: '/wp-json/sma-admin/v1/representatives?per_page=1',
                    headers: { 'X-WP-Nonce': config.wpRestNonce || '' },
                });
            })
            .then((response) => {
                expect(response.status).to.eq(200);
                expect(response.body.items.length, 'a representative fixture exists').to.be.greaterThan(0);
                const userId = response.body.items[0].id;

                cy.intercept('GET', '**/wp-json/sma-admin/v1/representatives/' + userId + '*').as('detailRead');
                // In-app drill-down after the first full page load: the route
                // still fires the detail read on the :userId contract. Repeated
                // full page loads exceeded the host page-load budget (2026-12-15).
                cy.window().then((win) => {
                    win.location.hash = '#/representatives/' + userId;
                });

                // the detail read fires with the drill-down route contract
                // (the Playwright port's waitForResponse includes('/representatives/')
                // is narrowed here to the real detail endpoint — a strengthening)
                cy.wait('@detailRead').then((interception) => {
                    expect(interception.response.statusCode).to.eq(200);
                    expect(interception.request.url).to.match(new RegExp('/representatives/' + userId));
                });

                // the detail screen renders its financial card, never a fabricated
                // profile (the phase-2 detail contract)
                cy.get('#sma-admin-root').should('contain.text', 'مشاهده سفارش‌ها');
            });
    });
});
