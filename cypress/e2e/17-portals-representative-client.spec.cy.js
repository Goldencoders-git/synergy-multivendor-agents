/**
 * E2E 17 — Representative and Client portals (Phase 8.2 / 8.4; PD-04/PD-05).
 *
 * Fixtures (tests/live/verification-fixture.php):
 *   sma_e2e_mapped_rep     representative, documents approved, ONE active
 *                          representatives agreement with the Dokan vendor
 *                          below (resolves to provider:dokan:<vendor id>)
 *   sma_e2e_portal_vendor  Dokan vendor (seller) owning that agreement
 *   sma_e2e_portal_rep     representative NOT mapped to a vendor (denial)
 *   sma_e2e_client_a       customer, order #716
 *   sma_e2e_client_b       customer, order #717
 *
 * PD-04 is fixed: the CANONICAL endpoint URLs
 * (`/my-account/synergy-portal/`, `/my-account/synergy-client/`) now enqueue
 * the portal bundle. Both the canonical URL and the trailing-segment URL are
 * asserted so neither behavior can regress; unrelated My Account endpoints
 * must load no portal asset.
 */

import { itE2e } from '../support/e2e-gate';

const FIXTURE_PASSWORD = 'Sma-E2E-Fixture-#2026!';
const MAPPED = { user: 'sma_e2e_mapped_rep' };
const UNMAPPED = { user: 'sma_e2e_portal_rep' };
const CLIENT_A = { user: 'sma_e2e_client_a' };
const CLIENT_B = { user: 'sma_e2e_client_b' };
const VENDOR_STORE = 'SMA E2E Vendor Store';

/**
 * @param {{user: String}} account
 */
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

describe('portals — representative and client', () => {
    itE2e('PD-04: the canonical representative URL loads the bundle and the mapped dashboard', () => {
        loginAs(MAPPED);
        cy.visit('/my-account/synergy-portal/');

        // PD-04: the canonical endpoint now enqueues the portal artifacts.
        cy.get('script[src*="portal-app"]', { timeout: 15000 }).should('exist');
        cy.get('link[href*="portal-app"]').should('exist');

        cy.get('#sma-portal-root', { timeout: 15000 }).should('exist');
        cy.get('.sma-portal', { timeout: 15000 }).should('exist');
        cy.get('.sma-portal').should('have.attr', 'dir', 'rtl');
        cy.contains('h1', 'پورتال سینرجی').should('be.visible');

        // PD-05: the Dokan-mapped representative is NOT denied and sees real,
        // principal-scoped data instead of the fail-closed panel.
        cy.contains('دسترسی شما به این پورتال مجاز نیست.').should('not.exist');
        cy.get('[data-testid="portal-principal"]', { timeout: 20000 }).should('contain', VENDOR_STORE);
        cy.get('[data-testid="portal-role"]').should('contain', 'نماینده');

        cy.get('[data-testid="portal-card-agreements"]', { timeout: 20000 }).should('contain', '1');
        cy.get('[data-testid="portal-card-agreements"]').should('contain', 'فعال: 1');
        cy.get('[data-testid="portal-card-supervision"]').should('exist');

        // Authorized data only: exactly the one active agreement is listed.
        cy.get('[data-testid="portal-nav-agreements"]').click();
        cy.get('[data-testid="portal-agreements-table"]', { timeout: 20000 })
            .find('tbody tr')
            .should('have.length', 1);
        cy.get('[data-testid="portal-agreements-table"]').should('contain', 'نمایندگی');
        cy.get('[data-testid="portal-agreements-table"]').should('contain', 'فعال');

        cy.screenshot('portals/representative-portal-mapped');
    });

    itE2e('PD-04: the trailing-segment representative URL keeps loading the portal', () => {
        loginAs(MAPPED);
        cy.visit('/my-account/synergy-portal/detail/');

        cy.get('#sma-portal-root', { timeout: 15000 }).should('exist');
        cy.get('.sma-portal', { timeout: 15000 }).should('exist');
        cy.get('[data-testid="portal-principal"]', { timeout: 20000 }).should('contain', VENDOR_STORE);
        cy.contains('دسترسی شما به این پورتال مجاز نیست.').should('not.exist');
    });

    itE2e('a representative without a vendor principal stays fail-closed even on the canonical URL', () => {
        loginAs(UNMAPPED);
        cy.visit('/my-account/synergy-portal/');

        cy.get('#sma-portal-root', { timeout: 15000 }).should('exist');
        cy.get('.sma-portal', { timeout: 15000 }).should('exist');
        cy.contains('دسترسی شما به این پورتال مجاز نیست.').should('be.visible');
        cy.get('[data-testid="portal-dashboard"]').should('not.exist');

        cy.screenshot('portals/representative-portal-denied');
    });

    itE2e('an administrator is not a portal actor (audience separation)', () => {
        cy.session('admin', () => cy.wpAdminLogin());
        cy.visit('/my-account/synergy-portal/');

        cy.get('#sma-portal-root').should('not.exist');
        cy.get('script[src*="portal-app"]').should('not.exist');
    });

    itE2e('an anonymous visitor gets the WooCommerce login form and no portal mount', () => {
        cy.clearCookies();
        cy.clearAllLocalStorage();
        cy.clearAllSessionStorage();

        cy.visit('/my-account/synergy-portal/');

        cy.get('#sma-portal-root').should('not.exist');
        cy.get('form.woocommerce-form-login, form.login').should('exist');
    });

    itE2e('PD-04: the canonical client URL loads the bundle and isolates each caller’s own order', () => {
        loginAs(CLIENT_A);
        cy.visit('/my-account/synergy-client/');

        cy.get('script[src*="portal-app"]', { timeout: 15000 }).should('exist');
        cy.get('#sma-client-root', { timeout: 15000 }).should('exist');
        cy.get('.sma-client, #sma-client-root > *').first().should('exist');

        // The fixture assigns one order per client; the ids are read from the
        // real UI (never hardcoded) and each client must see only their own.
        cy.get('[data-testid="client-order-id"]', { timeout: 20000 }).first().then(($cell) => {
            const aOrder = $cell.text().trim();
            expect(aOrder).to.match(/^\d+$/);

            loginAs(CLIENT_B);
            // trailing-segment URL: the existing behavior must stay identical
            cy.visit('/my-account/synergy-client/detail/');
            cy.get('[data-testid="client-order-id"]', { timeout: 20000 }).first().then(($bCell) => {
                const bOrder = $bCell.text().trim();
                expect(bOrder).to.match(/^\d+$/);
                expect(bOrder).to.not.eq(aOrder);
                cy.get('#sma-client-root').should('contain', bOrder);
                cy.get('#sma-client-root').should('not.contain', aOrder);
            });
        });

        cy.screenshot('portals/client-portal');
    });

    itE2e('an unrelated My Account endpoint loads no portal bundle or mount', () => {
        loginAs(CLIENT_A);
        cy.visit('/my-account/orders/');

        cy.get('#sma-portal-root').should('not.exist');
        cy.get('#sma-client-root').should('not.exist');
        cy.get('script[src*="portal-app"]').should('not.exist');
        cy.get('link[href*="portal-app"]').should('not.exist');
    });
});
