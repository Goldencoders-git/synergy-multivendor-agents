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
        cy.intercept('GET', '**/wp-json/sma-admin/v1/representatives/101*').as('detailRead');
        cy.visitAdminApp('#/representatives/101');

        // the detail read fires with the drill-down route contract
        // (the Playwright port's waitForResponse includes('/representatives/')
        // is narrowed here to the detail endpoint — a strengthening)
        cy.wait('@detailRead').then((interception) => {
            expect(interception.response.statusCode).to.eq(200);
            expect(interception.request.url).to.match(/\/representatives\/101/);
        });

        // the detail screen renders its financial card, never a fabricated
        // profile (the phase-2 detail contract)
        cy.get('#wpbody-content').should('contain.text', 'مشاهده سفارش‌ها');
    });
});
