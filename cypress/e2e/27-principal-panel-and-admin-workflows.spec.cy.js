/**
 * E2E 27 — Principal / Business Manager panel and administrator gap-closure
 * workflows (gap-closure mission).
 *
 * Verifies:
 *   - a bound non-administrator resolves as role `principal` and sees only
 *     the principal sections (no orders/financials/legacy), the panel data
 *     and the principal help guide;
 *   - escalation requests are stored and shown in the manager panel;
 *   - another role and anonymous callers are refused on the principal routes;
 *   - administrator customer create/edit works through the admin UI;
 *   - agreement template, agreement create and status change work through
 *     the administrator API and the agreements screen exposes the controls;
 *   - the settlement screen creates a batch through the UI (draft/empty
 *     handling stays on the server; no amount field exists in the dialog);
 *   - Businesses shows the Business Managers card, the seeded binding is
 *     listed, and binding an Administrator account is refused.
 *
 * Fixtures (tests/live/verification-fixture.php seed):
 *   sma_e2e_manager   non-admin subscriber bound to provider:dokan:<vendor>
 *   sma_e2e_mapped_rep / sma_e2e_marketer / sma_e2e_portal_vendor
 */

import { itE2e } from '../support/e2e-gate';

const FIXTURE_PASSWORD = 'Sma-E2E-Fixture-#2026!';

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
    const nonce = String(
        (win.smaPortalApp && win.smaPortalApp.wpRestNonce)
        || (win.smaClientApp && win.smaClientApp.wpRestNonce)
        || ''
    );
    return win.fetch(path, {
        ...options,
        headers: {
            Accept: 'application/json',
            'X-WP-Nonce': nonce,
            ...(options.headers || {}),
        },
    }).then(async (res) => ({ status: res.status, body: await res.json().catch(() => null) }));
}

function adminRest(win) {
    const settings = win.smaAdminApp || {};
    const root = String(settings.restRoot || '/wp-json/sma-admin/v1').replace(/\/$/, '');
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
    return { call, callCommercial, nonce };
}

function topicIds(body) {
    const ids = [];
    (body && Array.isArray(body.chapters) ? body.chapters : []).forEach((chapter) => {
        (chapter.topics || []).forEach((topic) => ids.push(topic.id));
    });
    return ids;
}

