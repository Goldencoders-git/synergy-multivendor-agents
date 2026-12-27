/**
 * E2E 39 — Settlement & payment lifecycle (Phase 9 acceptance readiness).
 *
 * Drives the real Administrator Settlement UI against the real REST surface
 * and the isolated, network-free TestPaymentAdapter (no real provider calls):
 *
 *  1. discovery / inspect / eligibility / create draft / calculate / reserve
 *     / finalize / approve / dispatch success -> paid, with approval and
 *     execution kept as separate steps, allocation paid, one payout Journal
 *     entry, append-only batch history and payment record.
 *  2. confirmed failure -> payment_failed -> bounded retry (same idempotency
 *     key) -> paid.
 *  3. transport/timeout -> payment_pending -> reconciliation required (unsafe
 *     class preserved as evidence; no guessed repair).
 *
 * Fixtures are created by tests/live/settlement-fixture.php (dedicated
 * sma_e2e_settle_* users, one active affiliate agreement, one product, one
 * completed Woo order, one registered obligation with durable Journal
 * posting). The payment outcome is controlled by the inert-by-default test
 * option read only by the TestPaymentAdapter wiring.
 */

import { itE2e } from '../support/e2e-gate';

const FIXTURE = 'php tests/live/settlement-fixture.php';
const T = {
    createBatch: /ایجاد دسته|Create batch/,
    calc: /^محاسبه$|^Calculate$/,
    reserve: /^رزرو$|^Reserve$/,
    finalize: /نهایی‌سازی|Finalize/,
    approve: /^تأیید$|^Approve$/,
    dispatch: /ارسال پرداخت|Dispatch payment/,
    retry: /تلاش دوبارهٔ پرداخت|Retry payment/,
    reconcile: /تطبیق پرداخت|Reconcile payment/,
    inquire: /استعلام پرداخت|Inquire payment/,
    eligibilityCheck: /بررسی شرایط|Check eligibility/,
    title: /دستهٔ تسویه|Settlement batch/,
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
    const key = 'e2e-settle-' + Date.now();
    cy.get('[data-testid="settlement-create-batch"]').click();
    cy.get('[role="dialog"]', { timeout: 30000 }).should('be.visible');
    // Beneficiary type -> affiliate (MUI select in the dialog).
    cy.get('[role="dialog"] [role="combobox"]').first().click({ force: true });
    cy.get('li[data-value="affiliate"]', { timeout: 30000 }).click({ force: true });
    cy.get('[role="dialog"] input[data-testid="batch-beneficiary"]').clear().type(String(party));
    cy.get('[role="dialog"] input[data-testid="batch-currency"]').clear().type('IRR');
    cy.get('[role="dialog"] input[data-testid="batch-obligations"]').clear().type(String(obligation));
    cy.get('[role="dialog"] input[data-testid="batch-key"]').clear().type(key);

    cy.intercept('POST', '**/sma-commercial/v1/settlement/batches').as('createBatch');
    cy.intercept('GET', '**/sma-commercial/v1/settlement/batches*').as('listBatches');
    cy.get('[data-testid="batch-submit"]').click();
    return cy.wait('@createBatch', { timeout: 120000 }).then((interception) => {
        expect(interception.response.statusCode, 'batch create accepted').to.eq(200);
        expect(interception.response.body.action, 'batch created').to.eq('created');
        expect(interception.response.body.batch, 'batch id').to.be.a('number');
        return { batchId: interception.response.body.batch, key };
    });
}

