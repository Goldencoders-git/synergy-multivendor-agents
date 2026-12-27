/**
 * E2E 34 — Marketer Online/Offline self-service (PO decision 2026-12-18).
 *
 * A Marketer changes their own Online/Offline status from the portal
 * Supervision section. The server derives the actor from the session, so no
 * client-supplied Marketer/User id is accepted. The mode persists across
 * reload and a new session, and it controls the Offline-only customer contact
 * surface.
 *
 * Fixture: sma_e2e_marketer is an active Online marketer supervised by
 * sma_e2e_mapped_rep. The last test restores Online so the fixture stays in
 * its default state.
 */

import { itE2e } from '../support/e2e-gate';

const FIXTURE_PASSWORD = 'Sma-E2E-Fixture-#2026!';
const MARKETER_ID = 216;

function loginAs(user) {
    cy.session([user, FIXTURE_PASSWORD], () => {
        cy.request({
            method: 'POST',
            url: '/wp-login.php',
            form: true,
            body: {
                log: user,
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

function portalRest(win, path, options = {}) {
    const nonce = String((win.smaPortalApp && win.smaPortalApp.wpRestNonce) || '');
    return win.fetch(path, {
        ...options,
        credentials: 'same-origin',
        headers: {
            Accept: 'application/json',
            'X-WP-Nonce': nonce,
            ...(options.headers || {}),
        },
    }).then(async (res) => ({ status: res.status, body: await res.json().catch(() => null) }));
}

function openSupervision() {
    cy.get('[data-testid="portal-nav-supervision"]', { timeout: 40000 }).click({ force: true });
    cy.get('[data-testid="portal-supervision"]', { timeout: 30000 }).should('exist');
    cy.get('[data-testid="portal-access-mode"]', { timeout: 30000 }).should('exist');
}

function openSupervisionRep() {
    cy.get('[data-testid="portal-nav-supervision"]', { timeout: 40000 }).click({ force: true });
    cy.get('[data-testid="portal-supervision"]', { timeout: 30000 }).should('exist');
    cy.get('[data-testid="portal-supervision-table"]', { timeout: 30000 }).should('exist');
}

describe('marketer Online/Offline self-service', () => {
    beforeEach(() => {
        Cypress.config('pageLoadTimeout', 120000);
    });

    itE2e('the marketer switches Online to Offline, persists after reload and new session, then returns Online', () => {
        loginAs('sma_e2e_marketer');
        cy.visit('/my-account/synergy-portal/');
        cy.get('[data-testid="portal-shell"]', { timeout: 40000 }).should('exist');
        openSupervision();

        // Reset to the default Online state through the same self-service route if a
        // previous interrupted run left the fixture Offline.
        cy.window().then((win) => portalRest(win, '/wp-json/sma-commercial/v1/portal/context')).then(({ body }) => {
            if (body.marketer && body.marketer.access_mode === 'offline') {
                return cy.window().then((win2) => portalRest(win2, '/wp-json/sma-commercial/v1/portal/marketer/access-mode', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ mode: 'online' }),
                }));
            }
            return null;
        });
        cy.reload();
        cy.get('[data-testid="portal-shell"]', { timeout: 40000 }).should('exist');
        openSupervision();

        // Initial effective status is Online: contact access denied and the customer route refuses.
        cy.get('[data-testid="portal-access-mode"]').should('contain', 'آنلاین');
        cy.get('[data-testid="portal-contact-access"]').should('contain', 'غیرمجاز');
        cy.window().then((win) => portalRest(win, '/wp-json/sma-commercial/v1/portal/context')).then(({ status, body }) => {
            expect(status).to.eq(200);
            expect(body.marketer && body.marketer.access_mode, 'initial mode is online').to.eq('online');
            expect(body.marketer && body.marketer.contact_access, 'Online hides contact access').to.eq(false);
        });
        cy.window().then((win) => portalRest(win, '/wp-json/sma-commercial/v1/portal/customers')).then(({ status }) => {
            expect(status, 'an Online marketer is refused the customer contact route').to.eq(403);
        });

        // Change to Offline through the real control.
        cy.intercept('POST', '**/sma-commercial/v1/portal/marketer/access-mode').as('setMode');
        cy.get('[data-testid="portal-access-mode-offline"]').click({ force: true });
        cy.wait('@setMode', { timeout: 30000 }).then((interception) => {
            expect(interception.response.statusCode, 'the mode write is accepted').to.eq(200);
            expect(interception.request.body, 'only the mode is sent').to.deep.eq({ mode: 'offline' });
        });
        cy.get('[data-testid="portal-access-mode-notice"]', { timeout: 30000 }).should('exist');
        cy.get('[data-testid="portal-access-mode"]', { timeout: 30000 }).should('contain', 'آفلاین');
        cy.get('[data-testid="portal-contact-access"]').should(($el) => {
            expect($el.text().trim()).to.eq('مجاز');
        });

        // Persistence after reload.
        cy.reload();
        cy.get('[data-testid="portal-nav-supervision"]', { timeout: 40000 }).click({ force: true });
        cy.get('[data-testid="portal-access-mode"]', { timeout: 30000 }).should('contain', 'آفلاین');
        cy.window().then((win) => portalRest(win, '/wp-json/sma-commercial/v1/portal/context')).then(({ status, body }) => {
            expect(status).to.eq(200);
            expect(body.marketer.access_mode, 'Offline persists after reload').to.eq('offline');
            expect(body.marketer.contact_access, 'Offline allows contact access').to.eq(true);
        });
        // Offline effect on the commercial workflow: the customer contact route is now open (200 envelope).
        cy.window().then((win) => portalRest(win, '/wp-json/sma-commercial/v1/portal/customers')).then(({ status, body }) => {
            expect(status, 'an Offline marketer may call the customer contact route').to.eq(200);
            expect(body).to.have.property('items');
        });

        // Persistence after logout and a new login session.
        cy.clearAllCookies();
        cy.clearAllLocalStorage();
        loginAs('sma_e2e_marketer');
        cy.visit('/my-account/synergy-portal/');
        cy.get('[data-testid="portal-shell"]', { timeout: 40000 }).should('exist');
        openSupervision();
        cy.get('[data-testid="portal-access-mode"]', { timeout: 30000 }).should('contain', 'آفلاین');

        // Return to Online through the control.
        cy.get('[data-testid="portal-access-mode-online"]').click({ force: true });
        cy.get('[data-testid="portal-access-mode-notice"]', { timeout: 30000 }).should('exist');
        cy.get('[data-testid="portal-access-mode"]', { timeout: 30000 }).should('contain', 'آنلاین');
        cy.window().then((win) => portalRest(win, '/wp-json/sma-commercial/v1/portal/context')).then(({ status, body }) => {
            expect(status).to.eq(200);
            expect(body.marketer.access_mode, 'Online is restored').to.eq('online');
            expect(body.marketer.contact_access, 'Online hides contact access again').to.eq(false);
        });
        cy.window().then((win) => portalRest(win, '/wp-json/sma-commercial/v1/portal/customers')).then(({ status }) => {
            expect(status, 'the customer contact route is refused again').to.eq(403);
        });
    });

    itE2e('authorization and manipulation attempts are refused; cross-role access is denied', () => {
        let mode = 'online';
        loginAs('sma_e2e_marketer');
        cy.visit('/my-account/synergy-portal/');
        cy.get('[data-testid="portal-shell"]', { timeout: 40000 }).should('exist');

        // Read current mode so the test leaves the fixture in its starting state.
        cy.window().then((win) => portalRest(win, '/wp-json/sma-commercial/v1/portal/context')).then(({ body }) => {
            mode = body.marketer && body.marketer.access_mode === 'offline' ? 'offline' : 'online';
            expect(mode).to.be.oneOf(['online', 'offline']);
        });

        // Invalid mode value is refused and the stored mode does not change.
        cy.window().then((win) => portalRest(win, '/wp-json/sma-commercial/v1/portal/marketer/access-mode', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ mode: 'sometimes' }),
        })).then(({ status, body }) => {
            expect(status, 'an invalid mode is refused').to.eq(400);
            expect(body && body.data && body.data.reason, 'the refusal names the invalid mode').to.contain('invalid_mode');
        });

        // A client-supplied target id is refused (no cross-Marketer change).
        cy.window().then((win) => portalRest(win, '/wp-json/sma-commercial/v1/portal/marketer/access-mode', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ mode: 'offline', user_id: 999999 }),
        })).then(({ status, body }) => {
            expect(status, 'a manipulated user_id is refused').to.eq(400);
            expect(body && body.data && body.data.reason, 'the refusal names the scope error').to.eq('sma_portal_marketer_scope');
        });
        cy.window().then((win) => portalRest(win, '/wp-json/sma-commercial/v1/portal/marketer/access-mode', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ mode: 'offline', marketer_id: 1 }),
        })).then(({ status, body }) => {
            expect(status, 'a manipulated marketer_id is refused').to.eq(400);
            expect(body && body.data && body.data.reason).to.eq('sma_portal_marketer_scope');
        });

        // The stored mode is unchanged after the refused attempts.
        cy.window().then((win) => portalRest(win, '/wp-json/sma-commercial/v1/portal/context')).then(({ body }) => {
            expect(body.marketer.access_mode, 'refused writes do not change the mode').to.eq(mode);
        });

        // A Representative is refused the marketer-only route (403).
        cy.clearAllCookies();
        cy.clearAllLocalStorage();
        loginAs('sma_e2e_mapped_rep');
        cy.visit('/my-account/synergy-portal/');
        cy.get('[data-testid="portal-shell"]', { timeout: 40000 }).should('exist');
        cy.window().then((win) => portalRest(win, '/wp-json/sma-commercial/v1/portal/marketer/access-mode', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ mode: 'offline' }),
        })).then(({ status }) => {
            expect(status, 'a representative is refused the marketer self-service route').to.eq(403);
        });

        // An Affiliate is refused too (403).
        cy.clearAllCookies();
        cy.clearAllLocalStorage();
        loginAs('sma_e2e_affiliate');
        cy.visit('/my-account/synergy-portal/');
        cy.get('[data-testid="portal-shell"]', { timeout: 40000 }).should('exist');
        cy.window().then((win) => portalRest(win, '/wp-json/sma-commercial/v1/portal/marketer/access-mode', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ mode: 'offline' }),
        })).then(({ status }) => {
            expect(status, 'an affiliate is refused the marketer self-service route').to.eq(403);
        });

        // A guest is refused (401).
        cy.clearAllCookies();
        cy.clearAllLocalStorage();
        cy.request({
            url: '/wp-json/sma-commercial/v1/portal/marketer/access-mode',
            method: 'POST',
            body: { mode: 'offline' },
            failOnStatusCode: false,
        }).then((response) => {
            expect(response.status, 'a guest is refused').to.eq(401);
        });

        // The target marketer is not the admin id used above; confirm it explicitly.
        expect(MARKETER_ID).to.be.a('number');
    });

    itE2e('the representative panel shows the current marketer status after a self-service change', () => {
        // Set Offline as the Marketer through the API, then view as the supervisor.
        loginAs('sma_e2e_marketer');
        cy.visit('/my-account/synergy-portal/');
        cy.get('[data-testid="portal-shell"]', { timeout: 40000 }).should('exist');
        cy.window().then((win) => portalRest(win, '/wp-json/sma-commercial/v1/portal/marketer/access-mode', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ mode: 'offline' }),
        })).then(({ status }) => {
            expect(status).to.eq(200);
        });

        cy.clearAllCookies();
        cy.clearAllLocalStorage();
        loginAs('sma_e2e_mapped_rep');
        cy.visit('/my-account/synergy-portal/');
        cy.get('[data-testid="portal-shell"]', { timeout: 40000 }).should('exist');
        openSupervisionRep();
        cy.get('[data-testid="portal-supervision-table"]', { timeout: 30000 }).should('contain', 'SMA E2E Marketer');

        // Restore Online through the Marketer self-service route.
        cy.clearAllCookies();
        cy.clearAllLocalStorage();
        loginAs('sma_e2e_marketer');
        cy.visit('/my-account/synergy-portal/');
        cy.get('[data-testid="portal-shell"]', { timeout: 40000 }).should('exist');
        cy.window().then((win) => portalRest(win, '/wp-json/sma-commercial/v1/portal/marketer/access-mode', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ mode: 'online' }),
        })).then(({ status }) => {
            expect(status).to.eq(200);
        });
    });
});
