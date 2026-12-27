/**
 * E2E 38 — Representative onboarding through the standard WordPress
 * invitation and password-set flow (Phase 9 acceptance readiness).
 *
 * The Site Administrator creates the Representative in the admin app. The
 * server uses the standard WordPress new-user notification (password-set
 * link); no password is generated into the response or shared with the
 * administrator. The account cannot log in before activation. The test reads
 * the WordPress activation link with the standard password-reset key helper,
 * sets the password on the real wp-login.php reset page, verifies the used
 * account, the refusal of the admin API for the new Representative, and that
 * the activated (mapped) Representative reaches only the portal.
 *
 * Cleanup helper: `php tests/live/onboarding-fixture.php reset`.
 */

import { itE2e } from '../support/e2e-gate';

const LOGIN = 'sma_e2e_invited_rep';
const EMAIL = 'sma_e2e_invited_rep@example.test';
const NEW_PASSWORD = 'Vq7-Lm2.Pw9_Xc4Tk8';
const VENDOR_ID = 212;

function logOut() {
    cy.clearAllCookies();
    cy.clearAllLocalStorage();
    cy.clearAllSessionStorage();
}

function postLogin(user, pwd) {
    // WordPress requires the test cookie set by a login page GET.
    cy.request('/wp-login.php');
    return cy.request({
        method: 'POST',
        url: '/wp-login.php',
        form: true,
        body: {
            log: user,
            pwd: pwd,
            rememberme: 'forever',
            'wp-submit': 'Log In',
            redirect_to: '/my-account/',
            testcookie: '1',
        },
        followRedirect: true,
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

describe('representative onboarding — invitation and activation', () => {
    let createdId = 0;
    let resetLink = '';
    let activatedPassword = NEW_PASSWORD;

    beforeEach(() => {
        Cypress.config('pageLoadTimeout', 240000);
        Cypress.config('defaultCommandTimeout', 60000);
        Cypress.config('responseTimeout', 60000);
        Cypress.config('requestTimeout', 60000);
        cy.exec('php tests/live/onboarding-fixture.php reset');
    });

    after(() => {
        cy.exec('php tests/live/onboarding-fixture.php reset');
    });

    itE2e('the administrator creates a Representative, the account cannot log in before activation, and the WordPress password-set link activates it', () => {
        logOut();
        cy.session('admin', () => cy.wpAdminLogin());
        cy.intercept('POST', '**/sma-admin/v1/representatives').as('createRep');
        cy.visitAdminApp('#/representatives');
        cy.get('[data-testid="representative-create"]', { timeout: 150000 }).click({ force: true });
        cy.get('[data-testid="representative-login"]').clear().type(LOGIN);
        cy.get('[data-testid="representative-email"]').clear().type(EMAIL);
        cy.get('[data-testid="representative-display-name"]').clear().type('SMA E2E Invited Rep');
        cy.get('[data-testid="representative-create-submit"]').click({ force: true });
        cy.wait('@createRep', { timeout: 150000 }).then((interception) => {
            expect(interception.response.statusCode, 'representative created').to.eq(200);
            expect(interception.response.body.created).to.eq(true);
            expect(interception.response.body.invited, 'standard WordPress invitation sent').to.eq(true);
            expect(interception.response.body, 'no password material returned').to.not.have.property('password');
            createdId = Number(interception.response.body.id);
            expect(createdId, 'created representative id').to.be.greaterThan(0);
        });

        // Duplicate login is refused (409).
        cy.window().then((win) =>
            adminFetch(win, '/wp-json/sma-admin/v1/representatives', {
                method: 'POST',
                body: JSON.stringify({ user_login: LOGIN, user_email: EMAIL }),
            })
        ).then(({ status }) => {
            expect(status, 'duplicate login refused').to.eq(409);
        });

        // Before activation the account cannot log in (no known password exists).
        logOut();
        postLogin(LOGIN, 'SmaE2e-Guess-#0000!').then((response) => {
            expect(response.body, 'login refused before activation').to.include('login_error');
            expect(response.body, 'refusal is bad credentials, not a cookie error').to.not.include('کوکی‌ها مسدود');
        });

        // Open the real WordPress password-set page from the invitation key.
        cy.exec('php tests/live/onboarding-fixture.php link ' + LOGIN).then((result) => {
            resetLink = String(result.stdout || '').trim().split(/\r?\n/).pop();
            expect(resetLink, 'activation link produced').to.match(/wp-login\.php\?action=rp&key=/);
        });
        cy.then(() => {
            cy.visit(resetLink);
            cy.get('#pass1', { timeout: 20000 }).should('be.visible');
            // WordPress fills a suggested strong password on focus; wait for it
            // before replacing it, otherwise the async suggestion appends.
            cy.get('#pass1').click();
            cy.get('#pass1').should(($el) => {
                expect(String($el.val() || '').length, 'suggested password filled').to.be.greaterThan(11);
            });
            cy.get('#pass1').clear().type(NEW_PASSWORD, { log: false });
            cy.get('#pass1').invoke('val').should('eq', NEW_PASSWORD);
            cy.get('body').then(($body) => {
                const pass2 = $body.find('#pass2');
                if (pass2.length && pass2.is(':visible')) {
                    cy.get('#pass2').clear().type(NEW_PASSWORD, { log: false });
                }
                const weak = $body.find('#pw_weak');
                if (weak.length && weak.is(':visible') && !weak.is(':checked')) {
                    cy.get('#pw_weak').check({ force: true });
                }
            });
            cy.get('#wp-submit').click();
            cy.location('href', { timeout: 60000 }).should('include', 'wp-login.php');
            cy.get('#pass1', { timeout: 60000 }).should('not.exist');
        });

        // The password-set link cannot be reused; an invalid key is refused.
        cy.then(() => {
            cy.request({ url: resetLink, failOnStatusCode: false }).then((response) => {
                expect(response.body, 'used activation link no longer offers the password form').to.not.include('name="pass1"');
            });
            cy.request({
                url: '/wp-login.php?action=rp&key=invalid-key&login=' + LOGIN,
                failOnStatusCode: false,
            }).then((response) => {
                expect(response.body, 'invalid activation key refused').to.not.include('name="pass1"');
            });
        });

        // The activated Representative can log in with the password they set.
        logOut();
        postLogin(LOGIN, NEW_PASSWORD).then((response) => {
            expect(response.body, 'activated Representative logs in').to.not.include('login_error');
        });

        // The administrator authorizes the new Representative in the existing
        // agreement workflow (active representatives agreement with the fixture vendor).
        logOut();
        cy.session('admin', () => cy.wpAdminLogin());
        cy.visitAdminApp('#/representatives');
        cy.window().then((win) =>
            adminFetch(win, '/wp-json/sma-admin/v1/ecosystem/agreements', {
                method: 'POST',
                body: JSON.stringify({
                    category: 'representatives',
                    vendor: VENDOR_ID,
                    party: createdId,
                    status: 'active',
                }),
            })
        ).then(({ status, body }) => {
            expect([200, 201], 'agreement created').to.include(status);
            expect(body && body.id, 'agreement id returned').to.be.a('number');
        });

        // The new Representative reaches the portal and is refused admin routes.
        logOut();
        cy.session(['onboarded-rep', LOGIN], () => {
            postLogin(LOGIN, NEW_PASSWORD);
        });
        cy.visit('/my-account/synergy-portal/');
        cy.get('[data-testid="portal-shell"]', { timeout: 40000 }).should('exist');
        cy.get('[data-testid="portal-role"]', { timeout: 20000 }).should('contain', 'نماینده');
        cy.get('[data-testid="portal-nav-verification"]').should('exist');
        cy.window().then((win) => portalFetch(win, '/wp-json/sma-commercial/v1/portal/context')).then(({ status, body }) => {
            expect(status).to.eq(200);
            expect(body.role).to.eq('representative');
        });
        cy.window().then((win) =>
            portalFetch(win, '/wp-json/sma-admin/v1/representatives', { method: 'GET' })
        ).then(({ status }) => {
            expect(status, 'Representative refused the admin representatives route').to.eq(403);
        });
        cy.window().then((win) =>
            portalFetch(win, '/wp-json/sma-commercial/v1/settlement/batches', { method: 'GET' })
        ).then(({ status }) => {
            expect([401, 403], 'Representative refused commercial admin routes').to.include(status);
        });
    });

    itE2e('non-administrators and guests cannot create Representatives', () => {
        // Guest refused.
        logOut();
        cy.request({
            method: 'POST',
            url: '/wp-json/sma-admin/v1/representatives',
            body: { user_login: 'sma_e2e_ui_guest_attempt', user_email: 'sma_e2e_ui_guest_attempt@example.test' },
            failOnStatusCode: false,
        }).then((response) => {
            expect(response.status, 'guest create refused').to.eq(401);
        });

        // A Representative portal actor is refused.
        cy.session(['mapped-rep-onboard-check', 'Sma-E2E-Fixture-#2026!'], () => {
            cy.request({
                method: 'POST',
                url: '/wp-login.php',
                form: true,
                body: {
                    log: 'sma_e2e_mapped_rep',
                    pwd: 'Sma-E2E-Fixture-#2026!',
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
        cy.window().then((win) =>
            portalFetch(win, '/wp-json/sma-admin/v1/representatives', {
                method: 'POST',
                body: JSON.stringify({ user_login: 'sma_e2e_ui_rep_attempt', user_email: 'sma_e2e_ui_rep_attempt@example.test' }),
            })
        ).then(({ status }) => {
            expect(status, 'Representative refused Representative creation').to.eq(403);
        });
    });
});