describe('principal panel — Business Manager scope', () => {
    beforeEach(() => {
        Cypress.config('pageLoadTimeout', 120000);
        loginAs('sma_e2e_manager');
    });

    itE2e('the bound manager resolves as principal and gets only the principal sections', () => {
        cy.visit('/my-account/synergy-portal/');
        cy.get('[data-testid="principal-panel"]', { timeout: 40000 }).should('exist');
        cy.get('[data-testid="principal-card-representatives"]').should('exist');
        cy.get('[data-testid="portal-nav-subordinates"]').should('exist');
        cy.get('[data-testid="portal-nav-agreements"]').should('exist');
        cy.get('[data-testid="portal-nav-customers"]').should('exist');
        cy.get('[data-testid="portal-nav-commissions"]').should('exist');
        cy.get('[data-testid="portal-nav-escalations"]').should('exist');
        cy.get('[data-testid="portal-nav-help"]').should('exist');
        cy.get('[data-testid="portal-nav-orders"]').should('not.exist');
        cy.get('[data-testid="portal-nav-financials"]').should('not.exist');

        cy.window().then((win) => portalRest(win, '/wp-json/sma-commercial/v1/portal/context')).then(({ status, body }) => {
            expect(status, 'the context route succeeds').to.eq(200);
            expect(body.role, 'the server resolves the bound manager as principal').to.eq('principal');
            expect(body.sections, 'principal sections are server-scoped').to.include('subordinates');
            expect(body.sections).to.include('escalations');
            expect(body.sections).to.not.include('orders');
            expect(body.principal && body.principal.key, 'the context names the bound Principal').to.match(/^(provider:dokan:|single_vendor:)/);
        });

        cy.window().then((win) => portalRest(win, '/wp-json/sma-commercial/v1/portal/principal/overview')).then(({ status, body }) => {
            expect(status, 'the principal overview succeeds').to.eq(200);
            expect(body.counts, 'overview carries counts').to.be.an('object');
            expect(body.counts).to.have.property('representatives_total');
        });

        cy.window().then((win) => portalRest(win, '/wp-json/sma-commercial/v1/portal/principal/subordinates')).then(({ status, body }) => {
            expect(status, 'subordinates succeeds').to.eq(200);
            expect(body.items, 'the subordinate network is listed').to.be.an('array');
        });

        cy.get('[data-testid="portal-nav-subordinates"]').click({ force: true });
        cy.get('[data-testid="principal-subordinates"]', { timeout: 30000 }).should('exist');
        cy.get('[data-testid="principal-subordinates-table"]').should('contain', 'SMA E2E');

        cy.get('[data-testid="portal-nav-customers"]').click({ force: true });
        cy.get('[data-testid="principal-customers"]', { timeout: 30000 }).should('exist');

        cy.get('[data-testid="portal-nav-commissions"]').click({ force: true });
        cy.get('[data-testid="principal-commissions"]', { timeout: 30000 }).should('exist');

        cy.screenshot('principal-panel/overview');
    });

    itE2e('an escalation request from the manager is stored and listed', () => {
        const subject = 'E2E escalation ' + Date.now();
        cy.visit('/my-account/synergy-portal/');
        cy.get('[data-testid="portal-nav-escalations"]', { timeout: 40000 }).click({ force: true });
        cy.get('[data-testid="principal-escalations"]', { timeout: 30000 }).should('exist');
        cy.get('[data-testid="principal-escalation-subject"]').type(subject, { force: true });
        cy.get('[data-testid="principal-escalation-message"]').type('Please review the E2E request.', { force: true });
        cy.get('[data-testid="principal-escalation-submit"]').click({ force: true });
        cy.get('[data-testid="principal-escalation-feedback"]', { timeout: 30000 }).should('exist');
        cy.get('[data-testid="principal-escalations-table"]', { timeout: 30000 }).should('contain', subject);
        cy.screenshot('principal-panel/escalations');
    });

    itE2e('the principal guide is served with the principal flag and no admin chapters', () => {
        cy.visit('/my-account/synergy-portal/');
        cy.get('[data-testid="portal-nav-help"]', { timeout: 40000 }).click({ force: true });
        cy.get('[data-testid="portal-help"]', { timeout: 30000 }).should('exist');
        cy.get('[data-testid="portal-help-guide"]').should('contain', 'principal');

        cy.window().then((win) => portalRest(win, '/wp-json/sma-commercial/v1/portal/help?lang=en')).then(({ status, body }) => {
            expect(status).to.eq(200);
            expect(body.guide, 'the principal guide is served').to.eq('principal');
            expect(body.flags && body.flags.principal_manager, 'the manager flag is set').to.eq(true);
            expect(topicIds(body), 'the escalation topic is present').to.include('escalation-request');
            const chapters = (body.chapters || []).map((chapter) => chapter.id);
            ['settlement', 'withdrawals', 'configuration', 'operations'].forEach((adminChapter) => {
                expect(chapters, 'no administrator chapter leaks').to.not.include(adminChapter);
            });
            expect(JSON.stringify(body)).to.not.contain('manage_options');
        });
    });
});

describe('principal panel — cross-role refusal', () => {
    itE2e('anonymous callers are refused on the principal routes', () => {
        cy.clearCookies();
        cy.clearAllLocalStorage();
        cy.clearAllSessionStorage();
        ['/wp-json/sma-commercial/v1/portal/principal/overview', '/wp-json/sma-commercial/v1/portal/principal/escalations'].forEach((url) => {
            cy.request({ url, failOnStatusCode: false }).then((response) => {
                expect(response.status, url + ' refuses an anonymous caller').to.be.oneOf([401, 403]);
            });
        });
    });

    itE2e('a representative is refused on the principal routes', () => {
        loginAs('sma_e2e_mapped_rep');
        cy.visit('/my-account/synergy-portal/');
        cy.get('[data-testid="portal-nav-dashboard"]', { timeout: 40000 }).should('exist');
        cy.get('[data-testid="portal-nav-subordinates"]').should('not.exist');

        ['/wp-json/sma-commercial/v1/portal/principal/overview', '/wp-json/sma-commercial/v1/portal/principal/subordinates', '/wp-json/sma-commercial/v1/portal/principal/escalations'].forEach((path) => {
            cy.window().then((win) => portalRest(win, path)).then(({ status, body }) => {
                expect(status, path + ' refuses a representative').to.eq(403);
                expect(body && body.items, 'no principal data is returned').to.be.undefined;
            });
        });
    });
});

