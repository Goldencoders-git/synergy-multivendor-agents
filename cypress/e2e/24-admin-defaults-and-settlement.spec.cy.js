/**
 * E2E 24 — representative defaults (PO-ADMIN-02) and the Settlement module
 * switch (PO-SETTLEMENT-01).
 *
 * The defaults probes read the current system layer, write a sentinel value,
 * verify it, and write the original value back. The module probe enables the
 * Settlement module, verifies the state, and restores the previous state.
 * Both are repeatable and leave the site as they found it.
 */

import { itE2e } from '../support/e2e-gate';

function rest(win) {
    const settings = win.smaAdminApp || {};
    const root = String(settings.restRoot || '/wp-json/sma-admin/v1').replace(/\/$/, '');
    /* The commercial module routes live in their own namespace. */
    const commercial = root.replace('/sma-admin/v1', '/sma-commercial/v1');
    const nonce = String(settings.wpRestNonce || '');
    const call = (path, options = {}) =>
        win.fetch(root + path, {
            ...options,
            headers: {
                'Content-Type': 'application/json',
                'X-WP-Nonce': nonce,
                ...(options.headers || {}),
            },
        }).then(async (res) => ({ status: res.status, body: await res.json().catch(() => null) }));
    const callCommercial = (path, options = {}) =>
        win.fetch(commercial + path, {
            ...options,
            headers: {
                'Content-Type': 'application/json',
                'X-WP-Nonce': nonce,
                ...(options.headers || {}),
            },
        }).then(async (res) => ({ status: res.status, body: await res.json().catch(() => null) }));
    return { root, nonce, call, callCommercial };
}

