/**
 * Cypress E2E — withdraw decision write (fail-closed).
 *
 * PO-WITHDRAWAL-01: the administrator records a DECISION (approve / reject).
 * The amount, the owner and the submitted text are immutable. These probes
 * are fail-closed and never touch a real financial record, so the suite is
 * repeatable: they use an out-of-range status, an unknown id, an anonymous
 * caller and an immutable field.
 */

import { itE2e } from '../support/e2e-gate';

describe('withdraw decision write — fail-closed', () => {
    itE2e('an out-of-whitelist status is rejected by the endpoint (fail-closed write)', () => {
        cy.session('admin', () => cy.wpAdminLogin());
        cy.visitAdminApp('#/dashboard');

        cy.window().then((win) => {
            const settings = win.smaAdminApp || {};
            const restRoot = String(settings.restRoot || '/wp-json/sma-admin/v1').replace(/\/$/, '');
            const nonce = String(settings.wpRestNonce || '');
            expect(nonce, 'wp_rest nonce is injected').to.not.equal('');

            return win
                .fetch(restRoot + '/withdraws/55/status', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-WP-Nonce': nonce,
                    },
                    body: JSON.stringify({ status: 99 }),
                })
                .then(async (res) => {
                    let body = null;
                    try {
                        body = await res.json();
                    } catch (error) {
                        body = null;
                    }
                    return { status: res.status, body };
                })
                .then(({ status, body }) => {
                    expect(status, 'status 99 is rejected').to.eq(400);
                    expect(body && body.code, 'the REST error shape carries a code')
                        .to.be.a('string')
                        .and.not.equal('');
                });
        });
    });

    itE2e('the decision endpoint refuses an anonymous caller', () => {
        cy.request({
            url: '/wp-json/sma-admin/v1/withdraws/55',
            method: 'POST',
            body: { status: 2 },
            failOnStatusCode: false,
        }).then((response) => {
            expect([401, 403]).to.include(response.status);
        });
    });

    /* One request per test: the host answers in 1-25 s, so a chain of
     * requests cannot finish inside one command timeout. */
    const decide = (id, body) => {
        cy.window().then((win) => {
            const settings = win.smaAdminApp || {};
            const restRoot = String(settings.restRoot || '/wp-json/sma-admin/v1').replace(/\/$/, '');
            const nonce = String(settings.wpRestNonce || '');
            return win.fetch(restRoot + '/withdraws/' + id, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': nonce },
                body: JSON.stringify(body),
            }).then(async (res) => ({ status: res.status, body: await res.json().catch(() => null) }));
        }).then((result) => {
            cy.wrap(result).as('decision');
        });
    };

    itE2e('the decision endpoint refuses an amount (the amount is immutable)', () => {
        cy.session('admin', () => cy.wpAdminLogin());
        cy.visitAdminApp('#/dashboard');
        decide(55, { status: 2, amount: 1 });
        cy.get('@decision').then((result) => {
            expect(result.status, 'an amount payload is refused').to.eq(400);
            expect(result.body && result.body.code).to.eq('sma_admin_rest_withdraw_immutable');
        });
    });

    itE2e('the decision endpoint refuses an owner (the owner is immutable)', () => {
        cy.session('admin', () => cy.wpAdminLogin());
        cy.visitAdminApp('#/dashboard');
        decide(55, { status: 2, owner: 1 });
        cy.get('@decision').then((result) => {
            expect(result.status, 'an owner payload is refused').to.eq(400);
            expect(result.body && result.body.code).to.eq('sma_admin_rest_withdraw_immutable');
        });
    });

    itE2e('the decision endpoint refuses an unknown record', () => {
        cy.session('admin', () => cy.wpAdminLogin());
        cy.visitAdminApp('#/dashboard');
        decide(999999, { status: 2 });
        cy.get('@decision').then((result) => {
            expect(result.status, 'an unknown record is refused').to.eq(404);
        });
    });
});