describe('administrator gap-closure workflows', () => {
    beforeEach(() => {
        Cypress.config('pageLoadTimeout', 120000);
        cy.session('admin-gap', () => cy.wpAdminLogin());
    });

    itE2e('the customers screen creates and edits a customer (no password field)', () => {
        const stamp = Date.now();
        const login = 'sma_e2e_cust_' + stamp;
        cy.visitAdminApp('#/customers');
        cy.get('[data-testid="customers-create"]', { timeout: 60000 }).click();
        cy.get('[data-testid="customer-login"] input, input[data-testid="customer-login"]').first().clear().type(login);
        cy.get('[data-testid="customer-email"] input, input[data-testid="customer-email"]').first().clear().type(login + '@example.test');
        cy.get('[data-testid="customer-display-name"] input, input[data-testid="customer-display-name"]').first().clear().type('Original Name');
        cy.get('[role="dialog"]').should('not.contain', 'password');
        cy.get('[data-testid="customer-save"]').click();
        cy.get('#sma-admin-root', { timeout: 60000 }).should('contain', login);

        cy.contains('[role="row"]', login).within(() => {
            cy.get('[data-testid^="customer-edit-"]').first().click();
        });
        cy.get('[data-testid="customer-display-name"] input, input[data-testid="customer-display-name"]').first().clear().type('Updated Name ' + stamp);
        cy.get('[data-testid="customer-save"]').click();
        cy.get('#sma-admin-root', { timeout: 60000 }).should('contain', 'Updated Name ' + stamp);
        cy.screenshot('gap-closure/customers');
    });

    itE2e('the agreements screen exposes create, templates and status controls', () => {
        cy.visitAdminApp('#/agreements');
        cy.get('[data-testid="agreement-create"]', { timeout: 60000 }).should('exist');
        cy.get('[data-testid="agreement-templates-open"]').should('exist');
        cy.get('[data-testid="agreement-templates-open"]').click();
        cy.get('[role="dialog"] input[data-testid="template-name"]').should('exist');
        cy.get('[role="dialog"]').contains('button', /^بستن$|^Close$/).click();
        cy.get('[role="dialog"]').should('not.exist');
        cy.get('[data-testid="agreement-create"]').click();
        cy.get('[role="dialog"]').should('exist');
        cy.get('[role="dialog"]').contains('button', /^لغو$|^Cancel$/).click();
        cy.screenshot('gap-closure/agreements');
    });

    itE2e('agreement template, agreement creation and status change work through the administrator API', () => {
        cy.visitAdminApp('#/dashboard');
        cy.window().then((win) => {
            const { call } = adminRest(win);
            const stamp = Date.now();
            let vendorId = 0;
            let partyId = 0;
            let agreementId = 0;

            return call('/ecosystem/agreement-templates', {
                method: 'POST',
                body: JSON.stringify({ name: 'E2E template ' + stamp, category: 'marketers', status: 'approved', terms: { note: 'e2e' } }),
            })
                .then(({ status, body }) => {
                    expect(status, 'template save succeeds').to.eq(200);
                    expect(body.template && body.template.name, 'the template is returned').to.contain('E2E template');
                    return call('/representatives?search=sma_e2e_mapped_rep&per_page=5');
                })
                .then(({ status, body }) => {
                    expect(status, 'representatives read succeeds').to.eq(200);
                    const vendor = (body.items || []).find((row) => row.user_login === 'sma_e2e_mapped_rep') || (body.items || [])[0];
                    expect(vendor, 'the mapped representative fixture exists').to.be.an('object');
                    vendorId = Number(vendor.id);
                    return call('/ecosystem/marketers?search=sma_e2e_marketer');
                })
                .then(({ status, body }) => {
                    expect(status, 'marketers read succeeds').to.eq(200);
                    const marketer = (body.items || []).find((row) => row.user_login === 'sma_e2e_marketer') || (body.items || [])[0];
                    expect(marketer, 'the marketer fixture exists').to.be.an('object');
                    partyId = Number(marketer.user_id);
                    return call('/ecosystem/agreements', {
                        method: 'POST',
                        body: JSON.stringify({
                            category: 'marketers',
                            vendor: vendorId,
                            party: partyId,
                            status: 'active',
                            terms: { note: 'e2e agreement' },
                        }),
                    });
                })
                .then(({ status, body }) => {
                    expect(status, 'agreement creation succeeds').to.eq(200);
                    expect(body.id, 'the created agreement id is returned').to.be.a('number');
                    agreementId = Number(body.id);
                    return call('/ecosystem/agreements/' + agreementId + '/status', {
                        method: 'POST',
                        body: JSON.stringify({ status: 'suspended' }),
                    });
                })
                .then(({ status }) => {
                    expect(status, 'status change succeeds').to.eq(200);
                    return call('/ecosystem/agreements?category=marketers&status=suspended&per_page=50');
                })
                .then(({ status, body }) => {
                    expect(status, 'agreements read succeeds').to.eq(200);
                    const created = (body.items || []).find((row) => Number(row.id) === agreementId);
                    expect(created, 'the created agreement is in suspended state').to.be.an('object');
                    expect(created.status).to.eq('suspended');
                });
        });
    });

    itE2e('the settlement screen creates a batch and the dialog has no amount field', () => {
        cy.visitAdminApp('#/settlement');
        cy.window().then((win) => {
            const { call } = adminRest(win);
            return call('/representatives?search=sma_e2e_mapped_rep&per_page=5');
        }).then(({ status, body }) => {
            expect(status, 'representatives read succeeds').to.eq(200);
            const rep = (body.items || []).find((row) => row.user_login === 'sma_e2e_mapped_rep') || (body.items || [])[0];
            expect(rep, 'the mapped representative fixture exists').to.be.an('object');

            cy.get('[data-testid="settlement-create-batch"]', { timeout: 60000 }).click();
            cy.get('[role="dialog"]').should('exist');
            cy.get('[role="dialog"]').within(() => {
                cy.get('input').should('not.have.attr', 'type', 'number');
            });
            cy.get('[data-testid="batch-beneficiary"] input, input[data-testid="batch-beneficiary"]')
                .first()
                .clear()
                .type(String(rep.id));
            cy.intercept('POST', '**/sma-commercial/v1/settlement/batches').as('createBatch');
            cy.get('[data-testid="batch-submit"]').click();
            cy.wait('@createBatch', { timeout: 60000 }).then((interception) => {
                expect(interception.response.statusCode, 'batch creation is accepted').to.eq(200);
                expect(interception.request.body).to.have.property('key');
                expect(interception.request.body).to.not.have.property('amount');
            });
            cy.get('[data-testid="batch-submit"]', { timeout: 30000 }).should('not.exist');
        });
        cy.screenshot('gap-closure/settlement-create');
    });

    itE2e('Businesses shows the Business Managers card and refuses an Administrator binding', () => {
        cy.visitAdminApp('#/principals');
        cy.get('[data-testid="manager-principal"]', { timeout: 60000 }).should('exist');
        cy.window().then((win) => {
            const { call, nonce } = adminRest(win);
            return win
                .fetch('/wp-json/wp/v2/users/me', { headers: { 'X-WP-Nonce': nonce } })
                .then((res) => res.json().catch(() => null))
                .then((me) => {
                    expect(me && me.id, 'the admin user id is available').to.be.a('number');
                    return call('/principals/managers', {
                        method: 'POST',
                        body: JSON.stringify({ principal: 'single_vendor:site:1', user_id: Number(me.id), reason: 'e2e refusal probe' }),
                    });
                })
                .then(({ status, body }) => {
                    expect(status, 'binding an Administrator account is refused').to.be.oneOf([400, 403, 409]);
                    expect(body && body.code, 'the refusal names the reason').to.contain('manager_is_admin');
                })
                .then(() => call('/principals/managers'))
                .then(({ status, body }) => {
                    expect(status, 'manager list read succeeds').to.eq(200);
                    const managers = body.items || [];
                    expect(managers.length, 'at least one Business Manager binding exists').to.be.greaterThan(0);
                });
        });
        cy.screenshot('gap-closure/principals-managers');
    });
});
