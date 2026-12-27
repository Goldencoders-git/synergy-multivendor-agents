/**
 * E2E 25 — Marketer portal (AUD-11).
 *
 * Actor: an online Marketer. Identity comes only from an ACTIVE
 * `sma_marketer_profile` enrollment (no WordPress role is granted to the
 * account). Principal resolution: the supervising Representative's active
 * representatives agreement, cross-checked with the Marketer's own active
 * marketers agreement with the same vendor.
 *
 * Fixture (tests/live/verification-fixture.php):
 *   sma_e2e_marketer   subscriber + active marketer profile, parent =
 *                      sma_e2e_mapped_rep, one active marketers agreement
 *                      with the fixture vendor.
 *
 * The marketer sees the marketer sections only (no `legacy` section) and
 * the marketer role label. No financial transfer exists in the portal.
 */

import { itE2e } from '../support/e2e-gate';

const FIXTURE_PASSWORD = 'Sma-E2E-Fixture-#2026!';
const MARKETER = { user: 'sma_e2e_marketer' };
const VENDOR_STORE = 'SMA E2E Vendor Store';

function loginAs(account) {
    cy.session([account.user, FIXTURE_PASSWORD], () => {
        cy.request({
            method: 'POST',
            url: '/wp-login.php',
            form: true,
            body: {
                log: account.user,
                pwd: FIXTURE_PASSWORD,
                rememberme: 'forever',
                'wp-submit': 'Log In',
                redirect_to: '/my-account/',
                testcookie: '1',
            },
            followRedirect: true,
        });
    });
}

describe('portals — marketer (AUD-11)', () => {
    itE2e('the marketer portal renders the marketer role, principal and sections', () => {
        loginAs(MARKETER);
        cy.visit('/my-account/synergy-portal/');

        cy.get('#sma-portal-root', { timeout: 15000 }).should('exist');
        cy.get('.sma-portal', { timeout: 15000 }).should('have.attr', 'dir', 'rtl');
        cy.contains('دسترسی شما به این پورتال مجاز نیست.').should('not.exist');

        cy.get('[data-testid="portal-principal"]', { timeout: 20000 }).should('contain', VENDOR_STORE);
        cy.get('[data-testid="portal-role"]').should('contain', 'بازاریاب');

        // Marketer sections: orders exists, the representative-only legacy
        // section does not.
        cy.get('[data-testid="portal-nav-orders"]').should('exist');
        cy.get('[data-testid="portal-nav-legacy"]').should('not.exist');
        cy.get('[data-testid="portal-card-orders"]', { timeout: 20000 }).should('exist');

        cy.get('[data-testid="portal-nav-orders"]').click({ force: true });
        cy.get('[data-testid="portal-orders"]', { timeout: 20000 }).should('exist');

        cy.screenshot('portals/marketer-portal');
    });

    itE2e('an anonymous visitor cannot read the marketer portal context', () => {
        cy.clearCookies();
        cy.clearAllLocalStorage();
        cy.clearAllSessionStorage();

        cy.request({
            url: '/wp-json/sma-commercial/v1/portal/context',
            failOnStatusCode: false,
        }).then((response) => {
            expect([401, 403, 404]).to.include(response.status);
        });
    });
});
