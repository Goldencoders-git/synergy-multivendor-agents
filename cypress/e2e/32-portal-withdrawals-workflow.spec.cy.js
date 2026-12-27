/**
 * E2E 32 — Representative withdrawals in the portal (PO decision 2026-12-17).
 *
 * Covers the complete withdrawal workflow through the new portal:
 *   - the Representative submits a request in the portal UI (positive flow)
 *     and a client-side invalid amount is refused without a write;
 *   - the server refuses an over-balance amount, and any owner/status
 *     injection (immutable fields);
 *   - the Administrator records a rejection with a reason and an approval
 *     through the existing admin REST decision contract (withdraws/{id});
 *     the admin UI list is covered by spec 06;
 *   - the Representative sees the status Submitted / Approved / Rejected,
 *     the decision reason and the decision history in the portal;
 *   - the amount and the owner stored on the record stay unchanged;
 *   - another Representative cannot see these records, and a Marketer or a
 *     guest is refused the withdrawals route (403 / 401).
 *
 * No real financial transfer. Test records use the fixture description
 * prefix 'SMA E2E withdraw' and are reset by the fixture seed.
 *
 * Fixtures:
 *   sma_e2e_mapped_rep  representative, selling enabled, withdrawable 100
 *   sma_e2e_portal_rep  representative, selling disabled
 *   sma_e2e_marketer    Online marketer
 */

import { itE2e } from '../support/e2e-gate';

const FIXTURE_PASSWORD = 'Sma-E2E-Fixture-#2026!';
const VENDOR_REP_ID = 213;

