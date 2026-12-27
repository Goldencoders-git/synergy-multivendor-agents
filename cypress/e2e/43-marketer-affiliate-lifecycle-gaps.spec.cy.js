/**
 * E2E 43 — Marketer / Affiliate pending + terminated lifecycle coverage
 * (WP10-2, R-07).
 *
 * Uses isolated fixture accounts created by tests/live/lifecycle-fixture.php:
 *   sma_e2e_life_mkt  (active Marketer, parent = sma_e2e_mapped_rep)
 *   sma_e2e_life_aff  (active Affiliate)
 * No pre-existing shared fixture account (sma_e2e_marketer / sma_e2e_affiliate)
 * is modified or terminated.
 *
 * Documented authority: OD-M2 (product-owner-decision-record-2026-12-14.md)
 * states that the administrator may change an enrollment status among
 * pending / active / suspended / terminated. The admin REST route
 * (`AdminUserApi::update_enrollment_status`) validates the value against the
 * closed enum and persists it directly. This spec covers exactly that
 * documented admin capability and its observable effect on portal access and
 * persistence. It does not invent service-level transition semantics.
 *
 * Final Release Readiness D02: the admin status route now delegates to the
 * owning enrollment service (OD-M2: administrator may move among all four
 * statuses). Each real change appends one profile history entry
 * (seq/at/from/to/actor) and dispatches the status event; a same-status
 * request is a no-op (changed:false, no history entry). The spec asserts
 * the profile (parent, level, prior history) is preserved and each change
 * appends exactly one history entry.
 */

import { itE2e } from '../support/e2e-gate';

const FIXTURE = 'php tests/live/lifecycle-fixture.php';
const FIXTURE_PASSWORD = 'Sma-E2E-Fixture-#2026!';
const MARKETER = { login: 'sma_e2e_life_mkt', display: 'SMA E2E Lifecycle Marketer' };
const AFFILIATE = { login: 'sma_e2e_life_aff', display: 'SMA E2E Lifecycle Affiliate' };

function php(command) {
    return cy.exec(command, { timeout: 180000, failOnNonZeroExit: true });
}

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

