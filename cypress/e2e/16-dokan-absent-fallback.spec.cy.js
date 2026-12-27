/**
 * Dokan-absent configuration (WooCommerce only).
 *
 * GATED: runs only when SMA_DOKAN_STATE=absent, which is set during the
 * audited deactivation window. In every other run each test self-skips with
 * an explicit reason (never counted as a pass).
 *
 * Proves the fallback contract while Dokan is inactive:
 *   - the admin app still boots and its dashboard renders (no fatal/missing
 *     Dokan function);
 *   - the vendor inbox falls back to the Synergy surface and still refuses
 *     callers without a vendor identity;
 *   - the portal host renders nothing for a caller with no portal identity.
 */

import { SKIP_REASON } from '../support/e2e-gate';

const DOKAN_STATE = Cypress.expose('smaDokanState');
const IS_ABSENT = DOKAN_STATE === 'absent';
const GATE_REASON =
    'DOKAN-ABSENT NOT EXECUTED: set SMA_DOKAN_STATE=absent during the audited Dokan deactivation window. ' +
    'When Dokan is active this configuration cannot be observed. ' +
    SKIP_REASON;

/**
 * @param {String}   name
 * @param {Function} body
 */
function itAbsent(name, body) {
    if (IS_ABSENT) {
        it(name, body);
    } else {
        it.skip(name, GATE_REASON);
    }
}

const VENDOR_INBOX = '/wp-json/sma-commercial/v1/vendor/notifications';

function restNonce() {
    return cy.window().then((win) => {
        const nonce = win.smaAdminApp && win.smaAdminApp.wpRestNonce;
        expect(nonce, 'smaAdminApp.wpRestNonce').to.be.a('string').and.not.be.empty;
        return nonce;
    });
}

describe('Dokan absent — WooCommerce-only fallback (live)', () => {
    itAbsent('the admin app boots and the dashboard renders without Dokan', () => {
        cy.wpAdminLogin();
        cy.visitAdminApp();
        cy.get('#sma-admin-root', { timeout: 30000 }).should('exist');
        // The dashboard route resolves and paints its shell; no fatal notice
        // replaces the app.
        cy.contains('پیشخوان', { timeout: 30000 }).should('be.visible');
        cy.get('body').should('not.contain', 'Fatal error');
        cy.get('body').should('not.contain', 'Call to undefined function');
    });

    itAbsent('the plugin namespace is registered while Dokan functions are absent', () => {
        cy.request({ method: 'GET', url: '/wp-json/' }).then((response) => {
            expect(response.status).to.eq(200);
            expect(response.body.namespaces).to.include('sma-commercial/v1');
            expect(response.body.namespaces).to.include('sma-admin/v1');
        });
    });

    itAbsent('the vendor inbox refuses a caller with no vendor identity (403, no_identity)', () => {
        cy.wpAdminLogin();
        cy.visitAdminApp();
        restNonce().then((nonce) => {
            cy.request({
                method: 'GET',
                url: VENDOR_INBOX,
                headers: { 'X-WP-Nonce': nonce },
                failOnStatusCode: false,
            }).then((response) => {
                expect(response.status).to.eq(403);
                expect(response.body.code).to.eq('sma_portal_forbidden');
                expect(response.body.data.reason).to.eq('no_identity');
            });
        });
    });

    itAbsent('the Synergy portal host renders no mount node for a non-participant', () => {
        cy.wpAdminLogin();
        cy.visit('/my-account/synergy-portal/');
        cy.get('body').should('not.contain', 'Fatal error');
        cy.get('body').should('not.contain', 'Call to undefined function');
        cy.get('#sma-portal-root').should('not.exist');
    });
});
