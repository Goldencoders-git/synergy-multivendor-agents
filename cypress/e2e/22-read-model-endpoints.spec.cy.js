/**
 * E2E 16 — live contract check for the new READ-ONLY administration routes.
 *
 * Runs against the real WordPress host with the real administrator session:
 *  - GET /sma-admin/v1/ecosystem/audit answers with the read model;
 *  - the response states which event families are covered;
 *  - GET /representatives?verification=unsubmitted is accepted;
 *  - an anonymous caller is refused (401), never served data.
 */

import { itE2e } from '../support/e2e-gate';

describe('new read-only endpoints (live)', () => {
    /**
     * WordPress cookie authentication needs the REST nonce the application
     * already publishes in its runtime config; a bare cy.request carries the
     * cookie but no nonce and is correctly refused (401).
     */
    const restNonce = () => {
        cy.visit('/wp-admin/admin.php?page=sma-admin');
        cy.window().its('smaAdminApp.wpRestNonce').then((nonce) => {
            expect(nonce, 'runtime REST nonce').to.be.a('string').and.not.be.empty;
            cy.wrap(nonce);
        });
    };

    itE2e('the audit read model answers an authorized administrator', () => {
        cy.session('admin', () => cy.wpAdminLogin());

        restNonce();
        cy.window().its('smaAdminApp.wpRestNonce').then((nonce) => cy.request({
            url: '/wp-json/sma-admin/v1/ecosystem/audit?per_page=5',
            headers: { 'X-WP-Nonce': nonce },
        })).then((response) => {
            expect(response.status).to.eq(200);
            expect(response.body).to.have.property('items');
            expect(response.body).to.have.property('total');
            expect(response.body.store).to.eq('available');
            expect(response.body.coverage.principal_access).to.eq(true);
            // OD-L8/OD-L13: the administration event store now records
            // settlement, financial, module and withdraw-edit actions.
            expect(response.body.coverage.settlement).to.eq(true);
            expect(response.body.coverage.financial).to.eq(true);
            expect(response.body.coverage.modules).to.eq(true);
            expect(response.body.items).to.be.an('array');
        });
    });

    itE2e('the not-submitted verification view is accepted by the server', () => {
        cy.session('admin', () => cy.wpAdminLogin());

        restNonce();
        cy.window().its('smaAdminApp.wpRestNonce').then((nonce) => cy.request({
            url: '/wp-json/sma-admin/v1/representatives?verification=unsubmitted&per_page=5',
            headers: { 'X-WP-Nonce': nonce },
        })).then((response) => {
            expect(response.status).to.eq(200);
            expect(response.body.items).to.be.an('array');
            (response.body.items || []).forEach((row) => {
                expect(row.personal_verify_status).to.eq('');
                expect(row.address_verify_status).to.eq('');
            });
        });
    });

    itE2e('an unsupported verification value is refused, not silently ignored', () => {
        cy.session('admin', () => cy.wpAdminLogin());

        restNonce();
        cy.window().its('smaAdminApp.wpRestNonce').then((nonce) => cy.request({
            url: '/wp-json/sma-admin/v1/representatives?verification=bogus',
            headers: { 'X-WP-Nonce': nonce },
            failOnStatusCode: false,
        })).then((response) => {
            expect(response.status).to.be.oneOf([400, 403]);
        });
    });

    itE2e('an anonymous caller is refused with 401', () => {
        cy.clearCookies();
        cy.request({
            url: '/wp-json/sma-admin/v1/ecosystem/audit',
            failOnStatusCode: false,
        }).then((response) => {
            expect(response.status).to.eq(401);
            expect(response.body.code).to.eq('sma_admin_rest_forbidden');
        });
    });
});