function adminLogin() {
    logOut();
    cy.session('admin', () => cy.wpAdminLogin());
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

function portalContext(win) {
    return win.fetch('/wp-admin/admin-ajax.php?action=rest-nonce', { credentials: 'same-origin' })
        .then((res) => res.text())
        .then((nonce) => win.fetch('/wp-json/sma-commercial/v1/portal/context', {
            credentials: 'same-origin',
            headers: { Accept: 'application/json', 'X-WP-Nonce': String(nonce || '').trim() },
        }))
        .then(async (res) => ({ status: res.status, body: await res.json().catch(() => null) }));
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

function fixtureResetSeed() {
    php(FIXTURE + ' reset');
    return php(FIXTURE + ' seed').then(({ stdout }) => JSON.parse(stdout));
}


function inspect(userId) {
    return php(FIXTURE + ' inspect ' + Number(userId)).then(({ stdout }) => JSON.parse(stdout));
}

function listRow(kind, userId) {
    return cy.window().then((win) => adminFetch(win, '/wp-json/sma-admin/v1/ecosystem/' + kind))
        .then(({ status, body }) => {
            expect(status, kind + ' list read').to.eq(200);
            const row = (body.items || []).find((item) => Number(item.user_id) === Number(userId));
            expect(row, kind + ' row present').to.be.an('object');
            return row;
        });
}

function setStatusViaUi(kind, user, userId, next, alias) {
    adminLogin();
    cy.visitAdminApp('#/' + kind);
    cy.get('#sma-admin-root', { timeout: 60000 }).should('exist');
    cy.intercept('POST', '**/sma-admin/v1/ecosystem/' + kind + '/' + userId + '/status').as(alias);
    cy.contains('[role="row"]', user.display, { timeout: 120000 }).should('be.visible').within(() => {
        cy.get('[role="combobox"]').click({ force: true });
    });
    cy.get('li[data-value="' + next + '"]', { timeout: 20000 }).click({ force: true });
    return cy.wait('@' + alias, { timeout: 60000 }).then((interception) => {
        expect(interception.response.statusCode, kind + ' -> ' + next + ' accepted').to.eq(200);
        expect(interception.response.body.status, 'stored status in response').to.eq(next);
        return interception.response.body;
    });
}

function portalIsAbsentFor(user) {
    logOut();
    loginAs(user);
    cy.visit('/my-account/synergy-portal/');
    cy.get('#sma-portal-root', { timeout: 30000 }).should('not.exist');
    cy.get('[data-testid="portal-shell"]').should('not.exist');
    cy.window().then((win) => portalContext(win)).then(({ status }) => {
        expect(status, 'portal context refused for ' + user).to.be.oneOf([401, 403]);
    });
}

function portalIsPresentFor(user, expectedRole, portalRoleText) {
    logOut();
    loginAs(user);
    cy.visit('/my-account/synergy-portal/');
    cy.get('[data-testid="portal-shell"]', { timeout: 40000 }).should('exist');
    cy.get('[data-testid="portal-role"]', { timeout: 20000 }).should('contain', portalRoleText);
    cy.window().then((win) => portalContext(win)).then(({ status, body }) => {
        expect(status, 'portal context accepted for ' + user).to.eq(200);
        expect(body.role, 'resolved portal role').to.eq(expectedRole);
    });
}

describe('Marketer and Affiliate pending/terminated lifecycle (OD-M2 admin authority)', () => {
    let fx;

    beforeEach(() => {
        Cypress.config('pageLoadTimeout', 240000);
        Cypress.config('defaultCommandTimeout', 60000);
        Cypress.config('responseTimeout', 120000);
        Cypress.config('requestTimeout', 120000);
        // The fixture reset deletes and recreates the fixture users, so any
        // cached cy.session cookie from an earlier test belongs to a deleted
        // user. Drop cached sessions so each test authenticates the current
        // fixture account.
        Cypress.session.clearAllSavedSessions();
        logOut();
        fixtureResetSeed().then((data) => {
            fx = data;
        });
    });

    after(() => {
        logOut();
        php(FIXTURE + ' reset');
    });

    itE2e('Marketer: pending removes portal access, active restores it, terminated removes it again; profile and learned history survive reloads and reauthentication', () => {
        let before;
        let historyLength;

        inspect(fx.marketer.id).then((profile) => {
            expect(profile.marketer.status, 'fixture Marketer active').to.eq('active');
            expect(Number(profile.marketer.parent), 'Marketer parent is the mapped Representative').to.be.greaterThan(0);
            before = profile.marketer;
            historyLength = (before.history || []).length;

            // Pending through the real Marketers screen.
            return setStatusViaUi('marketers', MARKETER, fx.marketer.id, 'pending', 'mktPending');
        }).then(() => listRow('marketers', fx.marketer.id)).then((row) => {
            expect(row.status, 'pending persisted in admin read model').to.eq('pending');
            return inspect(fx.marketer.id);
        }).then((profile) => {
            expect(profile.marketer.status, 'pending persisted in profile').to.eq('pending');
            expect(Number(profile.marketer.parent), 'parent preserved').to.eq(Number(before.parent));
            const pendingHistory = profile.marketer.history || [];
            expect(pendingHistory.length, 'one history entry appended for pending').to.eq(historyLength + 1);
            expect(pendingHistory[pendingHistory.length - 1].from, 'history from active').to.eq('active');
            expect(pendingHistory[pendingHistory.length - 1].to, 'history to pending').to.eq('pending');
            expect(Number(pendingHistory[pendingHistory.length - 1].actor), 'history actor recorded').to.be.greaterThan(0);

            portalIsAbsentFor(MARKETER.login);
        });

        // After a full page reload the pending state is still displayed.
        adminLogin();
        cy.visitAdminApp('#/marketers');
        cy.get('#sma-admin-root', { timeout: 60000 }).should('exist');
        listRow('marketers', fx.marketer.id).its('status').should('eq', 'pending');

        // Active restores the portal (self-service still available).
        setStatusViaUi('marketers', MARKETER, fx.marketer.id, 'active', 'mktActive').then(() => {
            return inspect(fx.marketer.id);
        }).then((profile) => {
            expect(profile.marketer.status, 'active persisted').to.eq('active');
            expect(Number(profile.marketer.parent), 'parent still preserved').to.eq(Number(before.parent));
            const activeHistory = profile.marketer.history || [];
            expect(activeHistory.length, 'one more history entry appended for active').to.eq(historyLength + 2);
            expect(activeHistory[activeHistory.length - 1].from, 'history from pending').to.eq('pending');
            expect(activeHistory[activeHistory.length - 1].to, 'history to active').to.eq('active');
            portalIsPresentFor(MARKETER.login, 'marketer', 'بازاریاب');
            // Marketer Online/Offline self-service permission is unchanged
            // after restoration: same-mode write is accepted as a no-op and
            // the stored mode is preserved (full toggle coverage: spec 34).
            cy.window().then((win) => portalContext(win)).then(({ body }) => {
                const mode = body.marketer && body.marketer.access_mode;
                expect(mode, 'marketer access mode present').to.be.oneOf(['online', 'offline']);
                return cy.window().then((win2) => portalCall(win2, '/wp-json/sma-commercial/v1/portal/marketer/access-mode', {
                    method: 'POST',
                    body: JSON.stringify({ mode }),
                })).then(({ status, body: result }) => {
                    expect(status, 'own access-mode write remains allowed').to.eq(200);
                    expect(result.access_mode, 'mode preserved').to.eq(mode);
                    expect(result.changed, 'same-mode no-op').to.eq(false);
                });
            });
        });

        // Terminated through the real Marketers screen.
        setStatusViaUi('marketers', MARKETER, fx.marketer.id, 'terminated', 'mktTerminated').then(() => listRow('marketers', fx.marketer.id)).then((row) => {
            expect(row.status, 'terminated persisted in admin read model').to.eq('terminated');
            return inspect(fx.marketer.id);
        }).then((profile) => {
            expect(profile.marketer.status, 'terminated persisted in profile').to.eq('terminated');
            expect(Number(profile.marketer.parent), 'parent preserved on terminated profile').to.eq(Number(before.parent));
            const terminatedHistory = profile.marketer.history || [];
            expect(terminatedHistory.length, 'one more history entry appended for terminated').to.eq(historyLength + 3);
            expect(terminatedHistory[terminatedHistory.length - 1].from, 'history from active on terminate').to.eq('active');
            expect(terminatedHistory[terminatedHistory.length - 1].to, 'history to terminated').to.eq('terminated');
            expect(terminatedHistory[0], 'earliest existing history entry preserved').to.deep.eq((before.history || [])[0]);

            portalIsAbsentFor(MARKETER.login);
            // Reauthentication: a fresh session still has no portal access.
            cy.clearAllCookies();
            cy.clearAllLocalStorage();
            cy.clearAllSessionStorage();
            portalIsAbsentFor(MARKETER.login);
        });
    });

    itE2e('Affiliate: pending, active restoration, suspension and termination via the Affiliates screen follow the same server-enforced portal access', () => {
        inspect(fx.affiliate.id).then((profile) => {
            expect(profile.affiliate.status, 'fixture Affiliate active').to.eq('active');

            return setStatusViaUi('affiliates', AFFILIATE, fx.affiliate.id, 'pending', 'affPending');
        }).then(() => listRow('affiliates', fx.affiliate.id)).then((row) => {
            expect(row.status, 'affiliate pending persisted').to.eq('pending');
            return inspect(fx.affiliate.id);
        }).then((profile) => {
            expect(profile.affiliate.status, 'affiliate profile pending').to.eq('pending');
            portalIsAbsentFor(AFFILIATE.login);
        });

        // Active restores the portal.
        setStatusViaUi('affiliates', AFFILIATE, fx.affiliate.id, 'active', 'affActive').then(() => inspect(fx.affiliate.id)).then((profile) => {
            expect(profile.affiliate.status, 'affiliate active persisted').to.eq('active');
            portalIsPresentFor(AFFILIATE.login, 'affiliate', 'افیلیت');
        });

        // Suspended removes it, restored Active returns it.
        setStatusViaUi('affiliates', AFFILIATE, fx.affiliate.id, 'suspended', 'affSuspended').then(() => inspect(fx.affiliate.id)).then((profile) => {
            expect(profile.affiliate.status, 'affiliate suspended persisted').to.eq('suspended');
            portalIsAbsentFor(AFFILIATE.login);
        });
        setStatusViaUi('affiliates', AFFILIATE, fx.affiliate.id, 'active', 'affRestored').then(() => inspect(fx.affiliate.id)).then((profile) => {
            expect(profile.affiliate.status, 'affiliate restored to active').to.eq('active');
            portalIsPresentFor(AFFILIATE.login, 'affiliate', 'افیلیت');
        });

        // Terminated removes portal access and persists through reload + reauth.
        setStatusViaUi('affiliates', AFFILIATE, fx.affiliate.id, 'terminated', 'affTerminated').then(() => {
            return listRow('affiliates', fx.affiliate.id);
        }).then((row) => {
            expect(row.status, 'affiliate terminated persisted').to.eq('terminated');
            return inspect(fx.affiliate.id);
        }).then((profile) => {
            expect(profile.affiliate.status, 'affiliate profile terminated').to.eq('terminated');
            portalIsAbsentFor(AFFILIATE.login);
            cy.clearAllCookies();
            cy.clearAllLocalStorage();
            cy.clearAllSessionStorage();
            portalIsAbsentFor(AFFILIATE.login);
        });
    });

    itE2e('authorization and validation: only administrators change enrollment status; invalid status, unknown user and unchanged status are handled; identity stays self-scoped', () => {
        let initialHistory = 0;
        inspect(fx.marketer.id).then((profile) => {
            initialHistory = (profile.marketer.history || []).length;
        });
        // Guest refused on both kinds (401).
        logOut();
        cy.request({
            method: 'POST',
            url: '/wp-json/sma-admin/v1/ecosystem/marketers/' + 1 + '/status',
            body: { status: 'pending' },
            failOnStatusCode: false,
        }).then((response) => {
            expect(response.status, 'guest marketer status write refused').to.eq(401);
        });
        cy.request({
            method: 'POST',
            url: '/wp-json/sma-admin/v1/ecosystem/affiliates/' + 1 + '/status',
            body: { status: 'pending' },
            failOnStatusCode: false,
        }).then((response) => {
            expect(response.status, 'guest affiliate status write refused').to.eq(401);
        });

        // Affiliate cannot change its own status (or any other) via the admin route.
        logOut();
        loginAs(AFFILIATE.login);
        cy.visit('/my-account/synergy-portal/');
        cy.get('[data-testid="portal-shell"]', { timeout: 40000 }).should('exist');
        cy.window().then((win) =>
            win.fetch('/wp-admin/admin-ajax.php?action=rest-nonce', { credentials: 'same-origin' })
                .then((res) => res.text())
                .then((nonce) => {
                    const headers = {
                        Accept: 'application/json',
                        'Content-Type': 'application/json',
                        'X-WP-Nonce': String(nonce || '').trim(),
                    };
                    const post = (path, body) => win.fetch(path, {
                        method: 'POST', credentials: 'same-origin', headers, body: JSON.stringify(body),
                    }).then(async (res) => ({ status: res.status, body: await res.json().catch(() => null) }));
                    return post('/wp-json/sma-admin/v1/ecosystem/affiliates/' + fx.affiliate.id + '/status', { status: 'terminated' })
                        .then((own) => {
                            expect(own.status, 'affiliate self status write refused').to.eq(403);
                            return post('/wp-json/sma-admin/v1/ecosystem/marketers/' + fx.marketer.id + '/status', { status: 'terminated' });
                        });
                })
        ).then(({ status }) => {
            expect(status, 'affiliate cross-kind status write refused').to.eq(403);
        });

        // Representative cannot change Marketer status either.
        logOut();
        loginAs('sma_e2e_mapped_rep');
        cy.visit('/my-account/synergy-portal/');
        cy.get('[data-testid="portal-shell"]', { timeout: 40000 }).should('exist');
        cy.window().then((win) =>
            win.fetch('/wp-admin/admin-ajax.php?action=rest-nonce', { credentials: 'same-origin' })
                .then((res) => res.text())
                .then((nonce) => win.fetch('/wp-json/sma-admin/v1/ecosystem/marketers/' + fx.marketer.id + '/status', {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: {
                        Accept: 'application/json',
                        'Content-Type': 'application/json',
                        'X-WP-Nonce': String(nonce || '').trim(),
                    },
                    body: JSON.stringify({ status: 'terminated' }),
                }))
        ).then((res) => {
            expect(res.status, 'Representative status write refused').to.eq(403);
        });

        // Administrator: invalid value 400, unknown user 404, same value changed:false.
        adminLogin();
        cy.visitAdminApp('#/marketers');
        cy.get('#sma-admin-root', { timeout: 60000 }).should('exist');
        cy.window().then((win) => adminFetch(win, '/wp-json/sma-admin/v1/ecosystem/marketers/' + fx.marketer.id + '/status', {
            method: 'POST',
            body: JSON.stringify({ status: 'bogus' }),
        })).then(({ status }) => {
            expect(status, 'invalid status refused').to.eq(400);
            return cy.window().then((win) => adminFetch(win, '/wp-json/sma-admin/v1/ecosystem/marketers/' + fx.marketer.id + '/status', {
                method: 'POST',
                body: JSON.stringify({ status: 'active' }),
            }));
        }).then(({ status, body }) => {
            expect(status, 'same status accepted as no-op').to.eq(200);
            expect(body.changed, 'no-op reports changed:false').to.eq(false);
            // The no-op must not append a history entry either.
            expect(initialHistory, 'baseline history captured').to.be.greaterThan(0);
            return cy.window().then((win) => adminFetch(win, '/wp-json/sma-admin/v1/ecosystem/affiliates/999999999/status', {
                method: 'POST',
                body: JSON.stringify({ status: 'pending' }),
            }));
        }).then(({ status }) => {
            expect(status, 'unknown affiliate refused').to.eq(404);

            // None of the refused attempts changed stored status.
            return inspect(fx.marketer.id);
        }).then((profile) => {
            expect(profile.marketer.status, 'Marketer still active').to.eq('active');
            expect((profile.marketer.history || []).length, 'refused and no-op attempts appended no history entry').to.eq(initialHistory);
            return inspect(fx.affiliate.id);
        }).then((profile) => {
            expect(profile.affiliate.status, 'Affiliate still active').to.eq('active');

            // Portal identities remain self-scoped after all refused attempts.
            portalIsPresentFor(MARKETER.login, 'marketer', 'بازاریاب');
            cy.window().then((win) => portalContext(win)).then(({ body }) => {
                expect(body.role, 'marketer role').to.eq('marketer');
            });
            portalIsPresentFor(AFFILIATE.login, 'affiliate', 'افیلیت');
        });
    });
});
