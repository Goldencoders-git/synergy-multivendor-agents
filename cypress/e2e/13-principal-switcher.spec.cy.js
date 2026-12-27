/**
 * Cypress E2E — Principal context switcher against a real WordPress test
 * instance (Phase 8.2; P-05/P-07).
 *
 * Structure implemented, NOT EXECUTED: every case self-skips unless
 * SMA_E2E_BASE_URL is configured (never counted as a pass).
 */

import { itE2e } from '../support/e2e-gate';

describe('principal context switcher (Cypress E2E)', () => {
    beforeEach(() => {
        cy.session('admin', () => cy.wpAdminLogin());
    });

    itE2e('the header offers only a server-authorized context or an explicit claim', () => {
        // Root-cause synchronization: the switcher is rendered from the
        // server answer of GET /principals. Wait for that response first, so
        // the test cannot run ahead of the server-backed state (the earlier
        // flake failed with a fixed 20 s DOM wait while the page and the
        // XHR had already loaded).
        cy.intercept('GET', '**/sma-admin/v1/principals*').as('principals');
        cy.visitAdminApp('#/dashboard');
        cy.wait('@principals', { timeout: 30000 }).then((interception) => {
            expect(interception.response.statusCode, 'GET /principals must succeed').to.eq(200);
            const body = interception.response.body || {};
            const authorized = Array.isArray(body.items) ? body.items.length : 0;
            const claimable = Array.isArray(body.claimable) ? body.claimable.length : 0;
            expect(authorized + claimable, 'the server must offer a context or a claim').to.be.greaterThan(0);
        });
        cy.get('[data-testid="principal-switcher"]', { timeout: 20000 }).should('exist');
        cy.get('[data-testid="principal-switcher"]').then(($switcher) => {
            const hasSelect = $switcher.find('[role="combobox"]').length > 0;
            const hasClaim = $switcher.find('button').length > 0;
            expect(
                hasSelect || hasClaim,
                'the server must offer either an authorized context or an explicit claim'
            ).to.equal(true);
        });
    });

    itE2e('a forged Principal key is rejected server-side (no ambient context)', () => {
        cy.visitAdminApp('#/dashboard');
        cy.window().then((win) => {
            const config = win.smaAdminApp || {};
            return cy
                .request({
                    method: 'POST',
                    url: '/wp-json/sma-admin/v1/principals/context',
                    headers: { 'X-WP-Nonce': config.wpRestNonce || '' },
                    body: { principal: 'provider:dokan:999999999' },
                    failOnStatusCode: false,
                })
                .then((response) => {
                    expect([403, 404]).to.include(response.status);
                });
        });
    });
});
