/**
 * E2E 36 — Marketer lifecycle administration (Phase 9 acceptance readiness).
 *
 * The Site Administrator changes an existing Marketer's enrollment status on
 * the real Marketers screen. The change persists, removes the Marketer's
 * effective portal access immediately (server-resolved identity requires an
 * ACTIVE enrollment), and restoring Active restores the portal. Unauthorized
 * roles cannot change the status through the admin REST route.
 *
 * Fixture: sma_e2e_marketer (id 216), active, supervised by
 * sma_e2e_mapped_rep. The spec restores Active before and after.
 */

import { itE2e } from '../support/e2e-gate';

const FIXTURE_PASSWORD = 'Sma-E2E-Fixture-#2026!';
const MARKETER_ID = 216;
const MARKETER_NAME = 'SMA E2E Marketer';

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

function adminFetch(win, path, options = {}) {
    const nonce = String((win.smaAdminApp && win.smaAdminApp.wpRestNonce) || '');
    return win.fetch(path, {
        ...options,
        headers: {
            'Content-Type': 'application/json',
            'X-WP-Nonce': nonce,
            ...(options.headers || {}),
        },
    }).then(async (res) => ({ status: res.status, body: await res.json().catch(() => null) }));
}

function portalFetch(win, path, options = {}) {
    const nonce = String((win.smaPortalApp && win.smaPortalApp.wpRestNonce) || '');
    return win.fetch(path, {
        ...options,
        credentials: 'same-origin',
        headers: {
            Accept: 'application/json',
            'Content-Type': 'application/json',
            'X-WP-Nonce': nonce,
            ...(options.headers || {}),
        },
    }).then(async (res) => ({ status: res.status, body: await res.json().catch(() => null) }));
}

function selectStatus(next) {
    cy.contains('[role="row"]', MARKETER_NAME, { timeout: 30000 }).should('be.visible');
    cy.contains('[role="row"]', MARKETER_NAME).within(() => {
        cy.get('[role="combobox"]').click({ force: true });
    });
    cy.get('li[data-value="' + next + '"]', { timeout: 10000 }).click({ force: true });
}

function logOut() {
    cy.clearAllCookies();
    cy.clearAllLocalStorage();
    cy.clearAllSessionStorage();
}

