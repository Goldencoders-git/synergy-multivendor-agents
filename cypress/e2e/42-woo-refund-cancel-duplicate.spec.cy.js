/**
 * E2E 42 — WooCommerce refund, cancellation and duplicate processing
 * (WP10-2, R-06).
 *
 * Uses the real WooCommerce order lifecycle and the real plugin services:
 * checkout through the test-only local SMA Test Gateway (inert unless the
 * fixture enables it), WooCommerce's `wc_create_refund` under the
 * Administrator identity, and duplicate delivery of the real WooCommerce
 * hooks (`woocommerce_order_status_changed`, `woocommerce_order_refunded`,
 * `woocommerce_update_order`). No real provider, credentials, network or
 * money movement is involved.
 *
 * Authoritative behaviour:
 *   - one order yields exactly one attribution and one commission obligation,
 *     even when completion/update events are delivered more than once;
 *   - cancelling an order that already has a commission obligation refuses
 *     the attribution void (fail closed: no status change, no data loss);
 *   - cancelling an order with no obligation voids the attribution;
 *   - a registered obligation under a refund stays `registered`, the
 *     attribution becomes `refund_observed`, one refund allocation and one
 *     `refund_processed` Journal entry are recorded, and a duplicate refund
 *     event adds nothing.
 *
 * Cleanup: only fixture-owned orders/users via `woo-checkout-fixture.php reset`.
 */

import { itE2e } from '../support/e2e-gate';

const FIXTURE = 'php tests/live/woo-checkout-fixture.php';
const CUSTOMER_PASSWORD = 'Sma-E2E-Fake-123!';

function php(command) {
    return cy.exec(command, { timeout: 180000, failOnNonZeroExit: true });
}

function logOut() {
    cy.clearAllCookies();
    cy.clearAllLocalStorage();
    cy.clearAllSessionStorage();
}

