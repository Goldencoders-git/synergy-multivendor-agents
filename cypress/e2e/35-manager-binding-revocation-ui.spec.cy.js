/**
 * E2E 35 — Business Manager binding and revocation through the admin UI.
 *
 * The Site Administrator uses the Businesses screen Managers card to bind a
 * non-administrator subscriber (sma_e2e_client_b, user 215) to the site
 * Principal (single_vendor:site:1). The user then resolves as Principal in the
 * portal. The administrator revokes the binding through the same card; the
 * user's existing/fresh session loses Principal access. The test leaves no
 * binding behind (the client fixture returns to its normal client identity).
 *
 * The admin UI lists the Principals available to the administrator, which on
 * this site is the site Principal. The provider principal binding used by
 * specs 27/29 is seeded by the fixture and is not selectable here.
 */

import { itE2e } from '../support/e2e-gate';

const FIXTURE_PASSWORD = 'Sma-E2E-Fixture-#2026!';
const PRINCIPAL_KEY = 'single_vendor:site:1';
const BOUND_USER_ID = 215;
const BOUND_USER = 'sma_e2e_client_b';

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

function adminCall(win, path, options = {}) {
    const settings = win.smaAdminApp || {};
    const restRoot = String(settings.restRoot || '/wp-json/sma-admin/v1').replace(/\/$/, '');
    const nonce = String(settings.wpRestNonce || '');
    return win.fetch(restRoot + path, {
        ...options,
        headers: {
            Accept: 'application/json',
            'Content-Type': 'application/json',
            'X-WP-Nonce': nonce,
            ...(options.headers || {}),
        },
    }).then(async (res) => ({ status: res.status, body: await res.json().catch(() => null) }));
}

function selectManagersPrincipal() {
    cy.get('[data-testid="manager-principal"]', { timeout: 60000 }).should('exist');
    cy.get('[role="combobox"]', { timeout: 40000 }).filter(':visible').first().click({ force: true });
    cy.get('li[data-value="' + PRINCIPAL_KEY + '"]', { timeout: 20000 }).click({ force: true });
}