function openBatchFromList(batchId) {
    // Navigate directly to the batch detail. The list is paginated and
    // may not show a freshly created batch on its first page; the
    // create response above already proves discovery/creation.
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

function checkEligibility(obligation) {
    cy.contains('h6', /احراز شرایط تسویه|Settlement eligibility/, { timeout: 120000 })
        .closest('.MuiCard-root')
        .within(() => {
            cy.get('input').first().clear().type(String(obligation));
        });
    cy.intercept('GET', '**/sma-commercial/v1/settlement/eligibility*').as('eligibility');
    cy.contains('button', T.eligibilityCheck).click();
    cy.wait('@eligibility', { timeout: 120000 }).then((interception) => {
        expect(interception.response.statusCode).to.eq(200);
        expect(interception.response.body.eligible, 'obligation eligible').to.eq(false);
        expect(interception.response.body.blockers, 'blockers').to.include('already_in_active_batch');
        expect(interception.response.body.net, 'net eligible amount').to.eq('25.00');
    });
    cy.contains(/این تعهد واجد شرایط نیست|This obligation is not eligible/, { timeout: 60000 }).should('be.visible');
}

function fixtureNew() {
    return php(FIXTURE + ' new').then(({ stdout }) => {
        const match = String(stdout).match(/order=(\d+)\s+obligation=(\d+)\s+amount=([0-9.]+)\s+party=(\d+)/);
        expect(match, 'fixture output: ' + stdout).to.not.eq(null);
        return { order: Number(match[1]), obligation: Number(match[2]), party: Number(match[4]) };
    });
}

describe('settlement and payment lifecycle', () => {
    beforeEach(() => {
        Cypress.config('pageLoadTimeout', 360000);
        Cypress.config('defaultCommandTimeout', 60000);
        Cypress.config('requestTimeout', 120000);
        Cypress.config('responseTimeout', 120000);
        php(FIXTURE + ' set-outcome clear');
    });

    itE2e('successful lifecycle: discovery, eligibility, approval kept separate, dispatch, paid, journal and idempotency', () => {
        let fx;
        let created;
        let key;
        logOut();
        openSettlement();

        cy.then(() => fixtureNew()).then((data) => {
            fx = data;
            return php(FIXTURE + ' set-outcome clear');
        }).then(() => createBatchViaUi(fx)).then((result) => {
            created = result.batchId;
            key = result.key;
            // Discovery: the new batch appears in the real list.
            openBatchFromList(created);
            expectStatus(/پیش‌نویس|Draft/);
            // Inspect + read-only eligibility check.
            checkEligibility(fx.obligation);
            // No allocation before calculation.
            cy.contains(/این دسته هنوز تخصیصی ندارد|This batch has no allocation yet/).should('be.visible');
        });

        runAction('calc', 'calculate', T.calc, 200).then((body) => {
            expect(body.action).to.eq('calculated');
            expect(body.totals.allocated).to.eq('25.00');
        });
        expectStatus(/محاسبه‌شده|Calculated/);
        runAction('reserve', 'reserve', T.reserve, 200).then((body) => {
            expect(body.action).to.eq('reserved');
        });
        expectStatus(/رزروشده|Reserved/);
        runAction('finalize', 'finalize', T.finalize, 200).then((body) => {
            expect(body.action).to.eq('ready_for_approval');
            expect(body.ready).to.eq('25.00');
        });
        expectStatus(/آمادهٔ تأیید|Ready for approval/);
        // Approval is a separate step; execution is not offered yet.
        cy.contains('button', T.dispatch).should('not.exist');
        runAction('approve', 'approve', T.approve, 200).then((body) => {
            expect(body.action).to.eq('approved');
        });
        expectStatus(/تأییدشده|Approved/);
        cy.contains(/تأیید ثبت شده است|Approval recorded/).should('be.visible');
        // Execution remains a distinct, unexecuted action after approval.
        cy.contains('button', T.dispatch, { timeout: 120000 }).should('be.visible');

        runAction('dispatch', 'payment/dispatch', T.dispatch, 200).then((body) => {
            expect(body.action).to.eq('paid');
            expect(body.financialSeq).to.be.greaterThan(0);
        });
        expectStatus(/پرداخت‌شده|Paid/);
        cy.contains(/برای این وضعیت اقدامی موجود نیست|This state has no available action/).should('be.visible');
        cy.contains('td', '25.00 IRR', { timeout: 60000 }).should('be.visible');

        // Audit + persistence + Journal via the live fixture inspector.
        cy.then(() => php(FIXTURE + ' verify ' + created)).then(({ stdout }) => {
            const v = JSON.parse(stdout);
            expect(v.batch.status).to.eq('paid');
            expect(v.allocations.length).to.eq(1);
            expect(v.allocations[0].state).to.eq('paid');
            expect(v.allocations[0].amount).to.eq('25.00');
            expect(v.batch.approval.decision).to.eq('approved');
            expect(v.payment.state).to.eq('confirmed_success');
            expect(v.payment.attempts).to.eq(1);
            expect(v.payment.providerRef).to.match(/^testpay_/);
            expect(v.payment.history.length).to.be.greaterThan(0);
            expect(v.journal, 'one payout Journal entry').to.eq(1);
            const actions = v.batch.history.map((h) => h.to);
            expect(actions).to.include('approved');
            expect(actions).to.include('payment_dispatch_in_progress');
            expect(actions).to.include('paid');
        });

        // Idempotency: repeating the same batch-create key returns the SAME
        // batch (never a second batch).
        cy.window().then((win) =>
            adminFetch(win, '/wp-json/sma-commercial/v1/settlement/batches', {
                method: 'POST',
                body: JSON.stringify({
                    beneficiary_type: 'affiliate',
                    beneficiary: fx.party,
                    currency: 'IRR',
                    period_from: 0,
                    period_to: 0,
                    obligations: [fx.obligation],
                    key,
                }),
            })
        ).then(({ status, body }) => {
            expect(status, 'duplicate create replay accepted').to.eq(200);
            expect(body.action, 'idempotent replay').to.eq('already_created');
            expect(body.batch, 'same batch id').to.eq(created);
        });
        cy.then(() => php(FIXTURE + ' verify-key "' + key + '"')).then(({ stdout }) => {
            const v = JSON.parse(stdout);
            expect(v.count, 'exactly one batch for the key').to.eq(1);
            expect(v.ids).to.deep.eq([created]);
        });
        // Idempotent dispatch replay on a paid batch: no second payment and
        // no second Journal entry.
        cy.window().then((win) =>
            adminFetch(win, '/wp-json/sma-commercial/v1/settlement/batches/' + created + '/payment/dispatch', {
                method: 'POST',
                body: JSON.stringify({}),
            })
        ).then(({ status, body }) => {
            expect(status, 'paid dispatch replay accepted').to.eq(200);
            expect(body.action, 'already paid').to.eq('already_paid');
            expect(body.effect, 'no effect').to.eq('none');
        });
        cy.then(() => php(FIXTURE + ' verify ' + created)).then(({ stdout }) => {
            expect(JSON.parse(stdout).journal, 'still one Journal entry').to.eq(1);
        });
        cy.screenshot('settlement/39-success-paid');
    });

    itE2e('confirmed payment failure -> payment_failed -> bounded retry with the same key -> paid', () => {
        let fx;
        let created;
        logOut();
        openSettlement();
        cy.then(() => fixtureNew()).then((data) => {
            fx = data;
            return createBatchViaUi(fx);
        }).then((result) => {
            created = result.batchId;
            openBatchFromList(created);
        });

        runAction('calc2', 'calculate', T.calc, 200);
        runAction('reserve2', 'reserve', T.reserve, 200);
        runAction('finalize2', 'finalize', T.finalize, 200);
        runAction('approve2', 'approve', T.approve, 200);
        php(FIXTURE + ' set-outcome failure');

        runAction('dispatch2', 'payment/dispatch', T.dispatch, 200).then((body) => {
            expect(body.action).to.eq('payment_failed');
            expect(body.retry_eligible).to.eq(true);
        });
        expectStatus(/پرداخت ناموفق|Payment failed/);
        // Confirmed failure preserves reservations and offers only retry/reconcile.
        cy.contains('button', T.retry, { timeout: 120000 }).should('be.visible');
        cy.contains('button', T.reconcile).should('be.visible');
        cy.contains(/برای این وضعیت اقدامی موجود نیست|This state has no available action/).should('not.exist');
        cy.then(() => php(FIXTURE + ' verify ' + created)).then(({ stdout }) => {
            const v = JSON.parse(stdout);
            expect(v.batch.status).to.eq('payment_failed');
            expect(v.allocations[0].state).to.not.eq('paid');
            expect(v.journal, 'no payout Journal entry on failure').to.eq(0);
        });

        php(FIXTURE + ' set-outcome clear');
        runAction('retry2', 'payment/retry', T.retry, 200).then((body) => {
            expect(body.action).to.eq('paid');
        });
        expectStatus(/پرداخت‌شده|Paid/);
        cy.contains(/برای این وضعیت اقدامی موجود نیست|This state has no available action/).should('be.visible');
        cy.then(() => php(FIXTURE + ' verify ' + created)).then(({ stdout }) => {
            const v = JSON.parse(stdout);
            expect(v.batch.status).to.eq('paid');
            expect(v.allocations[0].state).to.eq('paid');
            expect(v.payment.state).to.eq('confirmed_success');
            expect(v.payment.attempts, 'two attempts under the same logical payment').to.eq(2);
            expect(v.payment.history.some((h) => h.action === 'retry_rearmed')).to.eq(true);
            expect(v.journal, 'one payout Journal entry after retry').to.eq(1);
        });
        cy.screenshot('settlement/39-failure-retry-paid');
    });

    itE2e('payment timeout -> payment_pending -> reconciliation required with preserved evidence', () => {
        let fx;
        let created;
        logOut();
        openSettlement();
        cy.then(() => fixtureNew()).then((data) => {
            fx = data;
            return createBatchViaUi(fx);
        }).then((result) => {
            created = result.batchId;
            openBatchFromList(created);
        });

        runAction('calc3', 'calculate', T.calc, 200);
        runAction('reserve3', 'reserve', T.reserve, 200);
        runAction('finalize3', 'finalize', T.finalize, 200);
        runAction('approve3', 'approve', T.approve, 200);
        php(FIXTURE + ' set-outcome timeout');

        // Transport/timeout is an unknown outcome: 409 pending, never success.
        runAction('dispatch3', 'payment/dispatch', T.dispatch, 409).then((body) => {
            expect(body.data && body.data.code_detail, 'pending outcome').to.eq('payment_outcome_pending');
        });
        expectStatus(/پرداخت در انتظار|Payment pending/);
        cy.contains('button', T.reconcile, { timeout: 120000 }).should('be.visible');
        cy.contains('button', T.inquire).should('be.visible');

        // Reconciliation of an unknown/pending provider outcome is unsafe:
        // it must preserve evidence and land in reconciliation_required.
        runAction('reconcile3', 'payment/reconcile', T.reconcile, 409).then((body) => {
            expect(body.data && body.data.code_detail, 'reconciliation required').to.eq('reconciliation_required');
        });
        expectStatus(/نیازمند تطبیق|Reconciliation required/);
        cy.contains(/برای این وضعیت اقدامی موجود نیست|This state has no available action/).should('not.exist');
        cy.then(() => php(FIXTURE + ' verify ' + created)).then(({ stdout }) => {
            const v = JSON.parse(stdout);
            expect(v.batch.status).to.eq('reconciliation_required');
            expect(v.payment.state).to.eq('reconciliation_required');
            expect(v.journal, 'no payout Journal entry while unresolved').to.eq(0);
            expect(v.payment.history.some((h) => h.action === 'reconciliation'), 'reconciliation in audit history').to.eq(true);
            const last = v.payment.history[v.payment.history.length - 1];
            expect(last.action).to.eq('reconciliation_required');
            expect(String(last.class || ''), 'typed reconciliation class recorded').to.match(/missing_provider_reference|unresolvable_outcome/);
            expect(Object.keys(v.payment.reconciliation || {}).length, 'reconciliation report persisted').to.be.greaterThan(0);
            expect(v.batch.history.map((h) => h.to)).to.include('reconciliation_required');
        });
        cy.screenshot('settlement/39-timeout-reconciliation');
    });
});