function loginAs(user, sessionName) {
    cy.session(sessionName || ('wd-' + user), () => {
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
    const nonce = String(
        (win.smaPortalApp && win.smaPortalApp.wpRestNonce)
        || (win.smaClientApp && win.smaClientApp.wpRestNonce)
        || ''
    );
    return win.fetch(path, {
        method: options.method || 'GET',
        credentials: 'same-origin',
        headers: {
            Accept: 'application/json',
            'Content-Type': 'application/json',
            'X-WP-Nonce': nonce,
        },
        body: options.body ? JSON.stringify(options.body) : undefined,
    }).then(async (res) => ({ status: res.status, body: await res.json().catch(() => null) }));
}

function adminDecide(id, payload) {
    return cy.window().then((win) => {
        const settings = win.smaAdminApp || {};
        const restRoot = String(settings.restRoot || '/wp-json/sma-admin/v1').replace(/\/$/, '');
        const nonce = String(settings.wpRestNonce || '');
        return win.fetch(restRoot + '/withdraws/' + id, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': nonce },
            body: JSON.stringify(payload),
        }).then(async (res) => ({ status: res.status, body: await res.json().catch(() => null) }));
    });
}

describe('portal withdrawals — Representative workflow with an Administrator decision', () => {
    beforeEach(() => {
        Cypress.config('pageLoadTimeout', 120000);
    });

    itE2e('a submitted withdrawal is rejected with a reason and the Representative sees it in the portal', () => {
        loginAs('sma_e2e_mapped_rep');
        cy.visit('/my-account/synergy-portal/');
        cy.get('[data-testid="portal-nav-withdrawals"]', { timeout: 40000 }).click({ force: true });
        cy.get('[data-testid="portal-withdrawals"]', { timeout: 30000 }).should('exist');
        cy.get('[data-testid="portal-withdrawals-balance"]').should('exist').and('not.be.empty');
        cy.get('[data-testid="portal-withdrawals-form"]').should('exist');
        cy.window().then((win) => portalRest(win, '/wp-json/sma-commercial/v1/portal/withdrawals')).then(({ status, body }) => {
            expect(status).to.eq(200);
            expect(body.enabled, 'the fixture representative is withdraw-enabled').to.eq(true);
            expect(body.withdrawable, 'the fixture balance is 100').to.eq(100);
        });

        // Client-side guard: zero amount is refused with no request row created.
        cy.get('[data-testid="portal-withdrawals-amount"]').clear().type('0');
        cy.get('[data-testid="portal-withdrawals-submit"]').click({ force: true });
        cy.get('[data-testid="portal-withdrawals-error"]').should('exist');

        // Positive flow: a valid request is saved and appears as Submitted.
        cy.get('[data-testid="portal-withdrawals-amount"]').clear().type('2');
        cy.get('[data-testid="portal-withdrawals-description"]').clear().type('SMA E2E withdraw reject case');
        cy.get('[data-testid="portal-withdrawals-submit"]').click({ force: true });
        cy.get('[data-testid="portal-withdrawals-notice"]', { timeout: 30000 }).should('exist');

        let requestId = 0;
        cy.window().then((win) => portalRest(win, '/wp-json/sma-commercial/v1/portal/withdrawals')).then(({ status, body }) => {
            expect(status, 'the Representative reads own withdrawals').to.eq(200);
            const items = (body && body.items) || [];
            const row = items.find((item) => item.description === 'SMA E2E withdraw reject case');
            expect(row, 'the submitted request is stored').to.be.an('object');
            expect(row.amount, 'the stored amount equals the submitted amount').to.eq(2);
            expect(row.status, 'new request starts as Submitted (1)').to.eq(1);
            expect(row.history.length, 'the submission is in the history').to.be.greaterThan(0);
            requestId = row.id;
        });

        // Administrator rejects with a reason through the admin decision contract.
        cy.session('admin', () => cy.wpAdminLogin());
        cy.visitAdminApp('#/dashboard');
        cy.then(() => adminDecide(requestId, { status: 4, reason: 'SMA E2E rejection reason' }))
            .then((result) => {
                expect(result.status, 'the admin rejection is accepted').to.eq(200);
                expect(result.body.amount, 'the amount stays unchanged').to.eq('2');
                expect(result.body.owner, 'the owner stays unchanged').to.eq(VENDOR_REP_ID);
            });

        // Representative sees the rejection, its reason and the history in the portal.
        cy.clearAllCookies();
        cy.clearAllLocalStorage();
        loginAs('sma_e2e_mapped_rep', 'wd-rep-second');
        cy.visit('/my-account/synergy-portal/');
        cy.get('[data-testid="portal-nav-withdrawals"]', { timeout: 40000 }).click({ force: true });
        cy.get('[data-testid="portal-withdrawals-archive"]', { timeout: 30000 }).should('exist');
        cy.then(() => {
            expect(requestId, 'the request id is known').to.be.greaterThan(0);
            cy.get('[data-testid="portal-withdrawals-status-' + requestId + '"]').should('contain', 'ردشده');
            cy.get('[data-testid="portal-withdrawals-reason-' + requestId + '"]').should('contain', 'SMA E2E rejection reason');
            cy.get('[data-testid="portal-withdrawals-amount-' + requestId + '"]').should('exist');
            cy.get('[data-testid="portal-withdrawals-history-' + requestId + '"]').should('exist');
        });
    });

    itE2e('an approved withdrawal stays immutable and the Representative sees the approved status', () => {
        loginAs('sma_e2e_mapped_rep');
        cy.visit('/my-account/synergy-portal/');
        cy.get('[data-testid="portal-nav-withdrawals"]', { timeout: 40000 }).click({ force: true });
        cy.get('[data-testid="portal-withdrawals"]', { timeout: 30000 }).should('exist');

        let requestId = 0;
        cy.window().then((win) => portalRest(win, '/wp-json/sma-commercial/v1/portal/withdrawals', {
            method: 'POST',
            body: { amount: '1', description: 'SMA E2E withdraw approve case' },
        })).then(({ status, body }) => {
            expect(status, 'the Representative submits through the portal route').to.eq(201);
            expect(body.created).to.eq(true);
            requestId = body.item.id;
            expect(body.item.amount).to.eq(1);
            expect(body.item.status).to.eq(1);
        });

        cy.session('admin', () => cy.wpAdminLogin());
        cy.visitAdminApp('#/dashboard');

        // Immutable fields are refused: amount, owner, user, status injection.
        cy.then(() => adminDecide(requestId, { status: 2, amount: 99 })).then((result) => {
            expect(result.status, 'an amount edit is refused').to.eq(400);
            expect(result.body && result.body.code).to.eq('sma_admin_rest_withdraw_immutable');
        });
        cy.then(() => adminDecide(requestId, { status: 2, owner: 1 })).then((result) => {
            expect(result.status, 'an owner edit is refused').to.eq(400);
            expect(result.body && result.body.code).to.eq('sma_admin_rest_withdraw_immutable');
        });
        cy.then(() => adminDecide(requestId, { status: 2 })).then((result) => {
            expect(result.status, 'the admin approval is accepted').to.eq(200);
            expect(result.body.amount, 'the amount is still the submitted value').to.eq('1');
            expect(result.body.owner, 'the owner is still the submitting Representative').to.eq(VENDOR_REP_ID);
        });

        cy.clearAllCookies();
        cy.clearAllLocalStorage();
        loginAs('sma_e2e_mapped_rep', 'wd-rep-approved');
        cy.visit('/my-account/synergy-portal/');
        cy.get('[data-testid="portal-nav-withdrawals"]', { timeout: 40000 }).click({ force: true });
        cy.get('[data-testid="portal-withdrawals-current"]', { timeout: 30000 }).should('exist');
        cy.then(() => {
            expect(requestId, 'the request id is known').to.be.greaterThan(0);
            cy.get('[data-testid="portal-withdrawals-status-' + requestId + '"]').should('contain', 'تأییدشده');
            cy.get('[data-testid="portal-withdrawals-amount-' + requestId + '"]').should('exist');
        });
    });

    itE2e('server-side boundaries: over-balance, owner injection, role refusal and cross-Representative isolation', () => {
        loginAs('sma_e2e_mapped_rep');
        cy.visit('/my-account/synergy-portal/');
        cy.get('[data-testid="portal-nav-withdrawals"]', { timeout: 40000 }).click({ force: true });
        cy.get('[data-testid="portal-withdrawals"]', { timeout: 30000 }).should('exist');

        cy.window().then(async (win) => {
            const over = await portalRest(win, '/wp-json/sma-commercial/v1/portal/withdrawals', {
                method: 'POST',
                body: { amount: '999999', description: 'SMA E2E withdraw over' },
            });
            expect(over.status, 'an over-balance amount is refused').to.eq(400);
            expect(over.body && over.body.code).to.eq('over_balance');

            const injected = await portalRest(win, '/wp-json/sma-commercial/v1/portal/withdrawals', {
                method: 'POST',
                body: { amount: '1', description: 'SMA E2E withdraw injected', owner: 1 },
            });
            expect(injected.status, 'an owner injection is refused').to.eq(400);
            expect(injected.body && injected.body.code).to.eq('sma_portal_withdraw_immutable');

            const injectedStatus = await portalRest(win, '/wp-json/sma-commercial/v1/portal/withdrawals', {
                method: 'POST',
                body: { amount: '1', description: 'SMA E2E withdraw injected', status: 4 },
            });
            expect(injectedStatus.status, 'a status injection is refused').to.eq(400);
            expect(injectedStatus.body && injectedStatus.body.code).to.eq('sma_portal_withdraw_immutable');

            const list = await portalRest(win, '/wp-json/sma-commercial/v1/portal/withdrawals');
            expect(list.status).to.eq(200);
            const items = (list.body && list.body.items) || [];
            expect(items.some((row) => row.description === 'SMA E2E withdraw over'), 'no over-balance row was stored').to.eq(false);
            expect(items.some((row) => row.description === 'SMA E2E withdraw injected'), 'no injected row was stored').to.eq(false);
            cy.wrap(items.map((row) => row.id)).as('ownIds');
        });

        // Another Representative (selling disabled) sees only own records: none of the mapped rep records.
        cy.clearAllCookies();
        cy.clearAllLocalStorage();
        loginAs('sma_e2e_portal_rep', 'wd-other-rep');
        cy.visit('/my-account/synergy-portal/');
        cy.get('[data-testid="portal-shell"]', { timeout: 40000 }).should('exist');
        cy.get('@ownIds').then((ownIds) => {
            cy.window().then((win) => {
                const nonce = String((win.smaPortalApp && win.smaPortalApp.wpRestNonce) || '');
                return cy.request({
                    url: '/wp-json/sma-commercial/v1/portal/withdrawals',
                    headers: { 'X-WP-Nonce': nonce },
                    failOnStatusCode: false,
                }).then((response) => {
                    expect([200, 403]).to.include(response.status);
                    if (response.status === 200) {
                        const ids = ((response.body && response.body.items) || []).map((row) => row.id);
                        ownIds.forEach((id) => {
                            expect(ids, 'another Representative cannot see this record').to.not.include(id);
                        });
                    }
                });
            });
        });

        // A Marketer is refused the withdrawals route (403).
        cy.clearAllCookies();
        cy.clearAllLocalStorage();
        loginAs('sma_e2e_marketer', 'wd-marketer');
        cy.visit('/my-account/synergy-portal/');
        cy.get('[data-testid="portal-shell"]', { timeout: 40000 }).should('exist');
        cy.window().then((win) => {
            const nonce = String((win.smaPortalApp && win.smaPortalApp.wpRestNonce) || '');
            return cy.request({
                url: '/wp-json/sma-commercial/v1/portal/withdrawals',
                headers: { 'X-WP-Nonce': nonce },
                failOnStatusCode: false,
            });
        }).then((response) => {
            expect(response.status, 'a marketer is refused the withdrawals route').to.eq(403);
        });

        // A guest is refused (401).
        cy.clearAllCookies();
        cy.clearAllLocalStorage();
        cy.request({
            url: '/wp-json/sma-commercial/v1/portal/withdrawals',
            method: 'POST',
            body: { amount: 1 },
            failOnStatusCode: false,
        }).then((response) => {
            expect([401, 403]).to.include(response.status);
        });
    });
});
