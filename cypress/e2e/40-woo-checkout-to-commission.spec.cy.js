/**
 * E2E 40 — WooCommerce checkout to commission (Phase 9 acceptance readiness).
 *
 * Uses the dedicated test-only local Woo gateway (inert unless
 * `sma_e2e_mock_gateway_enabled` is explicitly set by the fixture). No real
 * provider, credentials, network or money movement is involved: the gateway
 * confirms the payment locally and completes the order, which fires the
 * plugin's real Woo order-lifecycle instrumentation.
 *
 * Flow: customer adds the fixture product to the cart, checks out through the
 * real Checkout block with the SMA Test Gateway, the order completes and the
 * affiliate commission obligation is computed; the Administrator then sees
 * the obligation on the real Commission Obligations screen and registers it
 * through the UI (durable Journal posting).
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

describe('Woo checkout to commission with the test-only local gateway', () => {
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

    itE2e('checkout completes the order, computes the affiliate commission, and the admin registers it', () => {
        let fx;
        let orderId = 0;
        let obligationId = 0;

        logOut();
        php(FIXTURE + ' reset');
        php(FIXTURE + ' enable').then(({ stdout }) => {
            fx = JSON.parse(stdout);
            expect(fx.gateway).to.eq('sma_test_gateway');
            expect(fx.product).to.be.greaterThan(0);

            // Customer: add the hidden fixture product directly to the cart.
            customerLogin();
            cy.visit('/?add-to-cart=' + fx.product, { timeout: 240000 });
            cy.get('body', { timeout: 120000 }).should('not.contain', 'Fatal error');
            cy.visit('/checkout/', { timeout: 240000 });

            // Real Checkout block loads; the test-only gateway is offered.
            cy.get('.wc-block-checkout', { timeout: 180000 }).should('exist');
            cy.contains('SMA Test Gateway', { timeout: 180000 }).should('be.visible');
            cy.get('body').then(($body) => {
                const email = $body.find('#email');
                if (email.length && !email.val()) {
                    cy.get('#email').clear().type('sma_e2e_checkout_customer@example.test');
                }
            });
            // Select the test gateway radio.
            cy.contains('label', 'SMA Test Gateway', { timeout: 60000 }).click();
            // Complete the required address fields of the real Checkout block.
            cy.get('body').then(($body) => {
                ['shipping', 'billing'].forEach((prefix) => {
                    const simple = [
                        ['first_name', 'SMA'],
                        ['last_name', 'E2E'],
                        ['email', 'sma_e2e_checkout_customer@example.test'],
                    ];
                    simple.forEach(([field, value]) => {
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
                            cy.get(citySel).should('be.visible');
                            cy.get(citySel).find('option').should(($opts) => {
                                const real = $opts.filter((i, e) => String(e.value || '') !== '');
                                expect(real.length, 'city options for ' + citySel).to.be.greaterThan(0);
                            });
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

            // Wait for the order-received page.
            cy.location('href', { timeout: 180000 }).should('match', /order-received|order_id=/);
            cy.location('href').then((href) => {
                const match = String(href).match(/order-received\/(\d+)/) || String(href).match(/order_id=(\d+)/);
                expect(match, 'order id in thank-you URL: ' + href).to.not.eq(null);
                orderId = Number(match[1]);
            });

            // Server proof: order completed by the test gateway, attribution
            // recorded for the affiliate, commission computed (25 fixed).
            cy.then(() => {
                expect(orderId, 'order id').to.be.greaterThan(0);
                return php(FIXTURE + ' status ' + orderId);
            }).then(({ stdout: statusOut }) => {
                const status = JSON.parse(statusOut);
                expect(status.order, 'order exists').to.be.an('object');
                expect(status.order.id).to.eq(orderId);
                expect(status.order.status, 'order completed').to.eq('completed');
                expect(status.order.payment_method, 'test-only gateway used').to.eq('sma_test_gateway');
                expect(status.order.total, 'order total').to.eq('100');
                expect(status.attributions.length, 'one attribution').to.eq(1);
                expect(status.attributions[0].kind).to.eq('affiliate');
                expect(Number(status.attributions[0].party)).to.eq(fx.affiliate);
                expect(status.commissions.length, 'one commission obligation').to.eq(1);
                expect(status.commissions[0].order).to.eq(orderId);
                expect(Number(status.commissions[0].party)).to.eq(fx.affiliate);
                expect(Number(status.commissions[0].amount)).to.eq(25);
                expect(Number(status.commissions[0].party)).to.not.eq(fx.vendor);
                expect(status.commissions[0].status, 'computed obligation').to.eq('calculated');
                obligationId = Number(status.commissions[0].id);
            });

            // Admin discovers the obligation on the real screen and registers
            // it through the UI (durable Journal posting). Values produced by
            // earlier queued commands are read inside this callback.
            cy.then(() => {
                const oid = String(orderId);
                const obid = String(obligationId);
                logOut();
                cy.session('admin', () => cy.wpAdminLogin());
                cy.visitAdminApp('#/commissions/obligations');
                cy.get('#sma-admin-root', { timeout: 60000 }).should('exist');
                // Filter the ledger by this fixture order so the row is rendered
                // (the ledger contains many older obligations).
                cy.get('input[inputmode="numeric"]').first().clear().type(oid);
                cy.contains('[role="row"]', oid, { timeout: 120000 })
                    .should('contain', String(fx.affiliate))
                    .and('contain', 'calculated');

                cy.contains('button', /ثبت تعهد محاسبه‌شده|Register computed obligation/, { timeout: 60000 }).click();
                cy.get('[role="dialog"]', { timeout: 30000 }).should('be.visible');
                cy.get('[role="dialog"] input').first().clear().type(obid);
                cy.intercept('POST', '**/sma-commercial/v1/commissions/register').as('registerObligation');
                cy.get('[role="dialog"]').contains('button', /^تأیید$|^Confirm$/).click();
                cy.wait('@registerObligation', { timeout: 120000 }).then((interception) => {
                    expect(interception.response.statusCode, 'registration accepted').to.eq(200);
                    expect(interception.response.body.action, 'registered').to.eq('registered');
                    expect(interception.response.body.financial_seq, 'Journal sequence').to.be.greaterThan(0);
                });
                cy.get('[role="dialog"]').should('not.exist');
                cy.contains('[role="row"]', oid, { timeout: 120000 }).should('contain', 'registered');

                cy.then(() => php(FIXTURE + ' status ' + oid)).then(({ stdout: finalOut }) => {
                    const status = JSON.parse(finalOut);
                    expect(status.commissions[0].status, 'registered after UI action').to.eq('registered');
                    expect(Number(status.commissions[0].financialSeq)).to.be.greaterThan(0);
                });
                cy.screenshot('checkout/40-checkout-to-commission');
            });
        });
    });
});
