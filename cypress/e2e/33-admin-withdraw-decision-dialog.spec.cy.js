/**
 * E2E 33 — Administrator withdrawal decision dialog (real admin UI).
 *
 * Closes the remaining withdrawal UI gap: the Representative submits through
 * the portal, the Site Administrator approves one request and rejects another
 * with a reason through the ACTUAL admin dialog (#/withdraws), and the
 * Representative sees both outcomes in the portal. The amount and owner stay
 * immutable; the dialog has no amount or owner control and the server refuses
 * an injected amount.
 *
 * Fixture: sma_e2e_mapped_rep has a withdrawable balance of 100
 * (tests/live/verification-fixture.php seed). Test records use the
 * `SMA E2E withdraw` prefix and are reset by seed/delete.
 */

import { itE2e } from '../support/e2e-gate';

const FIXTURE_PASSWORD = 'Sma-E2E-Fixture-#2026!';
const DESC_APPROVE = 'SMA E2E withdraw dialog approve';
const DESC_REJECT = 'SMA E2E withdraw dialog reject';
const DESC_IMMUTABLE = 'SMA E2E withdraw dialog immutable';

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

function submitRequest(win, amount, description) {
    return portalRest(win, '/wp-json/sma-commercial/v1/portal/withdrawals', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ amount: String(amount), description }),
    });
}

function openDecisionDialog(description, id) {
    cy.get('[role="grid"]', { timeout: 40000 }).should('exist');
    cy.contains('.MuiDataGrid-row', description, { timeout: 40000 })
        .should('exist')
        .within(() => {
            cy.get('[data-testid="withdraw-change-' + id + '"]').click({ force: true });
        });
    cy.get('[role="dialog"]', { timeout: 20000 }).should('exist');
}

function chooseStatus(value) {
    cy.get('[role="dialog"] [role="combobox"]').click({ force: true });
    cy.get('li[data-value="' + value + '"]', { timeout: 15000 }).click({ force: true });
}

function confirmDecision() {
    cy.intercept('POST', '**/sma-admin/v1/withdraws/*/status').as('decisionWrite');
    cy.get('[data-testid="withdraw-decision-confirm"]').click({ force: true });
    cy.wait('@decisionWrite', { timeout: 60000 }).then((interception) => {
        expect(interception.response.statusCode, 'the admin decision write is accepted').to.eq(200);
    });
    cy.get('[role="dialog"]', { timeout: 30000 }).should('not.exist');
}