function customerLogin() {
    cy.session('checkout-customer', () => {
        cy.request('/wp-login.php');
        cy.request({
            method: 'POST',
            url: '/wp-login.php',
            form: true,
            body: {
                log: 'sma_e2e_checkout_customer',
                pwd: CUSTOMER_PASSWORD,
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

function completeCheckout(fx) {
    customerLogin();
    cy.visit('/?add-to-cart=' + fx.product, { timeout: 240000 });
    cy.get('body', { timeout: 120000 }).should('not.contain', 'Fatal error');
    cy.visit('/checkout/', { timeout: 240000 });
    cy.get('.wc-block-checkout', { timeout: 180000 }).should('exist');
    cy.contains('SMA Test Gateway', { timeout: 180000 }).should('be.visible');
    cy.get('body').then(($body) => {
        const email = $body.find('#email');
        if (email.length && !email.val()) {
            cy.get('#email').clear().type('sma_e2e_checkout_customer@example.test');
        }
    });
    cy.contains('label', 'SMA Test Gateway', { timeout: 60000 }).click();
    cy.get('body').then(($body) => {
        ['shipping', 'billing'].forEach((prefix) => {
            [
                ['first_name', 'SMA'],
                ['last_name', 'E2E'],
                ['email', 'sma_e2e_checkout_customer@example.test'],
            ].forEach(([field, value]) => {
                const sel = '#' + prefix + '-' + field;
                const $el = $body.find(sel);
                if ($el.length && $el.is(':visible') && !$el.prop('disabled')) {
                    cy.get(sel).clear({ force: true }).type(value, { force: true });
                }
            });
            const citySel = '#' + prefix + '-city';
            const $city = $body.find(citySel);
            if ($city.length && $city.is(':visible')) {
                if ($city.is('select')) {
                    cy.get(citySel).then(($sel) => {
                        const $opts = $sel.find('option').filter((i, e) => String(e.value || '') !== '');
                        const $tehran = $opts.filter((i, e) => (e.textContent || '').includes('تهران'));
                        const chosen = $tehran.length ? $tehran.eq(0) : $opts.eq(0);
                        cy.get(citySel).select(String(chosen.val()), { force: true });
                    });
                } else {
                    cy.get(citySel).clear({ force: true }).type('تهران', { force: true });
                }
            }
            const addrSel = '#' + prefix + '-address_1';
            if ($body.find(addrSel).length && $body.find(addrSel).is(':visible')) {
                cy.get(addrSel).clear({ force: true }).type('SMA E2E Test Address 1', { force: true });
            }
            const postSel = '#' + prefix + '-postcode';
            if ($body.find(postSel).length && $body.find(postSel).is(':visible')) {
                cy.get(postSel).clear({ force: true }).type('1234567890', { force: true });
            }
            const phoneSel = '#' + prefix + '-phone';
            if ($body.find(phoneSel).length && $body.find(phoneSel).is(':visible')) {
                cy.get(phoneSel).clear({ force: true }).type('09123456789', { force: true });
            }
        });
    });
    cy.get('button.wc-block-components-checkout-place-order-button', { timeout: 120000 })
        .should('be.visible')
        .click({ force: true });
    cy.location('href', { timeout: 180000 }).should('match', /order-received|order_id=/);
    return cy.location('href').then((href) => {
        const match = String(href).match(/order-received\/(\d+)/) || String(href).match(/order_id=(\d+)/);
        expect(match, 'order id in thank-you URL: ' + href).to.not.eq(null);
        return Number(match[1]);
    });
}

function inspect(orderId) {
    return php(FIXTURE + ' inspect ' + Number(orderId)).then(({ stdout }) => JSON.parse(stdout));
}

function rowForOrder(orderId) {
    cy.get('input[inputmode="numeric"]').first().clear().type(String(orderId));
    return cy.contains('[role="row"]', String(orderId), { timeout: 120000 });
}

describe('WooCommerce refund, cancellation and duplicate processing', () => {
    beforeEach(() => {
        Cypress.config('pageLoadTimeout', 240000);
        Cypress.config('defaultCommandTimeout', 60000);
        Cypress.config('responseTimeout', 120000);
        Cypress.config('requestTimeout', 120000);
    });

    after(() => {
        logOut();
        php(FIXTURE + ' reset');
    });

    itE2e('register, refund, and duplicate events: one attribution, one obligation, one allocation, one refund Journal entry', () => {
        let fx;
        let orderId = 0;
        let obligationId = 0;
        let refundId = 0;
        let before;

        logOut();
        php(FIXTURE + ' reset');
        php(FIXTURE + ' enable').then(({ stdout }) => {
            fx = JSON.parse(stdout);
            expect(fx.gateway).to.eq('sma_test_gateway');
            expect(fx.product).to.be.greaterThan(0);
            return completeCheckout(fx);
        }).then((id) => {
            orderId = id;
            return inspect(orderId);
        }).then((s) => {
            expect(s.order.status, 'checkout completed the order').to.eq('completed');
            expect(s.order.total, 'order total').to.eq('100');
            expect(s.attributions.length, 'one attribution').to.eq(1);
            expect(s.attributions[0].kind).to.eq('affiliate');
            expect(Number(s.attributions[0].party)).to.eq(fx.affiliate);
            expect(s.commissions.length, 'one commission obligation').to.eq(1);
            expect(Number(s.commissions[0].party)).to.eq(fx.affiliate);
            expect(Number(s.commissions[0].amount), 'commission 25').to.eq(25);
            expect(s.commissions[0].status, 'computed obligation').to.eq('calculated');
            expect(s.commissions[0].refundAlloc, 'no refund allocation yet').to.deep.eq([]);
            obligationId = Number(s.commissions[0].id);
            expect(s.journal[obligationId].registered, 'no registration Journal yet').to.eq(0);

            // Admin registers the obligation through the real UI.
            adminLogin();
            cy.visitAdminApp('#/commissions/obligations');
            cy.get('#sma-admin-root', { timeout: 60000 }).should('exist');
            rowForOrder(orderId).should('contain', String(fx.affiliate)).and('contain', 'calculated');
            cy.contains('button', /ثبت تعهد محاسبه‌شده|Register computed obligation/, { timeout: 60000 }).click();
            cy.get('[role="dialog"]', { timeout: 30000 }).should('be.visible');
            cy.get('[role="dialog"] input').first().clear().type(String(obligationId));
            cy.intercept('POST', '**/sma-commercial/v1/commissions/register').as('registerObligation');
            cy.get('[role="dialog"]').contains('button', /^تأیید$|^Confirm$/).click();
            cy.wait('@registerObligation', { timeout: 120000 }).then((interception) => {
                expect(interception.response.statusCode, 'registration accepted').to.eq(200);
                expect(interception.response.body.action, 'registered').to.eq('registered');
                expect(interception.response.body.financial_seq, 'Journal sequence').to.be.greaterThan(0);
            });
            cy.get('[role="dialog"]').should('not.exist');
            cy.contains('[role="row"]', String(orderId), { timeout: 120000 }).should('contain', 'registered');

            return inspect(orderId);
        }).then((s) => {
            expect(s.commissions[0].status, 'registered in storage').to.eq('registered');
            expect(s.commissions[0].financialSeq, 'Journal sequence stored').to.be.greaterThan(0);
            expect(s.journal[obligationId].registered, 'exactly one registration Journal entry').to.eq(1);
            expect(s.journal[obligationId].refund, 'no refund Journal yet').to.eq(0);
            before = s;

            // Duplicate completion event delivery + order update: must not
            // create a second attribution or obligation.
            return php(FIXTURE + ' redeliver-completed ' + orderId);
        }).then(() => php(FIXTURE + ' update-order ' + orderId)).then(() => inspect(orderId)).then((s) => {
            expect(s.attributions.length, 'still one attribution after duplicate events').to.eq(1);
            expect(s.commissions.length, 'still one obligation after duplicate events').to.eq(1);
            expect(s.attributions[0].id, 'same attribution').to.eq(before.attributions[0].id);
            expect(s.commissions[0].id, 'same obligation').to.eq(before.commissions[0].id);
            expect(s.commissions[0].status, 'obligation unchanged by duplicate events').to.eq('registered');
            expect(s.commissions[0].history.length, 'no duplicate history entry').to.eq(before.commissions[0].history.length);
            expect(s.journal[obligationId].registered, 'still one registration Journal entry').to.eq(1);
            expect(s.journal[obligationId].refund, 'still no refund Journal').to.eq(0);

            // Real WooCommerce full refund under the Administrator identity.
            return php(FIXTURE + ' refund ' + orderId + ' 100');
        }).then(({ stdout }) => {
            const out = JSON.parse(stdout);
            expect(out.order, 'refund on the same order').to.eq(orderId);
            expect(out.amount, 'full refund amount').to.eq('100');
            expect(out.order_status, 'fully refunded order status').to.eq('refunded');
            refundId = Number(out.refund);
            expect(refundId, 'refund id').to.be.greaterThan(0);

            return inspect(orderId);
        }).then((s) => {
            expect(s.refunds.length, 'one WooCommerce refund recorded').to.eq(1);
            expect(s.refunds[0].id, 'refund id').to.eq(refundId);
            expect(s.order.status, 'order refunded').to.eq('refunded');
            expect(s.order.total, 'order total unchanged').to.eq('100');

            expect(s.attributions.length, 'still one attribution').to.eq(1);
            expect(s.attributions[0].status, 'attribution observed the refund').to.eq('refund_observed');
            expect(s.attributions[0].history.map((h) => h.to), 'attribution history records refund_observed').to.include('refund_observed');

            expect(s.commissions.length, 'still one obligation').to.eq(1);
            expect(s.commissions[0].id, 'same obligation').to.eq(obligationId);
            expect(s.commissions[0].status, 'registered obligation stays registered under refund').to.eq('registered');
            expect(Number(s.commissions[0].party), 'beneficiary unchanged').to.eq(fx.affiliate);
            expect(Number(s.commissions[0].amount), 'commission amount unchanged').to.eq(25);
            expect(s.commissions[0].financialSeq, 'registration sequence unchanged').to.eq(before.commissions[0].financialSeq);
            expect(s.commissions[0].history.length, 'obligation history appended').to.be.greaterThan(before.commissions[0].history.length);

            expect(s.commissions[0].refundAlloc.length, 'one refund allocation').to.eq(1);
            const alloc = s.commissions[0].refundAlloc[0];
            expect(Number(alloc.refund), 'allocation refund id').to.eq(refundId);
            expect(String(alloc.amount), 'allocation amount').to.eq('25.00');
            expect(alloc.state, 'allocation posted').to.eq('posted');

            expect(s.journal[obligationId].registered, 'still one registration Journal entry').to.eq(1);
            expect(s.journal[obligationId].refund, 'exactly one refund Journal entry').to.eq(1);

            // Admin UI still shows the obligation as registered after refund
            // (reload the obligations screen already open from registration).
            cy.reload();
            cy.get('#sma-admin-root', { timeout: 60000 }).should('exist');
            rowForOrder(orderId).should('contain', String(fx.affiliate)).and('contain', 'registered');
            before = s;

            // Duplicate refund event delivery for the same refund: no second
            // allocation, Journal entry, history entry or amount change.
            return php(FIXTURE + ' redeliver-refund ' + orderId + ' ' + refundId);
        }).then(() => inspect(orderId)).then((s) => {
            expect(s.refunds.length, 'still one WooCommerce refund').to.eq(1);
            expect(s.attributions.length, 'still one attribution').to.eq(1);
            expect(s.commissions.length, 'still one obligation').to.eq(1);
            expect(s.commissions[0].status, 'still registered').to.eq('registered');
            expect(Number(s.commissions[0].amount), 'amount still 25').to.eq(25);
            expect(Number(s.commissions[0].party), 'party unchanged').to.eq(fx.affiliate);
            expect(s.commissions[0].refundAlloc.length, 'still one refund allocation after duplicate refund event').to.eq(1);
            expect(String(s.commissions[0].refundAlloc[0].amount), 'allocation amount unchanged').to.eq('25.00');
            expect(s.commissions[0].refundAlloc[0].state, 'allocation state unchanged').to.eq('posted');
            expect(s.commissions[0].financialSeq, 'registration sequence unchanged').to.eq(before.commissions[0].financialSeq);
            // WP10-2-D03 fix (R-26): the duplicate delivery of the SAME refund
            // id is idempotent at the history boundary too — no second
            // annotation is appended. The first observation carries the
            // refund id anchor and stays as useful audit trail.
            expect(s.commissions[0].history.length, 'duplicate delivery adds no history annotation').to.eq(before.commissions[0].history.length);
            const refundEntries = s.commissions[0].history.filter((h) => Number(h.refund) === refundId);
            expect(refundEntries.length, 'exactly one refund history annotation').to.eq(1);
            expect(refundEntries[0].to, 'refund annotation keeps registered status').to.eq('registered');
            expect(s.attributions[0].history.length, 'no duplicate attribution history entry').to.eq(before.attributions[0].history.length);
            expect(s.journal[obligationId].registered, 'registration Journal still one').to.eq(1);
            expect(s.journal[obligationId].refund, 'refund Journal still one').to.eq(1);
            expect(s.order.total, 'order total still 100').to.eq('100');
        });
    });

    itE2e('cancelling an order with a commission obligation fails closed: attribution stays attributed, obligation unchanged', () => {
        let ids;
        let before;

        logOut();
        php(FIXTURE + ' reset');
        php(FIXTURE + ' enable');
        php(FIXTURE + ' new-completed').then(({ stdout }) => {
            ids = JSON.parse(stdout);
            expect(ids.order).to.be.greaterThan(0);
            expect(ids.attributions.length, 'fixture attribution').to.eq(1);
            expect(ids.commissions.length, 'fixture obligation').to.eq(1);
            return inspect(ids.order);
        }).then((s) => {
            expect(s.order.status, 'order completed').to.eq('completed');
            expect(s.attributions[0].status, 'attribution attributed').to.eq('attributed');
            expect(s.commissions[0].status, 'obligation calculated').to.eq('calculated');
            expect(s.commissions[0].refundAlloc, 'no refund allocation').to.deep.eq([]);
            expect(s.journal[Number(s.commissions[0].id)].registered, 'no Journal before registration').to.eq(0);
            before = s;

            return php(FIXTURE + ' cancel ' + ids.order);
        }).then(({ stdout }) => {
            expect(JSON.parse(stdout).status, 'order cancelled').to.eq('cancelled');
            return inspect(ids.order);
        }).then((s) => {
            expect(s.order.status, 'order status cancelled').to.eq('cancelled');
            expect(s.attributions.length, 'attribution still one').to.eq(1);
            expect(s.attributions[0].status, 'void refused: attribution stays attributed').to.eq('attributed');
            expect(s.attributions[0].history.length, 'attribution history unchanged').to.eq(before.attributions[0].history.length);
            expect(s.commissions.length, 'obligation still one').to.eq(1);
            expect(s.commissions[0].status, 'obligation still calculated').to.eq('calculated');
            expect(Number(s.commissions[0].party), 'party unchanged').to.eq(before.commissions[0].party);
            expect(Number(s.commissions[0].amount), 'amount unchanged').to.eq(Number(before.commissions[0].amount));
            expect(s.commissions[0].history.length, 'obligation history unchanged').to.eq(before.commissions[0].history.length);

            // Repeated cancel event: still fail-closed, no extra mutation.
            return php(FIXTURE + ' cancel ' + ids.order);
        }).then(() => inspect(ids.order)).then((s) => {
            expect(s.attributions[0].status, 'still attributed after repeated cancel').to.eq('attributed');
            expect(s.attributions[0].history.length, 'still no attribution history entry').to.eq(before.attributions[0].history.length);
            expect(s.commissions.length, 'still one obligation').to.eq(1);

            // Admin obligations screen still lists the obligation as calculated.
            adminLogin();
            cy.visitAdminApp('#/commissions/obligations');
            cy.get('#sma-admin-root', { timeout: 60000 }).should('exist');
            rowForOrder(ids.order).should('contain', 'calculated');
        });
    });

    itE2e('cancelling an order before any commission obligation voids the attribution and adds no obligation', () => {
        let ids;
        let before;

        logOut();
        php(FIXTURE + ' reset');
        php(FIXTURE + ' enable');
        php(FIXTURE + ' new-pending').then(({ stdout }) => {
            ids = JSON.parse(stdout);
            expect(ids.order).to.be.greaterThan(0);
            expect(ids.attributions.length, 'fixture attribution').to.eq(1);
            expect(ids.commissions.length, 'no obligation before completion').to.eq(0);
            return inspect(ids.order);
        }).then((s) => {
            expect(s.order.status, 'order pending').to.eq('pending');
            expect(s.attributions[0].status, 'attribution attributed').to.eq('attributed');
            expect(s.commissions.length, 'no commission obligation').to.eq(0);
            before = s;

            return php(FIXTURE + ' cancel ' + ids.order);
        }).then(({ stdout }) => {
            expect(JSON.parse(stdout).status, 'order cancelled').to.eq('cancelled');
            return inspect(ids.order);
        }).then((s) => {
            expect(s.order.status, 'order status cancelled').to.eq('cancelled');
            expect(s.attributions.length, 'attribution still one').to.eq(1);
            expect(s.attributions[0].status, 'attribution voided').to.eq('voided');
            const history = s.attributions[0].history;
            expect(history.length, 'one void history entry').to.eq(before.attributions[0].history.length + 1);
            expect(history[history.length - 1].to, 'history ends on voided').to.eq('voided');
            expect(s.commissions.length, 'still no commission obligation').to.eq(0);
            expect(s.refunds.length, 'no refund').to.eq(0);

            // Admin obligations ledger has no row for this order.
            adminLogin();
            cy.visitAdminApp('#/commissions/obligations');
            cy.get('#sma-admin-root', { timeout: 60000 }).should('exist');
            cy.get('input[inputmode="numeric"]').first().clear().type(String(ids.order));
            cy.contains('[role="row"]', String(ids.order), { timeout: 8000 }).should('not.exist');

            // Repeated cancel event: idempotent, no second void.
            return php(FIXTURE + ' cancel ' + ids.order);
        }).then(() => inspect(ids.order)).then((s) => {
            expect(s.attributions[0].status, 'still voided').to.eq('voided');
            expect(s.attributions[0].history.length, 'no duplicate void history entry').to.eq(before.attributions[0].history.length + 1);
            expect(s.commissions.length, 'still no commission obligation').to.eq(0);
        });
    });
});
