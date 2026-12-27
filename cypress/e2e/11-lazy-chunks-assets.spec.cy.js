/**
 * Cypress E2E — lazy chunks & static assets (Playwright scenario 11 port).
 *
 * Status: STRUCTURE IMPLEMENTED, NOT EXECUTED. Requires the dedicated
 * test WordPress instance (SMA_E2E_BASE_URL + admin credentials env).
 * Title preserved verbatim from e2e/tests/11-lazy-chunks-assets.spec.js:
 * every top-level screen lives in a lazy chunk requested only when its
 * route mounts; main bundle + per-feature chunks are all 200.
 */

import { itE2e } from '../support/e2e-gate';

describe('lazy chunks & static assets (Cypress E2E port of scenario 11)', () => {
    itE2e('route navigation loads the per-feature chunks over the plugin asset path', () => {
        cy.session('admin', () => cy.wpAdminLogin());

        // collect every admin-app JS asset response across the walk
        const chunks = [];
        cy.intercept({ method: 'GET', url: /admin-app[^?]*\.js(\?.*)?$/ }, (req) => {
            req.reply((res) => {
                chunks.push({ url: res.url, status: res.statusCode });
                res.send();
            });
        }).as('chunks');

        cy.visitAdminApp('#/dashboard');
        // In-app hash navigation after one full page load: each route still
        // mounts lazily and requests its feature chunk. Repeated full page
        // loads exceeded the host page-load budget (2026-12-15).
        ['/representatives', '/products', '/reports'].forEach((route) => {
            cy.window().then((win) => {
                win.location.hash = '#' + route;
            });
            cy.hash().should('eq', '#' + route);
        });

        // main bundle + per-feature lazy chunks: every one is a 200, and at
        // least two DISTINCT bundles prove code splitting took effect
        cy.wrap(null, { log: false, timeout: 10000 }).should(() => {
            expect(chunks.length, 'chunk responses collected').to.be.greaterThan(0);
            expect(
                chunks.filter((chunk) => chunk.status !== 200),
                'every chunk is a 200'
            ).to.deep.equal([]);
            expect(new Set(chunks.map((chunk) => chunk.url)).size, 'distinct bundles').to.be.greaterThan(1);
        });
    });
});
