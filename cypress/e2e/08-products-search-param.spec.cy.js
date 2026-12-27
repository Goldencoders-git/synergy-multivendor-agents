/**
 * Cypress E2E — products search parameter propagation (Playwright
 * scenario 08 #2 port).
 *
 * Status: STRUCTURE IMPLEMENTED, NOT EXECUTED. Requires the dedicated
 * test WordPress instance (SMA_E2E_BASE_URL + admin credentials env).
 * Title preserved verbatim from e2e/tests/08-products.spec.js.
 */

import { itE2e } from '../support/e2e-gate';

describe('products search param (Cypress E2E port of scenario 08 #2)', () => {
    beforeEach(() => {
        cy.session('admin', () => cy.wpAdminLogin());
    });

    itE2e('the search field propagates the search param to the products endpoint', () => {
        cy.intercept('GET', '**/wp-json/sma-admin/v1/products*').as('productsRead');
        cy.visitAdminApp('#/products');

        // catalogue is up before the search interaction
        cy.wait('@productsRead').its('response.statusCode').should('eq', 200);

        // Register the filtered-read route BEFORE typing so the debounced
        // request cannot race the intercept registration.
        cy.intercept('GET', /\/wp-json\/sma-admin\/v1\/products?\?.*search=/).as('searchedRead');

        // the MUI TextField labeled جستجو drives the server-side filter
        cy.contains('label', 'جستجو')
            .closest('.MuiFormControl-root')
            .find('input')
            .type('P09');

        // the typed filter reaches the wire as the search param
        cy.wait('@searchedRead').then((interception) => {
            expect(interception.response.statusCode).to.eq(200);
            expect(interception.request.url).to.include('search=');
        });
    });
});
