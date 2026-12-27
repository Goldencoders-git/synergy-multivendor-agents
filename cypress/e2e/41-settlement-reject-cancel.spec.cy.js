/**
 * E2E 41 — Settlement rejection and cancellation branches (WP10-2, R-05).
 *
 * Closes the documented browser gap for the settlement cancel/reject paths
 * (matrix ADM-24, X-07) using the existing network-free TestPaymentAdapter
 * and the isolated fixture from tests/live/settlement-fixture.php. No real
 * payment provider, credentials or network call is involved.
 *
 * Authoritative behaviour (SettlementVocabulary + SettlementService):
 *   - cancel is allowed from draft/calculated/reserved/failed/approved;
 *   - a ready_for_approval batch refuses cancel (`terminal_state`) and is
 *     rejected only with a durable reason (`rejectBatch`), which releases
 *     the reservations and makes the obligation re-eligible;
 *   - cancelled is terminal; repeated cancel is an idempotent replay
 *     (`already_cancelled`); a second reject is an invalid transition;
 *   - every route is admin-only.
 *
 * WP10-2-D01 / R-23 remediation: the admin UI no longer offers "Cancel batch"
 * on a ready_for_approval batch (the server refuses it with terminal_state),
 * and the reject confirmation requires a non-empty reason that is sent to
 * the reject route and persisted in the rejection record and history. The
 * second test verifies the corrected UI flow end to end and proves that a
 * terminal rejected batch cannot be approved, dispatched or rejected again.
 */

import { itE2e } from '../support/e2e-gate';

const FIXTURE = 'php tests/live/settlement-fixture.php';
const FIXTURE_PASSWORD = 'Sma-E2E-Fixture-#2026!';
const T = {
    createBatch: /ایجاد دسته|Create batch/,
    calc: /^محاسبه$|^Calculate$/,
    reserve: /^رزرو$|^Reserve$/,
    finalize: /نهایی‌سازی|Finalize/,
    approve: /^تأیید$|^Approve$/,
    reject: /^رد$|^Reject$/,
    cancel: /لغو دسته|Cancel batch/,
    dispatch: /ارسال پرداخت|Dispatch payment/,
    eligibilityCheck: /بررسی شرایط|Check eligibility/,
    title: /دستهٔ تسویه|Settlement batch/,
    rejectedInfo: /رد ثبت شده است|Rejection recorded/,
    cancelled: /لغوشده|Cancelled/,
    ready: /آمادهٔ تأیید|Ready for approval/,
    noActions: /برای این وضعیت اقدامی موجود نیست|This state has no available action/,
};

function php(command) {
    return cy.exec(command, { timeout: 180000, failOnNonZeroExit: true });
}