describe('representative defaults and settlement module', () => {
    beforeEach(() => {
        /* The host answers in 1-25 s per request; the default 60 s page-load
         * budget is not enough for the heavier screens on this machine. */
        Cypress.config('pageLoadTimeout', 120000);
        cy.session('admin', () => cy.wpAdminLogin());
        cy.visitAdminApp('#/settings');
    });

    itE2e('the settings screen shows the three defaults layers and their precedence', () => {
        cy.document().its('documentElement.lang').then((lang) => {
            const fa = lang.startsWith('fa');
            cy.get('#sma-admin-root', { timeout: 20000 }).should('contain', fa ? 'ترتیب اولویت' : 'Precedence');
            cy.get('#sma-admin-root').should('contain', fa ? 'پیش‌فرض‌های سامانه' : 'System defaults');
            cy.get('#sma-admin-root').should('contain', fa ? 'بازنویسی نماینده' : 'Representative override');
            cy.get('#sma-admin-root').should('contain', fa ? 'پیش‌فرض کسب‌وکار' : 'Business default');
        });
        cy.screenshot('defaults/settings-precedence');
    });

    itE2e('the system default is writable and is stored as written', () => {
        cy.window().then((win) => {
            const { call } = rest(win);
            let original = null;

            return call('/ecosystem/settings')
                .then(({ status, body }) => {
                    expect(status, 'settings read succeeds').to.eq(200);
                    expect(body.defaults, 'the defaults contract is present').to.be.an('object');
                    expect(body.defaults.appliesTo).to.eq('new_records_only');
                    original = {
                        label: body.representative.label,
                        commission_type: body.representative.commission_type,
                        commission: body.representative.commission,
                    };

                    return call('/ecosystem/settings/representative-defaults', {
                        method: 'POST',
                        body: JSON.stringify({
                            scope: 'system',
                            target_id: 0,
                            values: { ...original, label: 'E2E sentinel label' },
                        }),
                    });
                })
                .then(({ status, body }) => {
                    expect(status, 'the write succeeds').to.eq(200);
                    expect(body.layers.system.label, 'the written value is returned').to.eq('E2E sentinel label');

                    return call('/ecosystem/settings');
                })
                .then(({ body }) => {
                    expect(body.representative.label, 'the value persisted').to.eq('E2E sentinel label');

                    return call('/ecosystem/settings/representative-defaults', {
                        method: 'POST',
                        body: JSON.stringify({ scope: 'system', target_id: 0, values: original }),
                    });
                })
                .then(({ status, body }) => {
                    expect(status, 'the restore succeeds').to.eq(200);
                    expect(body.layers.system.label, 'the original value is back').to.eq(original.label);
                });
        });
    });

    itE2e('the payment gateway settings view is read-only safe and an unknown adapter is refused', () => {
        cy.window().then((win) => {
            const { call } = rest(win);
            return call('/ecosystem/settings')
                .then(({ status, body }) => {
                    expect(status, 'settings read succeeds').to.eq(200);
                    const gateway = body.payment_gateway;
                    expect(gateway, 'payment gateway view is present').to.be.an('object');
                    expect(gateway.adapter, 'default adapter is the test adapter').to.eq('test_adapter');
                    expect(gateway.adapter_available, 'test adapter is available').to.eq(true);
                    expect(gateway.real_gateway_connected, 'no real gateway is connected').to.eq(false);
                    expect(gateway.callback_url, 'callback URL is published').to.be.a('string');
                    expect(gateway.callback_secret_configured, 'secret status is a boolean').to.be.a('boolean');
                    expect(JSON.stringify(gateway), 'no secret value is returned').not.to.contain('secret_value');
                    expect(gateway).not.to.have.property('callback_secret');
                    expect((gateway.adapters || []).map((a) => a.id), 'test adapter is listed').to.include('test_adapter');

                    // An unknown adapter is refused with 400 before any write.
                    return call('/ecosystem/settings/payment-gateway', {
                        method: 'POST',
                        body: JSON.stringify({ adapter: 'bogus_provider', callback_secret: '', clear_secret: false }),
                    });
                })
                .then(({ status, body }) => {
                    expect(status, 'unknown adapter refused').to.eq(400);
                    expect(body && body.code, 'refusal names the invalid adapter').to.eq('sma_payment_gateway_invalid_adapter');
                });
        });
    });

    itE2e('an invalid default is refused by the server', () => {
        cy.window().then((win) => {
            const { call } = rest(win);
            return call('/ecosystem/settings/representative-defaults', {
                method: 'POST',
                body: JSON.stringify({ scope: 'system', target_id: 0, values: { commission_type: 'magic' } }),
            }).then(({ status, body }) => {
                expect(status, 'an unknown commission type is refused').to.eq(400);
                expect(body && body.code).to.eq('sma_defaults_commission_type');
            });
        });
    });

    /* In-app navigation: a hash change does not reload the document, so the
     * assertion does not depend on a full document load on a slow host. */
    itE2e('the withdraw decision screen offers no amount edit', () => {
        cy.window().then((win) => {
            win.location.hash = '#/withdraws';
        });
        cy.location('hash', { timeout: 60000 }).should('eq', '#/withdraws');
        cy.get('#sma-admin-root', { timeout: 60000 }).should('exist');
        cy.document().its('documentElement.lang').then((lang) => {
            const fa = lang.startsWith('fa');
            cy.get('#sma-admin-root').should('not.contain', fa ? 'ویرایش رکورد' : 'Edit record');
            cy.get('#sma-admin-root').should('contain', fa ? 'تغییر وضعیت' : 'Change status');
        });
    });

    itE2e('the Settlement module can be enabled and the state is reported', () => {
        cy.window().then((win) => {
            const { callCommercial } = rest(win);
            let before = null;

            return callCommercial('/modules')
                .then(({ status, body }) => {
                    expect(status, 'modules read succeeds').to.eq(200);
                    expect(body.modules, 'the module state is returned').to.be.an('object');
                    expect(body.modules).to.have.property('settlements');
                    before = { ...body.modules };

                    return callCommercial('/modules/status', {
                        method: 'POST',
                        body: JSON.stringify({ modules: { ...before, settlements: true } }),
                    });
                })
                .then(({ status, body }) => {
                    expect(status, 'enabling settlement is accepted').to.eq(200);
                    expect(body.modules.settlements, 'settlement reports enabled').to.eq(true);

                    return callCommercial('/modules/status', {
                        method: 'POST',
                        body: JSON.stringify({ modules: before }),
                    });
                })
                .then(({ status, body }) => {
                    expect(status, 'the restore succeeds').to.eq(200);
                    expect(body.modules.settlements, 'the original state is back').to.eq(before.settlements);
                });
        });
    });

    itE2e('the representative detail writes the representative override layer (AUD-06)', () => {
        cy.window()
            .then((win) => {
                const { call } = rest(win);
                return call('/representatives?per_page=1');
            })
            .then(({ status, body }) => {
                expect(status, 'the representatives read succeeds').to.eq(200);
                expect(body.items.length, 'a representative fixture exists').to.be.greaterThan(0);
                const userId = body.items[0].id;

                cy.intercept('POST', '**/wp-json/sma-admin/v1/ecosystem/settings/representative-defaults').as('saveOverride');
                cy.window().then((win) => {
                    win.location.hash = '#/representatives/' + userId;
                });
                cy.location('hash', { timeout: 60000 }).should('eq', '#/representatives/' + userId);

                cy.document().its('documentElement.lang').then((lang) => {
                    const fa = lang.startsWith('fa');
                    const heading = fa ? 'بازنویسی نماینده' : 'Representative override';
                    cy.contains('h6', heading, { timeout: 60000 }).should('be.visible');
                    cy.contains('h6', heading)
                        .parents('.MuiCard-root')
                        .within(() => {
                            cy.get('input').eq(0).clear().type('E2E override');
                            cy.contains('button', fa ? 'ذخیره' : 'Save').click();
                        });
                });

                cy.wait('@saveOverride', { timeout: 60000 }).then((interception) => {
                    expect(interception.response.statusCode, 'the write succeeds').to.eq(200);
                    expect(interception.request.body.scope).to.eq('representatives');
                    expect(interception.request.body.target_id).to.eq(userId);
                    expect(interception.request.body.values.label).to.eq('E2E override');
                });

                // Restore: an empty layer removes the override (inherit).
                cy.window().then((win) => {
                    const { call } = rest(win);
                    return call('/ecosystem/settings/representative-defaults', {
                        method: 'POST',
                        body: JSON.stringify({
                            scope: 'representatives',
                            target_id: userId,
                            values: { label: '', commission_type: '', commission: '' },
                        }),
                    });
                }).then(({ status }) => {
                    expect(status, 'the override is removed again').to.eq(200);
                });
            });
    });

    itE2e('the withdraw list shows a decision reason column and a history dialog (AUD-07)', () => {
        cy.window().then((win) => {
            win.location.hash = '#/withdraws';
        });
        cy.location('hash', { timeout: 60000 }).should('eq', '#/withdraws');
        cy.get('#sma-admin-root', { timeout: 60000 }).should('exist');
        cy.document().its('documentElement.lang').then((lang) => {
            const fa = lang.startsWith('fa');
            cy.get('#sma-admin-root').should('contain', fa ? 'دلیل تصمیم' : 'Decision reason');
            cy.get('#sma-admin-root button').filter(':contains(' + (fa ? 'سابقه' : 'History') + ')').first().click({ force: true });
            cy.get('[role="dialog"]', { timeout: 20000 }).should('contain', fa ? 'سابقهٔ تصمیم' : 'Decision history');
            cy.get('[role="dialog"]').contains('button', fa ? 'بستن' : 'Close').click();
            cy.get('[role="dialog"]').should('not.exist');
        });
    });

    itE2e('the settlement screen loads with the existing lifecycle', () => {
        cy.window().then((win) => {
            win.location.hash = '#/settlement';
        });
        cy.location('hash', { timeout: 60000 }).should('eq', '#/settlement');
        cy.get('#sma-admin-root', { timeout: 60000 }).should('exist');
        cy.get('#sma-admin-root').should('not.contain', 'Sorry, you are not allowed');
        // Either the batch list renders, or the screen states that the
        // commercial module is off. Neither is a crash.
        cy.document().its('documentElement.lang').then((lang) => {
            const fa = lang.startsWith('fa');
            cy.get('#sma-admin-root').then(($root) => {
                const text = $root.text();
                const hasList = text.includes(fa ? 'تسویه' : 'Settlement');
                expect(hasList, 'the settlement screen rendered its own content').to.eq(true);
            });
        });
        cy.screenshot('settlement/settlement-list');
    });
});
