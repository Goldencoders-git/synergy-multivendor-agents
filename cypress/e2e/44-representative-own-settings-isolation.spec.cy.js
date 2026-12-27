/**
 * E2E 44 — REP-10 Representative own-settings isolation (WP10-2, R-08).
 *
 * Authoritative definition of REP-10 in the Phase 9 coverage matrix is the
 * single row:
 *   REP-10 | Representative own-settings isolation | Cannot read another
 *   representative | Representative | Cross-user read refused |
 *   — (unit) | Unit only | NOT COVERED (browser)
 *
 * There is no Representative-facing "own settings" endpoint in the product:
 * the only representative defaults storage is the administrator-only
 * three-layer defaults model (`sma_representative_defaults`: system /
 * principals / representatives), exposed at
 *   GET  /sma-admin/v1/ecosystem/settings
 *   POST /sma-admin/v1/ecosystem/settings/representative-defaults
 * and the administrator-only Representatives resource
 *   /sma-admin/v1/representatives and /representatives/<id>.
 * The Representative's own settings/tools live in the portal, scoped to the
 * authenticated session identity (PortalIdentityResolver + PortalFinancialService
 * always use the session user; cross-user parameters are refused).
 *
 * Therefore the feasible browser/API coverage of REP-10 is:
 *   - a signed-in Representative (sma_e2e_mapped_rep) is refused (403) every
 *     cross-user read of representative records and defaults layers, both for
 *     its own id and for another id, and on writes; no layer data is leaked;
 *   - the stored layers are unchanged after all refused attempts;
 *   - the Representative's portal context is its own identity, and attempts
 *     to address another user through query/body fields are refused without
 *     returning another user's data.
 *
 * AMBIGUITY FOR PO (WP10-2-A01): the matrix gives only the one-line
 * definition above. No Representative-facing "own settings" endpoint exists.
 * This spec covers the nearest authorised surface and records the ambiguity in
 * WP10-2-EXECUTION-REPORT.md instead of inventing new behaviour.
 */

import { itE2e } from '../support/e2e-gate';

const FIXTURE_PASSWORD = 'Sma-E2E-Fixture-#2026!';
const REP_LOGIN = 'sma_e2e_mapped_rep';
const OTHER_USER_ID = 181; // sma_e2e_admin (never a Representative target)

function logOut() {
    cy.clearAllCookies();
    cy.clearAllLocalStorage();
    cy.clearAllSessionStorage();
}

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
            Accept: 'application/json',
            'Content-Type': 'application/json',
            'X-WP-Nonce': nonce,
            ...(options.headers || {}),
        },
    }).then(async (res) => ({ status: res.status, body: await res.json().catch(() => null) }));
}

function portalCall(win, path, options = {}) {
    return win.fetch('/wp-admin/admin-ajax.php?action=rest-nonce', { credentials: 'same-origin' })
        .then((res) => res.text())
        .then((nonce) => win.fetch(path, {
            ...options,
            credentials: 'same-origin',
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                'X-WP-Nonce': String(nonce || '').trim(),
                ...(options.headers || {}),
            },
        }))
        .then(async (res) => ({ status: res.status, body: await res.json().catch(() => null) }));
}

function noLayerLeak(body, label) {
    const text = JSON.stringify(body || {});
    expect(text, label + ': no defaults layers leaked').to.not.include('commissionTypes');
    expect(text, label + ': no precedence leaked').to.not.include('new_records_only');
    expect(text, label + ': no layer payload leaked').to.not.include('"representatives"');
}