function logOut() {
    cy.clearAllCookies();
    cy.clearAllLocalStorage();
    cy.clearAllSessionStorage();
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

function expectStatus(regex) {
    cy.contains('h4', T.title, { timeout: 120000 })
        .parent()
        .parent()
        .invoke('text')
        .should('match', regex);
}

function openSettlement() {
    cy.session('admin', () => cy.wpAdminLogin());
    cy.visit('/wp-admin/admin.php?page=synergy-systems#/settlement');
    cy.get('#sma-admin-root', { timeout: 60000 }).should('exist');
    cy.get('[data-testid="settlement-create-batch"]', { timeout: 120000 }).should('be.visible');
}

function createBatchViaUi({ party, obligation }) {
    const key = 'e2e-rejcancel-' + Date.now();
    cy.get('[data-testid="settlement-create-batch"]').click();
    cy.get('[role="dialog"]', { timeout: 30000 }).should('be.visible');
    cy.get('[role="dialog"] [role="combobox"]').first().click({ force: true });
    cy.get('li[data-value="affiliate"]', { timeout: 30000 }).click({ force: true });
    cy.get('[role="dialog"] input[data-testid="batch-beneficiary"]').clear().type(String(party));
    cy.get('[role="dialog"] input[data-testid="batch-currency"]').clear().type('IRR');
    cy.get('[role="dialog"] input[data-testid="batch-obligations"]').clear().type(String(obligation));
    cy.get('[role="dialog"] input[data-testid="batch-key"]').clear().type(key);

    cy.intercept('POST', '**/sma-commercial/v1/settlement/batches').as('createBatch');
    cy.get('[data-testid="batch-submit"]').click();
    return cy.wait('@createBatch', { timeout: 120000 }).then((interception) => {
        expect(interception.response.statusCode, 'batch create accepted').to.eq(200);
        expect(interception.response.body.action, 'batch created').to.eq('created');
        expect(interception.response.body.batch, 'batch id').to.be.a('number');
        return { batchId: interception.response.body.batch, key };
    });
}

function openBatchFromList(batchId) {
    cy.visit('/wp-admin/admin.php?page=synergy-systems#/settlement/' + batchId);
    cy.get('#sma-admin-root', { timeout: 60000 }).should('exist');
    cy.contains('h4', T.title, { timeout: 120000 }).should('contain', '#' + batchId);
}

function runAction(alias, urlPart, buttonRegex, expectedStatus) {
    cy.intercept('POST', '**/sma-commercial/v1/settlement/batches/*/' + urlPart).as(alias);
    cy.contains('button', buttonRegex, { timeout: 120000 }).should('be.visible').click();
    cy.get('[data-testid="settlement-confirm"]', { timeout: 30000 }).should('be.visible').click();
    return cy.wait('@' + alias, { timeout: 120000 }).then((interception) => {
        expect(interception.response.statusCode, urlPart + ' status').to.eq(expectedStatus);
        return interception.response.body;
    });
}

function confirmUiAction(alias, urlPart, buttonRegex) {
    cy.intercept('POST', '**/sma-commercial/v1/settlement/batches/*/' + urlPart).as(alias);
    cy.contains('button', buttonRegex, { timeout: 120000 }).should('be.visible').click();
    cy.get('[role="dialog"]', { timeout: 30000 }).should('be.visible');
    cy.get('[data-testid="settlement-confirm"]', { timeout: 30000 }).should('be.visible').click();
    return cy.wait('@' + alias, { timeout: 120000 }).then((interception) => ({
        status: interception.response.statusCode,
        body: interception.response.body,
    }));
}

function fixtureNew() {
    return php(FIXTURE + ' new').then(({ stdout }) => {
        const match = String(stdout).match(/order=(\d+)\s+obligation=(\d+)\s+amount=([0-9.]+)\s+party=(\d+)/);
        expect(match, 'fixture output: ' + stdout).to.not.eq(null);
        return { order: Number(match[1]), obligation: Number(match[2]), amount: Number(match[3]), party: Number(match[4]) };
    });
}

function verifyBatch(batchId) {
    return php(FIXTURE + ' verify ' + batchId).then(({ stdout }) => JSON.parse(stdout));
}

function eligibility(win, obligation) {
    return adminFetch(win, '/wp-json/sma-commercial/v1/settlement/eligibility?obligation=' + Number(obligation) + '&currency=IRR');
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

describe('settlement rejection and cancellation branches', () => {
    beforeEach(() => {
        Cypress.config('pageLoadTimeout', 360000);
        Cypress.config('defaultCommandTimeout', 60000);
        Cypress.config('requestTimeout', 120000);
        Cypress.config('responseTimeout', 120000);
    });

    afterEach(() => {
        // Keep the inert default: no scripted payment outcome between tests.
        php(FIXTURE + ' set-outcome clear');
    });

    itE2e('cancelling a draft batch through the real UI releases the obligation, keeps immutable data and history, and is terminal/idempotent', () => {
        let fx;
        let created;
        let auditBefore;

        logOut();
        openSettlement();
        cy.then(() => fixtureNew()).then((data) => {
            fx = data;
            return createBatchViaUi(fx);
        }).then((result) => {
            created = result.batchId;
            openBatchFromList(created);
            expectStatus(/پیش‌نویس|Draft/);
            cy.contains(/این دسته هنوز تخصیصی ندارد|This batch has no allocation yet/).should('be.visible');

            // Stored batch identity fields before the cancel.
            return cy.window().then((win) => adminFetch(win, '/wp-json/sma-commercial/v1/settlement/batches/' + created));
        }).then(({ status, body }) => {
            expect(status, 'batch detail readable').to.eq(200);
            expect(Number(body.batch.beneficiary), 'beneficiary stored').to.eq(fx.party);
            expect(body.batch.beneficiaryType, 'beneficiary type').to.eq('affiliate');
            expect(body.batch.currency, 'currency').to.eq('IRR');
            auditBefore = body.batch.history.length;

            // Cancel through the real UI button + confirmation dialog.
            return confirmUiAction('cancelDraft', 'cancel', T.cancel);
        }).then(({ status, body }) => {
            expect(status, 'draft cancel accepted').to.eq(200);
            expect(body.action, 'cancel action').to.eq('cancelled');
            expectStatus(T.cancelled);
            cy.contains(T.noActions, { timeout: 60000 }).should('be.visible');

            // Persistence after a full page reload.
            cy.reload();
            cy.get('#sma-admin-root', { timeout: 60000 }).should('exist');
            expectStatus(T.cancelled);
            cy.contains(T.noActions, { timeout: 60000 }).should('be.visible');

            // Server truth: terminal, released allocation, preserved amount
            // and beneficiary, no payment, no payout Journal entry.
            return verifyBatch(created);
        }).then((v) => {
            expect(v.batch.status, 'cancelled persisted').to.eq('cancelled');
            expect(Number(v.batch.beneficiary), 'beneficiary immutable').to.eq(fx.party);
            expect(v.batch.rejection || {}, 'no rejection record on a plain cancel').to.satisfy((v) => v == null || (Array.isArray(v) ? v.length === 0 : Object.keys(v).length === 0));
            expect(v.allocations.length, 'draft batch has no allocation before cancel').to.eq(0);
            expect(v.payment, 'no payment record').to.eq(null);
            expect(v.journal, 'no payout Journal entry').to.eq(0);
            const history = v.batch.history;
            expect(history.length, 'history appended once').to.be.greaterThan(auditBefore);
            expect(history.map((h) => h.to), 'history ends on cancelled').to.include('cancelled');
            const last = history[history.length - 1];
            expect(last.to, 'last transition').to.eq('cancelled');
            expect(last.action, 'cancel note recorded').to.eq('batch_cancelled');
            expect(Number(last.actor), 'actor recorded').to.be.greaterThan(0);
            auditBefore = history.length;

            // The released obligation is eligible for a NEW batch again.
            return cy.window().then((win) => eligibility(win, fx.obligation));
        }).then(({ status, body }) => {
            expect(status, 'eligibility read').to.eq(200);
            expect(body.eligible, 'obligation re-eligible after cancel').to.eq(true);
            expect(body.blockers || [], 'no blockers after cancel').to.not.include('already_in_active_batch');

            // Idempotent replay: a repeated cancel answers already_cancelled
            // and writes no new history entry, payment or Journal entry.
            return cy.window().then((win) =>
                adminFetch(win, '/wp-json/sma-commercial/v1/settlement/batches/' + created + '/cancel', {
                    method: 'POST',
                    body: JSON.stringify({}),
                })
            );
        }).then(({ status, body }) => {
            expect(status, 'repeated cancel replay accepted').to.eq(200);
            expect(body.action, 'idempotent replay').to.eq('already_cancelled');
            return verifyBatch(created);
        }).then((v) => {
            expect(v.batch.status, 'still cancelled').to.eq('cancelled');
            expect(v.batch.history.length, 'no extra history entry on replay').to.eq(auditBefore);
            expect(v.journal, 'still no payout Journal entry').to.eq(0);
            expect(v.payment, 'still no payment record').to.eq(null);
        });
    });

    itE2e('a ready_for_approval batch: UI offers no cancel, requires a rejection reason, records actor/reason/history, releases the obligation and refuses execution', () => {
        let fx;
        let created;
        const reason = 'E2E WP10-2 D01 UI rejection reason';

        logOut();
        openSettlement();
        cy.then(() => fixtureNew()).then((data) => {
            fx = data;
            return createBatchViaUi(fx);
        }).then((result) => {
            created = result.batchId;
            openBatchFromList(created);
        });

        runAction('calcReady', 'calculate', T.calc, 200);
        runAction('reserveReady', 'reserve', T.reserve, 200);
        runAction('finalizeReady', 'finalize', T.finalize, 200);
        expectStatus(T.ready);

        // Approval and execution stay separate: dispatch is not offered yet.
        cy.contains('button', T.dispatch).should('not.exist');

        // D01 fix: cancel is not offered in ready state (server refuses it).
        cy.contains('button', T.cancel).should('not.exist');
        cy.contains('button', T.approve, { timeout: 120000 }).should('be.visible');

        // D01 fix: reject opens a dialog that requires a non-empty reason and
        // sends it to the reject route.
        cy.intercept('POST', '**/sma-commercial/v1/settlement/batches/*/reject').as('rejectUi');
        cy.contains('button', T.reject, { timeout: 120000 }).should('be.visible').click();
        cy.get('[role="dialog"]', { timeout: 30000 }).should('be.visible');
        cy.get('[data-testid="settlement-confirm"]').should('be.disabled');
        cy.get('[data-testid="settlement-reject-reason"]').clear().type(reason);
        cy.get('[data-testid="settlement-confirm"]').should('not.be.disabled').click();
        cy.wait('@rejectUi', { timeout: 120000 }).then((interception) => {
            expect(interception.request.body && interception.request.body.reason, 'reason sent by UI').to.eq(reason);
            expect(interception.response.statusCode, 'UI reject accepted').to.eq(200);
            expect(interception.response.body.action, 'reject action').to.eq('rejected');
        });
        expectStatus(T.cancelled);
        cy.contains(T.rejectedInfo, { timeout: 60000 }).should('be.visible');
        cy.contains(T.noActions, { timeout: 60000 }).should('be.visible');

        // Persistence after a full page reload.
        cy.reload();
        cy.get('#sma-admin-root', { timeout: 60000 }).should('exist');
        expectStatus(T.cancelled);
        cy.contains(T.rejectedInfo, { timeout: 60000 }).should('be.visible');

        // Server truth: rejection record has actor/reason/decision, history
        // has the reason, allocation released, amount immutable, no payment.
        cy.then(() => verifyBatch(created)).then((v) => {
            expect(v.batch.status, 'cancelled persisted').to.eq('cancelled');
            expect(v.batch.rejection && v.batch.rejection.decision, 'rejection decision').to.eq('rejected');
            expect(v.batch.rejection && v.batch.rejection.reason, 'durable reason').to.eq(reason);
            expect(v.batch.rejection && Number(v.batch.rejection.by), 'actor recorded').to.be.greaterThan(0);
            expect(v.batch.approval || {}, 'no approval recorded').to.satisfy((a) => a == null || (Array.isArray(a) ? a.length === 0 : Object.keys(a).length === 0));
            expect(v.allocations.length, 'one allocation').to.eq(1);
            expect(v.allocations[0].state, 'allocation released').to.eq('released');
            expect(v.allocations[0].amount, 'amount immutable').to.eq('25.00');
            expect(v.payment, 'no payment record').to.eq(null);
            expect(v.journal, 'no payout Journal entry').to.eq(0);
            const history = v.batch.history;
            const last = history[history.length - 1];
            expect(last.to, 'history ends on cancelled').to.eq('cancelled');
            expect(last.action, 'rejection reason in history').to.eq('rejected:' + reason);
            expect(Number(last.actor), 'history actor recorded').to.be.greaterThan(0);
        });

        // Released obligation is re-eligible for a NEW batch.
        cy.window().then((win) => eligibility(win, fx.obligation)).then(({ status, body }) => {
            expect(status).to.eq(200);
            expect(body.eligible, 'obligation re-eligible after rejection').to.eq(true);
            expect(body.blockers || [], 'no active-batch blocker').to.not.include('already_in_active_batch');
        });

        // Repeat reject is refused; approve and dispatch of the terminal
        // batch are refused and create no payment or Journal entry.
        cy.window().then((win) => adminFetch(win, '/wp-json/sma-commercial/v1/settlement/batches/' + created + '/reject', {
            method: 'POST',
            body: JSON.stringify({ reason: 'duplicate reject' }),
        }).then((res) => {
            expect(res.status, 'repeat reject refused').to.eq(422);
            expect(res.body && res.body.data && res.body.data.code_detail, 'typed invalid transition').to.eq('invalid_status_transition');
            return adminFetch(win, '/wp-json/sma-commercial/v1/settlement/batches/' + created + '/approve', { method: 'POST', body: JSON.stringify({}) });
        }).then((res) => {
            expect(res.status, 'approve on rejected batch refused').to.be.within(400, 499);
            return adminFetch(win, '/wp-json/sma-commercial/v1/settlement/batches/' + created + '/payment/dispatch', { method: 'POST', body: JSON.stringify({}) });
        }).then((res) => {
            expect(res.status, 'dispatch on rejected batch refused').to.be.within(400, 499);
            return verifyBatch(created);
        })).then((v) => {
            expect(v.batch.status, 'still cancelled').to.eq('cancelled');
            expect(v.batch.rejection.reason, 'original reason preserved').to.eq(reason);
            expect(v.payment, 'still no payment record').to.eq(null);
            expect(v.journal, 'still no payout Journal entry').to.eq(0);
        });
    });

    itE2e('a ready batch is rejected through the documented API with a durable reason; rejection releases the obligation and a repeat is refused', () => {
        let fx;
        let created;
        const reason = 'E2E WP10-2 rejection reason';

        logOut();
        openSettlement();
        cy.then(() => fixtureNew()).then((data) => {
            fx = data;
            return createBatchViaUi(fx);
        }).then((result) => {
            created = result.batchId;
            openBatchFromList(created);
        });

        runAction('calcReject', 'calculate', T.calc, 200);
        runAction('reserveReject', 'reserve', T.reserve, 200);
        runAction('finalizeReject', 'finalize', T.finalize, 200);
        expectStatus(T.ready);

        // An empty reason is refused and changes nothing.
        cy.window().then((win) =>
            adminFetch(win, '/wp-json/sma-commercial/v1/settlement/batches/' + created + '/reject', {
                method: 'POST',
                body: JSON.stringify({ reason: '' }),
            })
        ).then(({ status, body }) => {
            expect(status, 'empty reason refused').to.eq(422);
            expect(body && body.data && body.data.code_detail, 'typed reason refusal').to.eq('invalid_reason');
            return verifyBatch(created);
        }).then((v) => {
            expect(v.batch.status, 'still ready after empty-reason refusal').to.eq('ready_for_approval');
            expect(v.batch.rejection || {}, 'no rejection recorded yet').to.satisfy((v) => v == null || (Array.isArray(v) ? v.length === 0 : Object.keys(v).length === 0));

            // Typecast/injected fields cannot change amount or beneficiary:
            // only the durable reason is read by the documented contract.
            return cy.window().then((win) =>
                adminFetch(win, '/wp-json/sma-commercial/v1/settlement/batches/' + created + '/reject', {
                    method: 'POST',
                    body: JSON.stringify({
                        reason,
                        amount: 999999,
                        beneficiary: 1,
                        currency: 'USD',
                        decision: 'approved',
                    }),
                })
            );
        }).then(({ status, body }) => {
            expect(status, 'reject accepted').to.eq(200);
            expect(body.action, 'reject action').to.eq('rejected');

            // Persistence + rejection outcome on the real admin screen.
            cy.reload();
            cy.get('#sma-admin-root', { timeout: 60000 }).should('exist');
            expectStatus(T.cancelled);
            cy.contains(T.rejectedInfo, { timeout: 60000 }).should('be.visible');
            cy.contains(T.noActions, { timeout: 60000 }).should('be.visible');
            return verifyBatch(created);
        }).then((v) => {
            expect(v.batch.status, 'rejected batch is cancelled (terminal)').to.eq('cancelled');
            expect(Number(v.batch.beneficiary), 'beneficiary immutable').to.eq(fx.party);
            expect(v.batch.beneficiaryType, 'beneficiary type immutable').to.eq('affiliate');
            expect(v.batch.currency, 'currency immutable').to.eq('IRR');
            expect(v.batch.rejection && v.batch.rejection.decision, 'rejection decision recorded').to.eq('rejected');
            expect(v.batch.rejection && v.batch.rejection.reason, 'durable reason recorded').to.eq(reason);
            expect(v.batch.rejection && Number(v.batch.rejection.by), 'approver recorded').to.be.greaterThan(0);
            expect(v.batch.approval || {}, 'no approval recorded').to.satisfy((v) => v == null || (Array.isArray(v) ? v.length === 0 : Object.keys(v).length === 0));
            expect(v.allocations.length, 'one allocation').to.eq(1);
            expect(v.allocations[0].state, 'allocation released').to.eq('released');
            expect(v.allocations[0].amount, 'amount immutable').to.eq('25.00');
            expect(v.payment, 'no payment record').to.eq(null);
            expect(v.journal, 'no payout Journal entry').to.eq(0);
            const history = v.batch.history;
            const last = history[history.length - 1];
            expect(last.to, 'history records cancelled').to.eq('cancelled');
            expect(last.action, 'rejection reason in history').to.eq('rejected:' + reason);
            expect(history.map((h) => h.to), 'full lifecycle preserved').to.include.members([
                'calculated',
                'reserved',
                'ready_for_approval',
                'cancelled',
            ]);

            // Released obligation is re-eligible for a NEW batch.
            return cy.window().then((win) => eligibility(win, fx.obligation));
        }).then(({ status, body }) => {
            expect(status).to.eq(200);
            expect(body.eligible, 'obligation re-eligible after rejection').to.eq(true);
            expect(body.blockers || [], 'no active-batch blocker').to.not.include('already_in_active_batch');

            // Repeated reject: invalid transition, no extra history entry.
            return cy.window().then((win) =>
                adminFetch(win, '/wp-json/sma-commercial/v1/settlement/batches/' + created + '/reject', {
                    method: 'POST',
                    body: JSON.stringify({ reason: 'duplicate reject' }),
                })
            );
        }).then(({ status, body }) => {
            expect(status, 'repeat reject refused').to.eq(422);
            expect(body && body.data && body.data.code_detail, 'typed invalid transition').to.eq('invalid_status_transition');
            return verifyBatch(created);
        }).then((v) => {
            expect(v.batch.status, 'still cancelled').to.eq('cancelled');
            expect(v.batch.rejection.reason, 'original reason preserved').to.eq(reason);
            expect(v.journal, 'still no payout Journal entry').to.eq(0);
            expect(v.payment, 'still no payment record').to.eq(null);
        });
    });

    itE2e('non-administrators and guests are refused rejection and cancellation routes without any state change', () => {
        // Guest: 401 on the protected settlement routes.
        logOut();
        cy.request({
            method: 'POST',
            url: '/wp-json/sma-commercial/v1/settlement/batches/1/cancel',
            body: {},
            failOnStatusCode: false,
        }).then((response) => {
            expect(response.status, 'guest cancel refused').to.eq(401);
        });
        cy.request({
            method: 'POST',
            url: '/wp-json/sma-commercial/v1/settlement/batches/1/reject',
            body: { reason: 'guest' },
            failOnStatusCode: false,
        }).then((response) => {
            expect(response.status, 'guest reject refused').to.eq(401);
        });

        // Representative: 403 on the admin settlement routes.
        loginAs('sma_e2e_mapped_rep');
        cy.visit('/my-account/synergy-portal/');
        cy.window().then((win) =>
            win.fetch('/wp-admin/admin-ajax.php?action=rest-nonce', { credentials: 'same-origin' })
                .then((res) => res.text())
                .then((nonce) => {
                    const headers = {
                        'Content-Type': 'application/json',
                        'X-WP-Nonce': String(nonce || '').trim(),
                    };
                    const call = (path, body) => win.fetch(path, {
                        method: 'POST',
                        credentials: 'same-origin',
                        headers,
                        body: JSON.stringify(body),
                    }).then(async (res) => ({ status: res.status, body: await res.json().catch(() => null) }));
                    return call('/wp-json/sma-commercial/v1/settlement/batches/1/cancel', {})
                        .then((cancel) => {
                            expect(cancel.status, 'Representative cancel refused').to.eq(403);
                            return call('/wp-json/sma-commercial/v1/settlement/batches/1/reject', { reason: 'representative' });
                        });
                })
        ).then(({ status }) => {
            expect(status, 'Representative reject refused').to.eq(403);
        });
    });
});
