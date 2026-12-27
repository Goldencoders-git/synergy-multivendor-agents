/**
 * E2E 29 — Administrator workflows, cross-role transitions, boundaries and
 * idempotency (product audit 2026-12-16).
 *
 * Covers:
 *   - administrator creates a representative through the UI and edits it;
 *   - administrator changes an enrollment status through the UI and restores;
 *   - suspending an enrollment removes the actor's portal access and restoring
 *     returns it (cross-role, server-enforced);
 *   - a Principal Manager escalation is resolved by the administrator and the
 *     manager sees the resolved status;
 *   - repeated withdraw decision is refused (409) with no write;
 *   - settlement batch creation idempotency, typed refusals and invalid
 *     transitions (no payment is dispatched, no real transfer exists);
 *   - a participant is refused administrator and settlement write routes.
 *
 * Fixtures (tests/live/verification-fixture.php seed):
 *   sma_e2e_affiliate  active affiliate
 *   sma_e2e_mapped_rep representative
 *   sma_e2e_manager    bound Business Manager
 */

import { itE2e } from '../support/e2e-gate';

const FIXTURE_PASSWORD = 'Sma-E2E-Fixture-#2026!';

function loginAs(user) {
    cy.session(['audit-' + user, FIXTURE_PASSWORD], () => {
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

function loginAdmin() {
    cy.session('admin-audit', () => cy.wpAdminLogin());
}

function adminRest(win) {
    const settings = win.smaAdminApp || {};
    const root = String(settings.restRoot || '/wp-json/sma-admin/v1').replace(/\/$/, '');
    const commercial = root.replace('/sma-admin/v1', '/sma-commercial/v1');
    const nonce = String(settings.wpRestNonce || '');
    const headers = {
        Accept: 'application/json',
        'Content-Type': 'application/json',
        'X-WP-Nonce': nonce,
    };
    const call = (path, options = {}) =>
        win.fetch(root + path, { ...options, headers: { ...headers, ...(options.headers || {}) } })
            .then(async (res) => ({ status: res.status, body: await res.json().catch(() => null) }));
    const callCommercial = (path, options = {}) =>
        win.fetch(commercial + path, { ...options, headers: { ...headers, ...(options.headers || {}) } })
            .then(async (res) => ({ status: res.status, body: await res.json().catch(() => null) }));
    return { call, callCommercial, nonce };
}

function portalRest(win, path, options = {}) {
    const nonce = String(
        (win.smaPortalApp && win.smaPortalApp.wpRestNonce)
        || (win.smaClientApp && win.smaClientApp.wpRestNonce)
        || ''
    );
    return win.fetch(path, {
        ...options,
        credentials: 'same-origin',
        headers: {
            Accept: 'application/json',
            'Content-Type': 'application/json',
            'X-WP-Nonce': nonce,
            ...(options.headers || {}),
        },
    }).then(async (res) => ({ status: res.status, body: await res.json().catch(() => null) }));
}

describe('administrator workflows — representatives', () => {
    beforeEach(() => {
        Cypress.config('pageLoadTimeout', 120000);
        loginAdmin();
    });

    itE2e('the administrator creates a representative in the UI and edits it in the detail screen', () => {
        cy.visitAdminApp('#/representatives');
        cy.get('[data-testid="representative-create"]', { timeout: 60000 }).click({ force: true });

        const login = 'sma_e2e_ui_rep_' + Date.now();
        const email = login + '@example.test';
        cy.get('[data-testid="representative-login"]').clear({ force: true }).type(login, { force: true });
        cy.get('[data-testid="representative-email"]').clear({ force: true }).type(email, { force: true });
        cy.get('[data-testid="representative-display-name"]').clear({ force: true }).type('SMA E2E UI Rep', { force: true });

        cy.intercept('POST', '**/sma-admin/v1/representatives').as('createRep');
        cy.get('[data-testid="representative-create-submit"]').click({ force: true });
        cy.wait('@createRep', { timeout: 60000 }).then((interception) => {
            expect(interception.response.statusCode, 'representative create is accepted').to.eq(200);
            expect(interception.response.body && interception.response.body.created, 'created is true').to.eq(true);
            const id = interception.response.body.id;
            expect(id, 'the created user id is returned').to.be.a('number');

            cy.window().then((win) => {
                win.location.hash = '#/representatives/' + id;
            });
            cy.get('[data-testid="representative-edit"]', { timeout: 60000 }).click({ force: true });
            cy.get('[role="dialog"]', { timeout: 20000 }).should('exist');
            cy.get('[role="dialog"] input').first().clear({ force: true }).type('SMA E2E UI Rep Edited', { force: true });

            cy.intercept('POST', '**/sma-admin/v1/representatives/' + id).as('editRep');
            cy.get('[data-testid="representative-edit-submit"]').click({ force: true });
            cy.wait('@editRep', { timeout: 60000 }).then((editInterception) => {
                expect(editInterception.response.statusCode, 'representative edit is accepted').to.eq(200);
                expect(editInterception.request.body.display_name).to.eq('SMA E2E UI Rep Edited');
            });

            cy.window().then((win) => adminRest(win).call('/representatives/' + id)).then(({ status, body }) => {
                expect(status, 'the edited representative is readable').to.eq(200);
                expect(body.display_name, 'the edited display name is persisted').to.eq('SMA E2E UI Rep Edited');
                expect(body.user_login).to.eq(login);
            });
        });
    });

    itE2e('the administrator API refuses a duplicate representative login and a non-representative id', () => {
        cy.visitAdminApp('#/dashboard');
        cy.window().then((win) => {
            const { call } = adminRest(win);
            return call('/representatives', {
                method: 'POST',
                body: JSON.stringify({
                    user_login: 'sma_e2e_mapped_rep',
                    user_email: 'duplicate-audit@example.test',
                    display_name: 'Duplicate',
                }),
            });
        }).then(({ status, body }) => {
            expect(status, 'duplicate login is refused').to.eq(409);
            expect(body && body.code).to.be.a('string');
        });

        cy.window().then((win) => adminRest(win).call('/representatives/1', {
            method: 'POST',
            body: JSON.stringify({ display_name: 'not a representative' }),
        })).then(({ status }) => {
            expect(status, 'editing a non-representative is refused').to.eq(404);
        });
    });
});

describe('administrator workflows — enrollment status', () => {
    beforeEach(() => {
        Cypress.config('pageLoadTimeout', 120000);
        loginAdmin();
    });

    itE2e('the administrator changes the affiliate status in the UI and restores it through the API', () => {
        cy.visitAdminApp('#/affiliates');
        cy.window().then((win) => adminRest(win).call('/ecosystem/affiliates')).then(({ status, body }) => {
            expect(status, 'affiliates read succeeds').to.eq(200);
            const row = (body.items || []).find((item) => item.user_login === 'sma_e2e_affiliate');
            expect(row, 'the affiliate fixture is listed').to.be.an('object');
            expect(row.status).to.eq('active');

            cy.intercept('POST', '**/ecosystem/affiliates/' + row.user_id + '/status').as('setStatus');
            cy.get('[data-testid="affiliates-status-' + row.user_id + '"]', { timeout: 60000 })
                .siblings('[role="combobox"]')
                .click({ force: true });
            cy.get('[role="option"][data-value="suspended"]', { timeout: 20000 }).click({ force: true });
            cy.wait('@setStatus', { timeout: 60000 }).then((interception) => {
                expect(interception.response.statusCode, 'status change is accepted').to.eq(200);
                expect(interception.request.body.status).to.eq('suspended');
            });

            // Restore the fixture state through the same administrator API.
            cy.window().then((win) => adminRest(win).call('/ecosystem/affiliates/' + row.user_id + '/status', {
                method: 'POST',
                body: JSON.stringify({ status: 'active' }),
            })).then((restored) => {
                expect(restored.status, 'status restore is accepted').to.eq(200);
                expect(restored.body.status).to.eq('active');
            });
        });
    });

    itE2e('suspending the affiliate enrollment removes portal access and restoring returns it (cross-role)', () => {
        let affiliateId = 0;
        cy.visitAdminApp('#/dashboard');
        cy.window().then((win) => adminRest(win).call('/ecosystem/affiliates')).then(({ body }) => {
            const row = ((body && body.items) || []).find((item) => item.user_login === 'sma_e2e_affiliate');
            expect(row).to.be.an('object');
            affiliateId = row.user_id;
            return cy.window().then((win) => adminRest(win).call('/ecosystem/affiliates/' + affiliateId + '/status', {
                method: 'POST',
                body: JSON.stringify({ status: 'suspended' }),
            }));
        }).then(({ status }) => {
            expect(status, 'suspension is accepted').to.eq(200);
        });

        // The suspended affiliate is no longer a portal actor (server-side):
        // the portal bundle is not enqueued and the context route refuses it.
        loginAs('sma_e2e_affiliate');
        cy.visit('/my-account/synergy-portal/');
        cy.get('#sma-portal-root', { timeout: 40000 }).should('not.exist');
        cy.get('[data-testid="portal-role"]').should('not.exist');
        cy.request({ url: '/wp-json/sma-commercial/v1/portal/context', failOnStatusCode: false }).then((response) => {
            expect([401, 403], 'the suspended affiliate is refused on the portal context').to.include(response.status);
        });

        // Restore with the administrator session and confirm the portal returns.
        loginAdmin();
        cy.visitAdminApp('#/dashboard');
        cy.window().then((win) => adminRest(win).call('/ecosystem/affiliates/' + affiliateId + '/status', {
            method: 'POST',
            body: JSON.stringify({ status: 'active' }),
        })).then(({ status, body }) => {
            expect(status, 'restore is accepted').to.eq(200);
            expect(body.status).to.eq('active');
        });

        loginAs('sma_e2e_affiliate');
        cy.visit('/my-account/synergy-portal/');
        cy.get('[data-testid="portal-role"]', { timeout: 40000 }).should('contain', 'افیلیت');
        cy.get('[data-testid="portal-nav-dashboard"]').should('exist');
    });
});

describe('cross-role workflow — Principal escalation resolution', () => {
    itE2e('the manager submits an escalation, the administrator resolves it, and the manager sees it resolved', () => {
        Cypress.config('pageLoadTimeout', 120000);
        const subject = 'E2E audit escalation ' + Date.now();
        let escalationId = 0;

        loginAs('sma_e2e_manager');
        cy.visit('/my-account/synergy-portal/');
        cy.get('[data-testid="principal-panel"]', { timeout: 40000 }).should('exist');
        cy.window().then((win) => portalRest(win, '/wp-json/sma-commercial/v1/portal/principal/escalations', {
            method: 'POST',
            body: JSON.stringify({ subject, message: 'Please resolve the audit escalation.' }),
        })).then(({ status, body }) => {
            expect(status, 'the escalation is created').to.eq(200);
            expect(body.created).to.eq(true);
            escalationId = body.id;
            expect(escalationId).to.be.a('number');
        });

        loginAdmin();
        cy.visitAdminApp('#/principals');
        cy.get('[data-testid="manager-principal"]', { timeout: 60000 }).should('exist');
        cy.contains('p, div, span', subject, { timeout: 60000 }).should('exist');

        cy.contains('p, div, span', subject).parent().find('button').click({ force: true });

        // The UI resolves through the real endpoint; poll the read model
        // until the resolved status is visible (no optimistic state).
        cy.window().then((win) => {
            const check = (attempts) => adminRest(win).call('/principals/escalations?status=resolved').then(({ status, body }) => {
                expect(status).to.eq(200);
                const resolved = (body.items || []).find((row) => Number(row.id) === Number(escalationId));
                if (resolved && resolved.status === 'resolved') {
                    return resolved;
                }
                if (attempts <= 0) {
                    throw new Error('the escalation was not resolved by the administrator UI');
                }
                return new Promise((resolve) => setTimeout(resolve, 1000)).then(() => check(attempts - 1));
            });
            return check(20);
        }).then((resolved) => {
            expect(resolved.status, 'the escalation is listed as resolved').to.eq('resolved');
        });

        loginAs('sma_e2e_manager');
        cy.visit('/my-account/synergy-portal/');
        cy.get('[data-testid="portal-nav-escalations"]', { timeout: 40000 }).click({ force: true });
        cy.get('[data-testid="principal-escalations-table"]', { timeout: 30000 }).should('contain', subject);
        cy.window().then((win) => portalRest(win, '/wp-json/sma-commercial/v1/portal/principal/escalations')).then(({ status, body }) => {
            expect(status).to.eq(200);
            const row = (body.items || []).find((item) => Number(item.id) === Number(escalationId));
            expect(row, 'the manager sees the escalation').to.be.an('object');
            expect(row.status, 'the manager sees the resolved status').to.eq('resolved');
        });
    });
});

describe('administrator workflows — financial boundaries', () => {
    beforeEach(() => {
        Cypress.config('pageLoadTimeout', 120000);
        loginAdmin();
        cy.visitAdminApp('#/dashboard');
    });

    itE2e('a repeated withdraw decision is refused with 409 and writes nothing', () => {
        cy.window().then((win) => adminRest(win).call('/withdraws?per_page=1')).then(({ status, body }) => {
            expect(status, 'withdraw list read succeeds').to.eq(200);
            const row = (body.items || [])[0];
            expect(row, 'a withdraw record exists for the idempotence probe').to.be.an('object');
            const current = Number(row.status);
            expect(current, 'the withdraw has a whitelisted status').to.be.oneOf([1, 2, 3, 4]);

            return cy.window().then((win) => adminRest(win).call('/withdraws/' + row.id, {
                method: 'POST',
                body: JSON.stringify({ status: current }),
            })).then((repeat) => {
                expect(repeat.status, 'a repeated decision is refused').to.eq(409);
                expect(repeat.body && repeat.body.code, 'the refusal names the idempotence guard').to.eq('sma_admin_rest_withdraw_no_change');

                return cy.window().then((win) => adminRest(win).call('/withdraws?per_page=1')).then((after) => {
                    expect(Number((after.body.items || [])[0].status), 'the stored status is unchanged').to.eq(current);
                });
            });
        });
    });

    itE2e('settlement batch creation is idempotent and refuses invalid input and transitions', () => {
        let repId = 0;
        let batchId = 0;
        const key = 'e2e-audit-batch-' + Date.now();

        cy.window().then((win) => adminRest(win).call('/representatives?search=sma_e2e_mapped_rep&per_page=5')).then(({ status, body }) => {
            expect(status).to.eq(200);
            const rep = (body.items || []).find((row) => row.user_login === 'sma_e2e_mapped_rep') || (body.items || [])[0];
            expect(rep, 'the mapped representative fixture exists').to.be.an('object');
            repId = rep.id;

            return cy.window().then((win) => adminRest(win).callCommercial('/settlement/batches', {
                method: 'POST',
                body: JSON.stringify({ beneficiary_type: 'representative', beneficiary: repId, key }),
            })).then((created) => {
                expect(created.status, 'batch creation is accepted').to.eq(200);
                expect(created.body.batch, 'a batch id is returned').to.be.a('number');
                batchId = created.body.batch;
                expect(['created', 'cancelled_empty'], 'the creation outcome is typed').to.include(created.body.action);
                expect(created.body).to.not.have.property('amount');

                // Repeated key returns the SAME batch (creation idempotency).
                return cy.window().then((win) => adminRest(win).callCommercial('/settlement/batches', {
                    method: 'POST',
                    body: JSON.stringify({ beneficiary_type: 'representative', beneficiary: repId, key }),
                })).then((repeat) => {
                    expect(repeat.status).to.eq(200);
                    expect(repeat.body.action).to.eq('already_created');
                    expect(repeat.body.batch).to.eq(batchId);

                    // Invalid beneficiary is refused with a typed error.
                    return cy.window().then((win) => adminRest(win).callCommercial('/settlement/batches', {
                        method: 'POST',
                        body: JSON.stringify({ beneficiary_type: 'representative', beneficiary: 99999999, key: key + '-bad' }),
                    }));
                });
            });
        }).then((invalid) => {
            expect(invalid.status, 'an unknown beneficiary is refused').to.be.oneOf([400, 404, 422]);
            expect(invalid.body && invalid.body.data && invalid.body.data.code_detail).to.be.a('string');

            // The stored batch keeps its immutable state and offers no payment step.
            return cy.window().then((win) => adminRest(win).callCommercial('/settlement/batches/' + batchId)).then((detail) => {
                expect(detail.status).to.eq(200);
                const batch = detail.body.batch || {};
                expect(['draft', 'cancelled'], 'the empty batch is not active').to.include(batch.status);
                expect(batch).to.not.have.property('amount');

                // Approval and dispatch are refused for a non-ready batch.
                return cy.window().then((win) => adminRest(win).callCommercial('/settlement/batches/' + batchId + '/approve', {
                    method: 'POST',
                    body: JSON.stringify({ note: 'audit probe' }),
                })).then((approve) => {
                    expect([400, 404, 409, 422], 'approval of a non-ready batch is refused').to.include(approve.status);
                    expect(approve.body && approve.body.code, 'the approval refusal is typed').to.be.a('string');
                    return cy.window().then((win) => adminRest(win).callCommercial('/settlement/batches/' + batchId)).then((afterApprove) => {
                        const stored = afterApprove.body.batch || {};
                        expect(['draft', 'cancelled'], 'a refused approval leaves the batch status unchanged').to.include(stored.status);
                        return cy.window().then((win) => adminRest(win).callCommercial('/settlement/batches/' + batchId + '/payment/dispatch', {
                            method: 'POST',
                            body: JSON.stringify({}),
                        }));
                    });
                });
            });
        }).then((dispatch) => {
            expect([400, 404, 409, 422], 'payment dispatch of a non-approved batch is refused').to.include(dispatch.status);
            expect(dispatch.body && dispatch.body.code, 'the dispatch refusal is typed').to.be.a('string');
        });
    });

    itE2e('approving and dispatching an unknown settlement batch are typed refusals (no transfer)', () => {
        cy.window().then((win) => adminRest(win).callCommercial('/settlement/batches/99999999/approve', {
            method: 'POST',
            body: JSON.stringify({}),
        })).then(({ status, body }) => {
            expect([400, 404], 'approval of an unknown batch is refused').to.include(status);
            expect(body && body.data && body.data.code_detail).to.be.a('string');
        });

        cy.window().then((win) => adminRest(win).callCommercial('/settlement/batches/99999999/payment/dispatch', {
            method: 'POST',
            body: JSON.stringify({}),
        })).then(({ status }) => {
            expect([400, 404], 'dispatch of an unknown batch is refused').to.include(status);
        });
    });
});

describe('participant boundary — administrator and settlement routes', () => {
    itE2e('a representative portal identity is refused every administrator and settlement write route', () => {
        Cypress.config('pageLoadTimeout', 120000);
        loginAs('sma_e2e_mapped_rep');
        cy.visit('/my-account/synergy-portal/');
        cy.get('[data-testid="portal-role"]', { timeout: 40000 }).should('exist');

        cy.window().then((win) => {
            const checks = [
                ['/wp-json/sma-commercial/v1/settlement/batches', 'POST', {}],
                ['/wp-json/sma-commercial/v1/settlement/batches', 'GET', null],
                ['/wp-json/sma-commercial/v1/settlement/batches/1/approve', 'POST', {}],
                ['/wp-json/sma-commercial/v1/financial/adjustments', 'POST', { beneficiary_type: 'representative', beneficiary: 213, direction: 'increase', amount: '1', currency: 'IRR', reason: 'x' }],
            ];
            return checks.reduce(
                (chain, [path, method, body]) => chain.then(() => portalRest(win, path, {
                    method,
                    body: body ? JSON.stringify(body) : undefined,
                }).then(({ status }) => {
                    expect([401, 403], method + ' ' + path + ' refuses a participant').to.include(status);
                })),
                Promise.resolve()
            );
        });
    });
});