describe('marketer lifecycle — administrator status control', () => {
    beforeEach(() => {
        Cypress.config('pageLoadTimeout', 240000);
    });

    afterEach(() => {
        // Keep the fixture in its default Active state even after a failure.
        logOut();
        cy.session('admin', () => cy.wpAdminLogin());
        cy.visitAdminApp('#/marketers');
        cy.window().then((win) =>
            adminFetch(win, '/wp-json/sma-admin/v1/ecosystem/marketers/' + MARKETER_ID + '/status', {
                method: 'POST',
                body: JSON.stringify({ status: 'active' }),
            })
        );
    });

    itE2e('the administrator suspends a Marketer from the UI, access is removed, and Active restores it', () => {
        logOut();
        cy.session('admin', () => cy.wpAdminLogin());
        cy.visitAdminApp('#/marketers');
        cy.window().then((win) =>
            adminFetch(win, '/wp-json/sma-admin/v1/ecosystem/marketers/' + MARKETER_ID + '/status', {
                method: 'POST',
                body: JSON.stringify({ status: 'active' }),
            })
        ).then(({ status, body }) => {
            expect(status, 'fixture reset accepted').to.eq(200);
            if (body && body.changed === true) {
                cy.reload();
            }
        });
        cy.intercept('POST', '**/sma-admin/v1/ecosystem/marketers/' + MARKETER_ID + '/status').as('statusWrite');
        cy.intercept('GET', '**/sma-admin/v1/ecosystem/marketers*').as('marketersRead');
        cy.contains('[role="row"]', MARKETER_NAME, { timeout: 30000 }).should('be.visible');

        // Change Active -> Suspended through the real UI control.
        selectStatus('suspended');
        cy.wait('@statusWrite', { timeout: 30000 }).then((interception) => {
            expect(interception.response.statusCode, 'status write accepted').to.eq(200);
            expect(interception.response.body.status).to.eq('suspended');
        });

        // Persisted on the server after a fresh read.
        cy.window().then((win) =>
            adminFetch(win, '/wp-json/sma-admin/v1/ecosystem/marketers?search=SMA%20E2E%20Marketer')
        ).then(({ status, body }) => {
            expect(status).to.eq(200);
            const row = (body.items || []).find((item) => Number(item.user_id) === MARKETER_ID);
            expect(row, 'fixture row present').to.be.an('object');
            expect(row.status, 'suspended status persisted').to.eq('suspended');
        });

        // The suspended Marketer loses effective portal access (server-side).
        logOut();
        loginAs('sma_e2e_marketer');
        cy.visit('/my-account/synergy-portal/');
        // A suspended Marketer has no resolved portal identity, so the portal
        // bundle does not mount at all (the store's own account page shows).
        cy.get('#sma-portal-root', { timeout: 30000 }).should('not.exist');
        cy.get('[data-testid="portal-dashboard"]').should('not.exist');
        cy.window().then((win) =>
            win.fetch('/wp-admin/admin-ajax.php?action=rest-nonce', { credentials: 'same-origin' })
                .then((res) => res.text())
                .then((nonce) => portalFetch(win, '/wp-json/sma-commercial/v1/portal/context', {
                    headers: { 'X-WP-Nonce': String(nonce || '').trim() },
                }))
        ).then(({ status }) => {
            expect(status, 'suspended Marketer portal context refused').to.eq(403);
        });

        // Restore Active through the UI; the portal works again.
        logOut();
        cy.session('admin', () => cy.wpAdminLogin());
        cy.visitAdminApp('#/marketers');
        cy.intercept('POST', '**/sma-admin/v1/ecosystem/marketers/' + MARKETER_ID + '/status').as('restoreWrite');
        selectStatus('active');
        cy.wait('@restoreWrite', { timeout: 30000 }).its('response.statusCode').should('eq', 200);

        logOut();
        cy.session(['restored-marketer', FIXTURE_PASSWORD], () => {
            cy.request({
                method: 'POST',
                url: '/wp-login.php',
                form: true,
                body: {
                    log: 'sma_e2e_marketer',
                    pwd: FIXTURE_PASSWORD,
                    rememberme: 'forever',
                    'wp-submit': 'Log In',
                    redirect_to: '/my-account/',
                    testcookie: '1',
                },
                followRedirect: true,
            });
        });
        cy.visit('/my-account/synergy-portal/');
        cy.get('[data-testid="portal-shell"]', { timeout: 40000 }).should('exist');
        cy.get('[data-testid="portal-role"]', { timeout: 20000 }).should('contain', 'بازاریاب');
        cy.window().then((win) => portalFetch(win, '/wp-json/sma-commercial/v1/portal/context')).then(({ status, body }) => {
            expect(status).to.eq(200);
            expect(body.role).to.eq('marketer');
            expect(body.marketer && body.marketer.access_mode).to.eq('online');
        });
    });

    itE2e('non-administrators cannot change a Marketer enrollment status through the admin route', () => {
        // Marketer (portal actor) is refused.
        logOut();
        loginAs('sma_e2e_marketer');
        cy.visit('/my-account/synergy-portal/');
        cy.get('[data-testid="portal-shell"]', { timeout: 40000 }).should('exist');
        cy.window().then((win) =>
            portalFetch(win, '/wp-json/sma-admin/v1/ecosystem/marketers/' + MARKETER_ID + '/status', {
                method: 'POST',
                body: JSON.stringify({ status: 'suspended' }),
            })
        ).then(({ status }) => {
            expect(status, 'Marketer refused the admin enrollment route').to.eq(403);
        });

        // Representative (portal actor) is refused.
        logOut();
        loginAs('sma_e2e_mapped_rep');
        cy.visit('/my-account/synergy-portal/');
        cy.get('[data-testid="portal-shell"]', { timeout: 40000 }).should('exist');
        cy.window().then((win) =>
            portalFetch(win, '/wp-json/sma-admin/v1/ecosystem/marketers/' + MARKETER_ID + '/status', {
                method: 'POST',
                body: JSON.stringify({ status: 'suspended' }),
            })
        ).then(({ status }) => {
            expect(status, 'Representative refused the admin enrollment route').to.eq(403);
        });

        // Guest is refused.
        logOut();
        cy.request({
            method: 'POST',
            url: '/wp-json/sma-admin/v1/ecosystem/marketers/' + MARKETER_ID + '/status',
            body: { status: 'suspended' },
            failOnStatusCode: false,
        }).then((response) => {
            expect(response.status, 'guest refused the admin enrollment route').to.eq(401);
        });

        // An administrator cannot write an unknown status (server validation).
        cy.session('admin', () => cy.wpAdminLogin());
        cy.visitAdminApp('#/marketers');
        cy.window().then((win) =>
            adminFetch(win, '/wp-json/sma-admin/v1/ecosystem/marketers/' + MARKETER_ID + '/status', {
                method: 'POST',
                body: JSON.stringify({ status: 'bogus' }),
            })
        ).then(({ status }) => {
            expect(status, 'unknown enrollment status refused').to.eq(400);
        });

        // None of the refused attempts changed the stored status.
        cy.window().then((win) =>
            adminFetch(win, '/wp-json/sma-admin/v1/ecosystem/marketers?search=SMA%20E2E%20Marketer')
        ).then(({ body }) => {
            const row = (body.items || []).find((item) => Number(item.user_id) === MARKETER_ID);
            expect(row && row.status, 'status stayed active').to.eq('active');
        });
    });
});
