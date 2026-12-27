/**
 * Cypress E2E — admin authentication and access control.
 *
 * Status: STRUCTURE IMPLEMENTED, NOT EXECUTED. Requires the dedicated
 * test WordPress instance (SMA_E2E_BASE_URL + admin credentials env).
 * Mirrors Playwright specs 01/02/09 from Phase 3 with the same contracts.
 */

import { itE2e } from '../support/e2e-gate';

describe('admin authentication & access control (Cypress E2E)', () => {
    itE2e('the plugin admin page requires a logged-in session (anonymous is redirected)', () => {
        cy.clearCookies();
        cy.request({
            url: '/wp-admin/admin.php?page=sma-admin',
            followRedirect: false,
            failOnStatusCode: false,
        }).then((response) => {
            expect(response.status).to.eq(302);
            expect(response.headers.location).to.include('wp-login.php');
        });
    });

    itE2e('a logged-in admin opens the app shell with no fatal errors', () => {
        cy.session('admin', () => cy.wpAdminLogin());
        cy.visitAdminApp();
        cy.get('body').should(($body) => {
            const text = $body.text();
            expect(text).to.not.include('Fatal error');
            expect(text).to.not.include('Parse error');
        });
        // the React app root mounts (the WP page hosts #sma-admin-root; the
        // legacy `.wrap` selector is not part of this app's contract)
        cy.get('#sma-admin-root').should('exist');
        cy.get('#sma-admin-root').find('[role="navigation"]').should('exist');
    });

    itE2e('the dashboard screen loads its widgets over the plugin asset path', () => {
        cy.session('admin', () => cy.wpAdminLogin());
        cy.visitAdminApp();
        // real RTK reads through the WP REST transport (no mocks here)
        cy.contains('پیشخوان').should('be.visible');
        cy.get('[role="grid"], [class*=grid], [class*=card]').should('exist');
    });

    itE2e('a 401 API response surfaces the re-login guidance instead of fake retry loops', () => {
        cy.session('admin', () => cy.wpAdminLogin());
        // expire the REST nonce server-side is not fixture-safe; assert the
        // documented 401 UI contract by intercepting the transport once
        // (only to inject the documented status, not to fake content)
        cy.intercept('GET', '**/wp-json/sma-admin/v1/**', { statusCode: 401 });
        cy.visitAdminApp();
        cy.contains('نشست شما منقضی شده است').should('be.visible');
    });
});