describe('business manager binding and revocation — real admin UI', () => {
    beforeEach(() => {
        Cypress.config('pageLoadTimeout', 120000);
    });

    itE2e('the administrator binds and revokes a manager through the Managers card; the manager session reflects both changes', () => {
        // 0. Clean start: any leftover binding for this user is revoked through the admin REST contract.
        cy.session('admin', () => cy.wpAdminLogin());
        cy.visitAdminApp('#/dashboard');
        cy.window().then((win) => adminCall(win, '/principals/managers/revoke', {
            method: 'POST',
            body: JSON.stringify({ principal: PRINCIPAL_KEY, user_id: BOUND_USER_ID }),
        }));
        cy.clearAllCookies();
        cy.clearAllLocalStorage();

        // 1. Administrator opens Businesses and selects the site principal.
        cy.session('admin', () => cy.wpAdminLogin());
        cy.visitAdminApp('#/principals');
        selectManagersPrincipal();
        cy.get('[data-testid="manager-principal"]').should('exist');

        // 2. Bind the subscriber through the Managers card form.
        cy.get('[data-testid="manager-user-id"]', { timeout: 30000 }).clear({ force: true }).type(String(BOUND_USER_ID), { force: true });
        cy.intercept('POST', '**/sma-admin/v1/principals/managers').as('assign');
        cy.get('[data-testid="manager-assign"]').click({ force: true });
        cy.wait('@assign', { timeout: 60000 }).then((interception) => {
            expect(interception.response.statusCode, 'the bind is accepted').to.eq(200);
            expect(interception.request.body.principal).to.eq(PRINCIPAL_KEY);
            expect(Number(interception.request.body.user_id)).to.eq(BOUND_USER_ID);
        });
        cy.contains('#' + BOUND_USER_ID, { timeout: 30000 }).should('exist');

        // 3. The bound user resolves as Principal in the portal.
        cy.clearAllCookies();
        cy.clearAllLocalStorage();
        loginAs(BOUND_USER);
        cy.visit('/my-account/synergy-portal/');
        cy.get('[data-testid="portal-shell"]', { timeout: 40000 }).should('exist');
        cy.window().then((win) => portalRest(win, '/wp-json/sma-commercial/v1/portal/context')).then(({ status, body }) => {
            expect(status, 'the bound user gets a portal context').to.eq(200);
            expect(body.role, 'the bound user resolves as principal').to.eq('principal');
        });

        // 4. Revoke through the real row button.
        cy.clearAllCookies();
        cy.clearAllLocalStorage();
        cy.session('admin', () => cy.wpAdminLogin());
        cy.visitAdminApp('#/principals');
        selectManagersPrincipal();
        cy.contains('#' + BOUND_USER_ID, { timeout: 40000 }).should('exist');
        cy.intercept('POST', '**/sma-admin/v1/principals/managers/revoke').as('revoke');
        cy.contains('#' + BOUND_USER_ID).parent().find('button').first().click({ force: true });
        cy.wait('@revoke', { timeout: 60000 }).then((interception) => {
            expect(interception.response.statusCode, 'the revoke is accepted').to.eq(200);
            expect(interception.request.body.principal).to.eq(PRINCIPAL_KEY);
            expect(Number(interception.request.body.user_id), 'the revoked manager id is sent').to.eq(BOUND_USER_ID);
        });
        cy.contains('#' + BOUND_USER_ID, { timeout: 30000 }).should('not.exist');

        // 5. Server list no longer carries the binding.
        cy.window().then((win) => adminCall(win, '/principals/managers?principal=' + encodeURIComponent(PRINCIPAL_KEY))).then(({ status, body }) => {
            expect(status, 'the admin managers read succeeds').to.eq(200);
            const ids = (body.items || []).map((row) => Number(row.user_id || row.id));
            expect(ids, 'the revoked binding is gone from the server list').to.not.include(BOUND_USER_ID);
        });

        // 6. The user's session can no longer use Principal access after the
        // revocation (the server re-resolves the binding on every request).
        cy.clearAllCookies();
        cy.clearAllLocalStorage();
        // Restore the same user's authenticated browser session without clearing the session cache entry:
        loginAs(BOUND_USER);
        cy.visit('/my-account/synergy-portal/');
        cy.get('body', { timeout: 40000 }).should('be.visible');
        cy.window().then((win) => portalRest(win, '/wp-json/sma-commercial/v1/portal/context')).then(({ status, body }) => {
            if (status === 200) {
                expect(body.role, 'the revoked manager is no longer resolved as principal').to.not.eq('principal');
            } else {
                expect([401, 403], 'or the portal refuses the context').to.include(status);
            }
        });
        cy.window().then((win) => portalRest(win, '/wp-json/sma-commercial/v1/portal/principal/overview')).then(({ status }) => {
            expect([401, 403], 'principal overview is refused after revocation').to.include(status);
        });
    });

    itE2e('unauthorized actors cannot bind or revoke managers through the admin REST contract', () => {
        // A bound manager cannot bind/revoke through the admin endpoint.
        loginAs('sma_e2e_manager');
        cy.visit('/my-account/synergy-portal/');
        cy.get('[data-testid="portal-shell"]', { timeout: 40000 }).should('exist');
        cy.window().then((win) => portalRest(win, '/wp-json/sma-admin/v1/principals/managers/revoke', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ principal: PRINCIPAL_KEY, user_id: BOUND_USER_ID }),
        })).then(({ status }) => {
            expect([401, 403], 'a manager is refused the admin revoke route').to.include(status);
        });

        // A Representative cannot bind through the admin endpoint.
        cy.clearAllCookies();
        cy.clearAllLocalStorage();
        loginAs('sma_e2e_mapped_rep');
        cy.visit('/my-account/synergy-portal/');
        cy.get('[data-testid="portal-shell"]', { timeout: 40000 }).should('exist');
        cy.window().then((win) => portalRest(win, '/wp-json/sma-admin/v1/principals/managers', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ principal: PRINCIPAL_KEY, user_id: 1 }),
        })).then(({ status }) => {
            expect([401, 403], 'a representative is refused the admin bind route').to.include(status);
        });

        // A guest is refused.
        cy.clearAllCookies();
        cy.clearAllLocalStorage();
        cy.request({
            url: '/wp-json/sma-admin/v1/principals/managers/revoke',
            method: 'POST',
            body: { principal: PRINCIPAL_KEY, user_id: BOUND_USER_ID },
            failOnStatusCode: false,
        }).then((response) => {
            expect([401, 403], 'a guest is refused the admin revoke route').to.include(response.status);
        });
    });
});