describe('administrator withdrawal decision dialog — real admin UI', () => {
    beforeEach(() => {
        Cypress.config('pageLoadTimeout', 120000);
    });

    itE2e('the administrator approves one request and rejects another with a reason; the Representative sees both in the portal', () => {
        let approveId = 0;
        let rejectId = 0;

        loginAs('sma_e2e_mapped_rep');
        cy.visit('/my-account/synergy-portal/');
        cy.get('[data-testid="portal-shell"]', { timeout: 40000 }).should('exist');

        cy.window().then((win) => {
            return submitRequest(win, '2', DESC_APPROVE).then((approve) => {
                expect(approve.status, 'the portal accepts the approved-case request').to.eq(201);
                approveId = approve.body.item.id;
                return submitRequest(win, '1', DESC_REJECT);
            });
        }).then((reject) => {
            expect(reject.status, 'the portal accepts the rejected-case request').to.eq(201);
            rejectId = reject.body.item.id;
            expect(approveId).to.be.greaterThan(0);
            expect(rejectId).to.be.greaterThan(0);
        });

        cy.clearAllCookies();
        cy.clearAllLocalStorage();
        cy.session('admin', () => cy.wpAdminLogin());
        cy.visitAdminApp('#/withdraws');

        // Approve through the real dialog.
        cy.then(() => {
            openDecisionDialog(DESC_APPROVE, approveId);
            chooseStatus('2');
            confirmDecision();
        });

        // Reject the other request with a reason through the real dialog.
        cy.then(() => {
            openDecisionDialog(DESC_REJECT, rejectId);
            chooseStatus('4');
            cy.get('[data-testid="withdraw-decision-reason"]').clear({ force: true }).type('SMA E2E admin dialog rejection', { force: true });
            confirmDecision();
        });

        // Server state: statuses and decision metadata recorded; amounts/owners unchanged.
        cy.window().then((win) => adminCall(win, '/withdraws?status=2&per_page=50')).then(({ status, body }) => {
            expect(status, 'the admin list read succeeds').to.eq(200);
            const approved = (body.items || []).find((row) => Number(row.id) === approveId);
            expect(approved, 'the approved request is listed').to.be.an('object');
            expect(Number(approved.status), 'the approved request has status 2').to.eq(2);
            expect(Number(approved.amount), 'the amount is unchanged').to.eq(2);
        });

        cy.window().then((win) => adminCall(win, '/withdraws?status=4&per_page=50')).then(({ status, body }) => {
            expect(status, 'the admin list read succeeds').to.eq(200);
            const rejected = (body.items || []).find((row) => Number(row.id) === rejectId);
            expect(rejected, 'the rejected request is listed').to.be.an('object');
            expect(Number(rejected.status), 'the rejected request has status 4').to.eq(4);
            expect(Number(rejected.amount), 'the amount is unchanged').to.eq(1);
            expect(rejected.decision && rejected.decision.reason, 'the rejection reason is recorded').to.eq('SMA E2E admin dialog rejection');
            expect(Array.isArray(rejected.history) && rejected.history.length, 'decision history is recorded').to.be.greaterThan(0);
        });

        // The Representative sees both outcomes in the portal.
        cy.clearAllCookies();
        cy.clearAllLocalStorage();
        loginAs('sma_e2e_mapped_rep');
        cy.visit('/my-account/synergy-portal/');
        cy.get('[data-testid="portal-nav-withdrawals"]', { timeout: 40000 }).click({ force: true });
        cy.get('[data-testid="portal-withdrawals"]', { timeout: 40000 }).should('exist');
        cy.then(() => {
            cy.get('[data-testid="portal-withdrawals-status-' + approveId + '"]', { timeout: 30000 }).should('contain', 'تأییدشده');
            cy.get('[data-testid="portal-withdrawals-status-' + rejectId + '"]').should('contain', 'ردشده');
            cy.get('[data-testid="portal-withdrawals-reason-' + rejectId + '"]').should('contain', 'SMA E2E admin dialog rejection');
            cy.get('[data-testid="portal-withdrawals-amount-' + approveId + '"]').should('exist');
        });
    });

    itE2e('the dialog has no amount or owner control and the server refuses an injected amount', () => {
        let requestId = 0;

        loginAs('sma_e2e_mapped_rep');
        cy.visit('/my-account/synergy-portal/');
        cy.get('[data-testid="portal-shell"]', { timeout: 40000 }).should('exist');
        cy.window().then((win) => submitRequest(win, '1', DESC_IMMUTABLE)).then((created) => {
            expect(created.status, 'the portal accepts the request').to.eq(201);
            requestId = created.body.item.id;
            expect(requestId).to.be.greaterThan(0);
        });

        cy.clearAllCookies();
        cy.clearAllLocalStorage();
        cy.session('admin', () => cy.wpAdminLogin());
        cy.visitAdminApp('#/withdraws');

        cy.then(() => {
            openDecisionDialog(DESC_IMMUTABLE, requestId);
            cy.get('[role="dialog"]').then(($dialog) => {
                const labels = Array.from($dialog[0].querySelectorAll('label')).map((el) => el.textContent || '');
                const inputs = Array.from($dialog[0].querySelectorAll('input, textarea'));
                expect(inputs.length, 'the dialog has a status select and a reason field').to.be.at.least(2);
                // No amount or owner input is offered in the decision dialog.
                expect(inputs.some((el) => el.getAttribute('data-testid') === 'withdraw-decision-amount')).to.eq(false);
                expect(labels.some((text) => /amount|مبلغ/i.test(text) && !/reason|دلیل/i.test(text)), 'no amount field label').to.eq(false);
            });
            cy.get('[role="dialog"]').find('button').first().click({ force: true });
            cy.get('[role="dialog"]').should('not.exist');
        });

        // Direct manipulation attempts are refused; the record stays Submitted.
        cy.window().then((win) => adminCall(win, '/withdraws/' + requestId, {
            method: 'POST',
            body: JSON.stringify({ status: 2, amount: 99 }),
        })).then(({ status, body }) => {
            expect(status, 'an amount injection is refused').to.eq(400);
            expect(body && body.code, 'the refusal names the immutable field').to.eq('sma_admin_rest_withdraw_immutable');
            return cy.window().then((win) => adminCall(win, '/withdraws/' + requestId, {
                method: 'POST',
                body: JSON.stringify({ status: 2, owner: 1 }),
            }));
        }).then(({ status, body }) => {
            expect(status, 'an owner injection is refused').to.eq(400);
            expect(body && body.code).to.eq('sma_admin_rest_withdraw_immutable');
            return cy.window().then((win) => adminCall(win, '/withdraws?status=1&per_page=50'));
        }).then(({ status, body }) => {
            expect(status).to.eq(200);
            const row = (body.items || []).find((item) => Number(item.id) === requestId);
            expect(row, 'the request is still Submitted after the refused edits').to.be.an('object');
            expect(Number(row.amount), 'the amount is still 1').to.eq(1);
        });
    });
});