describe('REP-10 Representative own-settings isolation (browser/API)', () => {
    let repId = 0;
    let settingsBefore = null;
    let repsBefore = null;

    beforeEach(() => {
        Cypress.config('pageLoadTimeout', 240000);
        Cypress.config('defaultCommandTimeout', 60000);
        Cypress.config('responseTimeout', 120000);
        Cypress.config('requestTimeout', 120000);
    });

    itE2e('the Representative is refused cross-user representative/settings reads and writes; stored layers and records are unchanged; own portal remains self-scoped', () => {
        // Administrator snapshot: defaults layers + Representatives resource.
        logOut();
        cy.session('admin', () => cy.wpAdminLogin());
        cy.visitAdminApp('#/ecosystem');
        cy.get('#sma-admin-root', { timeout: 60000 }).should('exist');
        cy.window().then((win) => adminFetch(win, '/wp-json/sma-admin/v1/ecosystem/settings')).then(({ status, body }) => {
            expect(status, 'admin settings read').to.eq(200);
            expect(body && body.defaults && body.defaults.layers, 'three-layer defaults model present').to.be.an('object');
            settingsBefore = JSON.stringify(body);
        });
        cy.window().then((win) => adminFetch(win, '/wp-json/sma-admin/v1/representatives?search=sma_e2e_mapped_rep&per_page=5')).then(({ status, body }) => {
            expect(status, 'admin representatives read').to.eq(200);
            const row = ((body && body.items) || []).find((item) => item.user_login === REP_LOGIN);
            expect(row, 'fixture Representative listed').to.be.an('object');
            repId = Number(row.id || row.user_id);
            expect(repId, 'Representative id resolved').to.be.greaterThan(0);
            repsBefore = JSON.stringify(body);
        });

        // Representative session in the real portal.
        logOut();
        loginAs(REP_LOGIN);
        cy.visit('/my-account/synergy-portal/');
        cy.get('[data-testid="portal-shell"]', { timeout: 40000 }).should('exist');
        cy.window().then((win) => portalCall(win, '/wp-json/sma-commercial/v1/portal/context')).then(({ status, body }) => {
            expect(status, 'Representative portal context').to.eq(200);
            expect(body.role, 'role resolved from session').to.eq('representative');
        });

        // Every cross-user admin resource is refused for the Representative:
        // list, own record, another record, settings read, defaults writes
        // (self, other, system). None returns layer data.
        cy.window().then((win) => {
            const calls = [
                ['GET representatives list', '/wp-json/sma-admin/v1/representatives', { method: 'GET' }],
                ['GET own representative record', '/wp-json/sma-admin/v1/representatives/' + repId, { method: 'GET' }],
                ['GET other representative record', '/wp-json/sma-admin/v1/representatives/' + OTHER_USER_ID, { method: 'GET' }],
                ['GET settings', '/wp-json/sma-admin/v1/ecosystem/settings', { method: 'GET' }],
                ['POST defaults own layer', '/wp-json/sma-admin/v1/ecosystem/settings/representative-defaults', {
                    method: 'POST',
                    body: JSON.stringify({ scope: 'representatives', target_id: repId, values: { commission: '99' } }),
                }],
                ['POST defaults other layer', '/wp-json/sma-admin/v1/ecosystem/settings/representative-defaults', {
                    method: 'POST',
                    body: JSON.stringify({ scope: 'representatives', target_id: OTHER_USER_ID, values: { commission: '99' } }),
                }],
                ['POST defaults system layer', '/wp-json/sma-admin/v1/ecosystem/settings/representative-defaults', {
                    method: 'POST',
                    body: JSON.stringify({ scope: 'system', values: { commission: '99' } }),
                }],
            ];
            const results = [];
            return calls.reduce((chain, [label, path, options]) => chain.then(() =>
                portalCall(win, path, options).then((res) => {
                    results.push({ label, status: res.status, body: res.body });
                })
            ), Promise.resolve()).then(() => results);
        }).then((results) => {
            results.forEach((r) => {
                const expected = [401, 403];
                expect(expected, 'Representative refused: ' + r.label + ' (got ' + r.status + ')').to.include(r.status);
                noLayerLeak(r.body, r.label);
            });

            // Portal cross-user manipulation attempts return only the
            // authenticated Representative's own data: query parameters are
            // ignored (no cross-user branch exists) and nothing changes.
            return cy.window().then((win) => portalCall(win, '/wp-json/sma-commercial/v1/portal/context')
                .then((ownCtx) => portalCall(win, '/wp-json/sma-commercial/v1/portal/context?user_id=' + OTHER_USER_ID)
                    .then((ctxQuery) => {
                        expect(ctxQuery.status, 'context with user_id query').to.eq(200);
                        expect(ctxQuery.body.role, 'context still Representative').to.eq('representative');
                        expect(JSON.stringify(ctxQuery.body), 'context query returns the same own payload').to.eq(JSON.stringify(ownCtx.body));
                        expect(JSON.stringify(ctxQuery.body), 'no other-user context leaked').to.not.include('sma_e2e_admin');
                    }))
                .then(() => portalCall(win, '/wp-json/sma-commercial/v1/portal/financials'))
                .then((ownFin) => {
                    expect(ownFin.status, 'own portal financials accepted').to.eq(200);
                    return portalCall(win, '/wp-json/sma-commercial/v1/portal/financials?user_id=' + OTHER_USER_ID + '&representative_id=' + OTHER_USER_ID)
                        .then((finQuery) => {
                            expect(finQuery.status, 'financials with foreign id query').to.eq(200);
                            expect(JSON.stringify(finQuery.body), 'foreign id query returns the same own financial payload').to.eq(JSON.stringify(ownFin.body));
                        });
                }));
        }).then(() => {
            // Administrator re-read: nothing changed by the refused attempts.
            logOut();
            cy.session('admin', () => cy.wpAdminLogin());
            cy.visitAdminApp('#/ecosystem');
            cy.get('#sma-admin-root', { timeout: 60000 }).should('exist');
            cy.window().then((win) => adminFetch(win, '/wp-json/sma-admin/v1/ecosystem/settings')).then(({ status, body }) => {
                expect(status).to.eq(200);
                expect(JSON.stringify(body), 'defaults layers and settings unchanged').to.eq(settingsBefore);
            });
            cy.window().then((win) => adminFetch(win, '/wp-json/sma-admin/v1/representatives?search=sma_e2e_mapped_rep&per_page=5')).then(({ status, body }) => {
                expect(status).to.eq(200);
                expect(JSON.stringify(body), 'representatives records unchanged').to.eq(repsBefore);
            });
        });
    });

    itE2e('a guest is refused the representative resources and defaults routes without data', () => {
        logOut();
        const paths = [
            '/wp-json/sma-admin/v1/representatives',
            '/wp-json/sma-admin/v1/representatives/1',
            '/wp-json/sma-admin/v1/ecosystem/settings',
        ];
        paths.forEach((path) => {
            cy.request({ url: path, failOnStatusCode: false }).then((response) => {
                expect(response.status, 'guest refused ' + path).to.eq(401);
            });
        });
        cy.request({
            method: 'POST',
            url: '/wp-json/sma-admin/v1/representatives/1',
            body: { display_name: 'Guest Attempt' },
            failOnStatusCode: false,
        }).then((response) => {
            expect(response.status, 'guest representative update refused').to.eq(401);
        });
        cy.request({
            method: 'POST',
            url: '/wp-json/sma-admin/v1/ecosystem/settings/representative-defaults',
            body: { scope: 'system', values: { commission: '99' } },
            failOnStatusCode: false,
        }).then((response) => {
            expect(response.status, 'guest defaults write refused').to.eq(401);
        });
    });
});
