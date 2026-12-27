/**
 * Vendor notification inbox — LIVE WordPress with Dokan active (P9-PO-23).
 *
 * Exercises the real browser session + real REST stack + real Dokan adapter.
 * The signed-in test administrator has Dokan store metadata, so the adapter
 * resolves a real vendor id from Dokan's own APIs and the controller proves
 * the Principal-scoped inbox (`surface=dokan`). Nothing is stubbed.
 *
 * Authorization is asserted server-side: anonymous is refused, the resolved
 * vendor reads only the vendor audience, and an invented notification id is
 * a 404 rather than another Principal's row.
 */

import { itE2e } from '../support/e2e-gate';

const VENDOR_INBOX = '/wp-json/sma-commercial/v1/vendor/notifications';
const VENDOR_PREFS = VENDOR_INBOX + '/preferences';

function restNonce() {
    return cy.window().then((win) => {
        const nonce = win.smaAdminApp && win.smaAdminApp.wpRestNonce;
        expect(nonce, 'smaAdminApp.wpRestNonce').to.be.a('string').and.not.be.empty;
        return nonce;
    });
}

describe('vendor notification inbox — Dokan active (live)', () => {
    itE2e('an anonymous request is refused with 401 (no ambient vendor identity)', () => {
        cy.clearCookies();
        cy.request({
            method: 'GET',
            url: VENDOR_INBOX,
            failOnStatusCode: false,
        }).then((response) => {
            expect(response.status).to.eq(401);
            expect(response.body.code).to.eq('sma_portal_forbidden');
        });
    });

    itE2e('a Dokan-resolved vendor reads only its own vendor-scoped inbox', () => {
        cy.wpAdminLogin();
        cy.visitAdminApp();
        restNonce().then((nonce) => {
            cy.request({
                method: 'GET',
                url: VENDOR_INBOX,
                headers: { 'X-WP-Nonce': nonce },
            }).then((response) => {
                expect(response.status).to.eq(200);
                // The real Dokan adapter selected the Dokan surface.
                expect(response.body.surface).to.eq('dokan');
                expect(response.body.status).to.eq('available');
                expect(response.body.audiences).to.deep.eq(['vendor']);
                expect(response.body.page).to.eq(1);
                expect(response.body.per_page).to.eq(50);
                expect(response.body.total).to.eq(response.body.items.length);
                // Every returned row is a vendor audience row (never another
                // Principal's or another audience's content).
                (response.body.items || []).forEach((item) => {
                    expect(item.recipient.audience).to.eq('vendor');
                });
            });
        });
    });

    itE2e('an invented notification id cannot be marked read (object-level 404)', () => {
        cy.wpAdminLogin();
        cy.visitAdminApp();
        restNonce().then((nonce) => {
            cy.request({
                method: 'POST',
                url: VENDOR_INBOX + '/999999999/read',
                headers: { 'X-WP-Nonce': nonce },
                failOnStatusCode: false,
            }).then((response) => {
                expect(response.status).to.eq(404);
                expect(response.body.code).to.eq('sma_portal_forbidden');
            });
        });
    });

    itE2e('vendor preferences expose only the caller layer and the Dokan surface', () => {
        cy.wpAdminLogin();
        cy.visitAdminApp();
        restNonce().then((nonce) => {
            cy.request({
                method: 'GET',
                url: VENDOR_PREFS,
                headers: { 'X-WP-Nonce': nonce },
            }).then((response) => {
                expect(response.status).to.eq(200);
                expect(response.body.surface).to.eq('dokan');
                expect(response.body).to.have.property('preferences').that.is.an('array');
                expect(response.body.channels).to.have.property('in_app');
                expect(response.body.channels).to.have.property('email');
            });
        });
    });

    itE2e('a Principal-scoped vendor read is stable across a full page reload', () => {
        cy.wpAdminLogin();
        cy.visitAdminApp();
        restNonce().then((nonce) => {
            cy.request({
                method: 'GET',
                url: VENDOR_INBOX,
                headers: { 'X-WP-Nonce': nonce },
            }).then((first) => {
                cy.reload();
                cy.window().then((win) => {
                    const refreshed = win.smaAdminApp && win.smaAdminApp.wpRestNonce;
                    expect(refreshed, 'reloaded REST nonce').to.be.a('string').and.not.be.empty;
                    cy.request({
                        method: 'GET',
                        url: VENDOR_INBOX,
                        headers: { 'X-WP-Nonce': refreshed },
                    }).then((second) => {
                        expect(second.status).to.eq(200);
                        expect(second.body.surface).to.eq(first.body.surface);
                        expect(second.body.total).to.eq(first.body.total);
                    });
                });
            });
        });
    });
});
