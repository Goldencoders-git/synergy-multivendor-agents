/**
 * E2E 28 — Full portal coverage for every participant actor.
 *
 * Actors: Representative, Affiliate, Marketer, Customer.
 * Covers each actor's complete available experience: dashboard, agreements,
 * supervision, orders (Marketer only), financials, notifications, legacy
 * links (Representative only), Help Center, language toggle (RTL/LTR), and
 * server-side refusals of routes outside the actor's audience.
 *
 * Fixtures (tests/live/verification-fixture.php seed):
 *   sma_e2e_mapped_rep  representative supervising sma_e2e_marketer
 *   sma_e2e_marketer    active Online marketer
 *   sma_e2e_affiliate   active affiliate + active affiliates agreement
 *   sma_e2e_client_a    customer with one fixture order
 */

import { itE2e } from '../support/e2e-gate';

const FIXTURE_PASSWORD = 'Sma-E2E-Fixture-#2026!';
const VENDOR_STORE = 'SMA E2E Vendor Store';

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
        credentials: 'same-origin',
        headers: {
            Accept: 'application/json',
            'X-WP-Nonce': nonce,
            ...(options.headers || {}),
        },
    }).then(async (res) => ({ status: res.status, body: await res.json().catch(() => null) }));
}

function navItem(section) {
    return cy.get('[data-testid="portal-nav-' + section + '"]', { timeout: 40000 });
}

describe('portal — representative full experience', () => {
    beforeEach(() => {
        Cypress.config('pageLoadTimeout', 120000);
        loginAs('sma_e2e_mapped_rep');
        cy.visit('/my-account/synergy-portal/');
    });

    itE2e('the representative opens every allowed section and sees real scoped data', () => {
        cy.get('[data-testid="portal-role"]', { timeout: 40000 }).should('contain', 'نماینده');
        cy.get('[data-testid="portal-principal"]').should('contain', VENDOR_STORE);

        ['dashboard', 'agreements', 'supervision', 'withdrawals', 'financials', 'notifications', 'legacy', 'help'].forEach((section) => {
            navItem(section).should('exist');
        });
        navItem('orders').should('not.exist');

        cy.get('[data-testid="portal-card-agreements"]', { timeout: 20000 }).should('contain', '1');
        cy.get('[data-testid="portal-card-supervision"]').should('exist');

        // Agreements: the single active agreement of this principal scope.
        navItem('agreements').click({ force: true });
        cy.get('[data-testid="portal-agreements-table"]', { timeout: 30000 }).should('exist');
        cy.get('[data-testid="portal-agreements-table"] tbody tr').should('have.length.at.least', 1);

        // Supervision: the direct marketer of this representative.
        navItem('supervision').click({ force: true });
        cy.get('[data-testid="portal-supervision-table"]', { timeout: 30000 }).should('contain', 'SMA E2E Marketer');

        // Financials: read-only projection renders either amounts or a typed notice.
        navItem('financials').click({ force: true });
        cy.get('[data-testid="portal-financials"]', { timeout: 30000 }).should('exist');

        // Notifications: own inbox and preferences surface.
        navItem('notifications').click({ force: true });
        cy.get('[data-testid="notifications-screen"]', { timeout: 30000 }).should('exist');
        cy.get('[data-testid="notifications-unread"]').should('exist');
        cy.get('[data-testid="notifications-preferences"]', { timeout: 30000 }).should('exist');

        // Withdrawals live in the portal (PO decision 2026-12-17).
        navItem('withdrawals').click({ force: true });
        cy.get('[data-testid="portal-withdrawals"]', { timeout: 30000 }).should('exist');

        // Legacy coexistence links are server-supplied (dashboard + documents).
        navItem('legacy').click({ force: true });
        cy.get('[data-testid="portal-legacy"]', { timeout: 30000 }).should('exist');
        cy.get('[data-testid="portal-legacy-links"] a').should('have.length', 2);
        cy.document().then((doc) => {
            expect(doc.body.innerHTML, 'no retired withdraw link is rendered').to.not.contain('representative-withdraw-');
        });

        // Help Center guide for the representative.
        navItem('help').click({ force: true });
        cy.get('[data-testid="portal-help"]', { timeout: 30000 }).should('exist');
        cy.get('[data-testid="portal-help-guide"]').should('contain', 'representative');

        cy.screenshot('portal-audit/representative-all-sections');
    });

    itE2e('the representative portal API refuses routes of every other actor', () => {
        // Wait budget only: the chain makes 5-8 sequential REST calls on a slow
        // local host; assertions are unchanged.
        cy.window().then({ timeout: 120000 }, (win) => {
            const refusals = [
                ['/wp-json/sma-commercial/v1/portal/orders', [403]],
                ['/wp-json/sma-commercial/v1/portal/customers', [403]],
                ['/wp-json/sma-commercial/v1/portal/principal/overview', [403]],
                ['/wp-json/sma-commercial/v1/portal/principal/subordinates', [403]],
                ['/wp-json/sma-commercial/v1/portal/client-help', [403]],
                ['/wp-json/sma-commercial/v1/portal/client-orders', [403]],
                ['/wp-json/sma-admin/v1/help', [401, 403]],
                ['/wp-json/sma-admin/v1/customers', [401, 403]],
            ];

            return refusals.reduce(
                (chain, [path, allowed]) => chain.then(() => portalRest(win, path).then(({ status, body }) => {
                    expect(allowed, path + ' refuses this actor').to.include(status);
                    if (body && typeof body === 'object') {
                        expect(body, path + ' leaks no list envelope').to.not.have.property('items');
                    }
                })),
                Promise.resolve()
            );
        });
    });

    itE2e('the portal language toggle switches the representative panel between RTL Persian and LTR English', () => {
        cy.get('.sma-portal', { timeout: 40000 }).should('have.attr', 'dir', 'rtl');
        cy.get('[data-testid="portal-language-toggle"]').click({ force: true });
        cy.get('.sma-portal', { timeout: 20000 }).should('have.attr', 'dir', 'ltr');
        cy.get('html').should('have.attr', 'lang', 'en');
        navItem('help').click({ force: true });
        cy.get('[data-testid="portal-help"]', { timeout: 30000 }).should('exist');
        cy.get('[data-testid="portal-help-guide"]').should('contain', 'representative');
        cy.screenshot('portal-audit/representative-english');

        cy.get('[data-testid="portal-language-toggle"]').click({ force: true });
        cy.get('.sma-portal', { timeout: 20000 }).should('have.attr', 'dir', 'rtl');
        cy.get('html').should('have.attr', 'lang', 'fa');
    });
});

describe('portal — affiliate full experience', () => {
    beforeEach(() => {
        Cypress.config('pageLoadTimeout', 120000);
        loginAs('sma_e2e_affiliate');
        cy.visit('/my-account/synergy-portal/');
    });

    itE2e('the affiliate opens every allowed section and sees only its own affiliation', () => {
        cy.get('[data-testid="portal-role"]', { timeout: 40000 }).should('contain', 'افیلیت');
        cy.get('[data-testid="portal-principal"]').should('contain', VENDOR_STORE);

        ['dashboard', 'agreements', 'supervision', 'financials', 'notifications', 'help'].forEach((section) => {
            navItem(section).should('exist');
        });
        navItem('orders').should('not.exist');
        navItem('legacy').should('not.exist');

        navItem('agreements').click({ force: true });
        cy.get('[data-testid="portal-agreements-table"]', { timeout: 30000 }).should('exist');
        cy.get('[data-testid="portal-agreements-table"] tbody tr').should('have.length.at.least', 1);

        navItem('supervision').click({ force: true });
        cy.get('[data-testid="portal-affiliations-table"]', { timeout: 30000 }).should('contain', 'SMA E2E Vendor');

        navItem('financials').click({ force: true });
        cy.get('[data-testid="portal-financials"]', { timeout: 30000 }).should('exist');

        navItem('notifications').click({ force: true });
        cy.get('[data-testid="notifications-screen"]', { timeout: 30000 }).should('exist');

        navItem('help').click({ force: true });
        cy.get('[data-testid="portal-help-guide"]', { timeout: 30000 }).should('contain', 'affiliate');

        cy.screenshot('portal-audit/affiliate-all-sections');
    });

    itE2e('the affiliate portal API refuses other actors and English/fa guides are distinct', () => {
        // Wait budget only: the chain makes 5-8 sequential REST calls on a slow
        // local host; assertions are unchanged.
        cy.window().then({ timeout: 120000 }, (win) => {
            const refusals = [
                '/wp-json/sma-commercial/v1/portal/orders',
                '/wp-json/sma-commercial/v1/portal/customers',
                '/wp-json/sma-commercial/v1/portal/principal/overview',
                '/wp-json/sma-commercial/v1/portal/client-help',
                '/wp-json/sma-commercial/v1/portal/client-orders',
            ];
            return refusals.reduce(
                (chain, path) => chain.then(() => portalRest(win, path).then(({ status }) => {
                    expect([401, 403], path + ' refuses the affiliate').to.include(status);
                })),
                Promise.resolve()
            );
        });

        cy.window().then((win) => portalRest(win, '/wp-json/sma-commercial/v1/portal/help?lang=en')).then(({ status, body }) => {
            expect(status).to.eq(200);
            expect(body.guide).to.eq('affiliate');
            expect(body.locale).to.eq('en');
            expect(JSON.stringify(body)).to.not.contain('manage_options');
        });

        cy.window().then((win) => portalRest(win, '/wp-json/sma-commercial/v1/portal/help?lang=fa')).then(({ status, body }) => {
            expect(status).to.eq(200);
            expect(body.guide).to.eq('affiliate');
            expect(body.locale).to.eq('fa');
        });

        cy.window().then((win) => portalRest(win, '/wp-json/sma-admin/v1/ecosystem/affiliates')).then(({ status }) => {
            expect([401, 403], 'an affiliate cannot read the administrator affiliate list').to.include(status);
        });
    });
});

describe('portal — marketer full experience', () => {
    beforeEach(() => {
        Cypress.config('pageLoadTimeout', 120000);
        loginAs('sma_e2e_marketer');
        cy.visit('/my-account/synergy-portal/');
    });

    itE2e('the marketer opens every allowed section and sees supervision, orders and financials', () => {
        cy.get('[data-testid="portal-role"]', { timeout: 40000 }).should('contain', 'بازاریاب');
        cy.get('[data-testid="portal-principal"]').should('contain', VENDOR_STORE);

        ['dashboard', 'agreements', 'supervision', 'orders', 'financials', 'notifications', 'help'].forEach((section) => {
            navItem(section).should('exist');
        });
        navItem('legacy').should('not.exist');

        navItem('orders').click({ force: true });
        cy.get('[data-testid="portal-orders"]', { timeout: 30000 }).should('exist');

        navItem('agreements').click({ force: true });
        cy.get('[data-testid="portal-agreements-table"]', { timeout: 30000 }).should('exist');

        navItem('supervision').click({ force: true });
        cy.get('[data-testid="portal-supervisor-name"]', { timeout: 30000 }).should('exist');
        cy.get('[data-testid="portal-access-mode"]').should('exist');
        cy.get('[data-testid="portal-contact-access"]').should('exist');

        navItem('financials').click({ force: true });
        cy.get('[data-testid="portal-financials"]', { timeout: 30000 }).should('exist');

        navItem('notifications').click({ force: true });
        cy.get('[data-testid="notifications-screen"]', { timeout: 30000 }).should('exist');

        navItem('help').click({ force: true });
        cy.get('[data-testid="portal-help-guide"]', { timeout: 30000 }).should('contain', 'marketer');

        cy.screenshot('portal-audit/marketer-all-sections');
    });

    itE2e('the Online marketer is refused customer contact and every other actor route', () => {
        cy.window().then((win) => portalRest(win, '/wp-json/sma-commercial/v1/portal/context')).then(({ status, body }) => {
            expect(status).to.eq(200);
            expect(body.role).to.eq('marketer');
            expect(body.sections).to.include('orders');
            expect(body.sections).to.not.include('legacy');
            expect(body.marketer, 'the marketer mode is server-derived').to.be.an('object');
            expect(body.marketer.contact_access, 'Online mode hides contact access').to.eq(false);
        });

        // Wait budget only: the chain makes 5-8 sequential REST calls on a slow
        // local host; assertions are unchanged.
        cy.window().then({ timeout: 120000 }, (win) => {
            const refusals = [
                ['/wp-json/sma-commercial/v1/portal/customers', [403]],
                ['/wp-json/sma-commercial/v1/portal/principal/overview', [403]],
                ['/wp-json/sma-commercial/v1/portal/client-help', [403]],
                ['/wp-json/sma-commercial/v1/portal/client-orders', [403]],
                ['/wp-json/sma-admin/v1/help', [401, 403]],
            ];
            return refusals.reduce(
                (chain, [path, allowed]) => chain.then(() => portalRest(win, path).then(({ status }) => {
                    expect(allowed, path + ' refuses the Online marketer').to.include(status);
                })),
                Promise.resolve()
            );
        });
    });
});

describe('portal — customer client experience', () => {
    beforeEach(() => {
        Cypress.config('pageLoadTimeout', 120000);
        loginAs('sma_e2e_client_a');
        cy.visit('/my-account/synergy-client/');
    });

    itE2e('the customer sees own orders, help and search, and switches to English LTR', () => {
        cy.get('[data-testid="client-orders"]', { timeout: 40000 }).should('exist');
        cy.get('[data-testid="client-order-row"]').should('have.length.at.least', 1);
        cy.get('[data-testid="client-order-id"]').first().invoke('text').should('match', /^\d+$/);

        cy.get('[data-testid="client-help-toggle"]').click({ force: true });
        cy.get('[data-testid="client-help"]', { timeout: 30000 }).should('exist');
        cy.get('[data-testid="portal-help-topic-own-orders"]', { timeout: 20000 }).should('exist');
        cy.get('[data-testid="portal-help-search"]').clear({ force: true }).type('zz-no-such-topic-zz', { force: true });
        cy.get('[data-testid="portal-help-empty"]', { timeout: 15000 }).should('exist');
        cy.get('[data-testid="portal-help-search"]').clear({ force: true });

        cy.get('.sma-portal', { timeout: 20000 }).should('have.attr', 'dir', 'rtl');
        cy.get('[data-testid="portal-language-toggle"]').click({ force: true });
        cy.get('.sma-portal', { timeout: 20000 }).should('have.attr', 'dir', 'ltr');
        cy.get('html').should('have.attr', 'lang', 'en');
        cy.screenshot('portal-audit/customer-english');
    });

    itE2e('the customer is refused every portal, admin and principal surface', () => {
        cy.window().then((win) => portalRest(win, '/wp-json/sma-commercial/v1/portal/client-orders')).then(({ status, body }) => {
            expect(status).to.eq(200);
            const rows = (body && body.items) || [];
            expect(rows.length).to.be.greaterThan(0);
            rows.forEach((row) => {
                expect(row.order_id).to.be.a('number');
                expect(row).to.have.property('order_status');
                expect(row).to.not.have.property('commission_amount');
            });
        });

        // Wait budget only: the chain makes 5-8 sequential REST calls on a slow
        // local host; assertions are unchanged.
        cy.window().then({ timeout: 120000 }, (win) => {
            const refusals = [
                '/wp-json/sma-commercial/v1/portal/context',
                '/wp-json/sma-commercial/v1/portal/orders',
                '/wp-json/sma-commercial/v1/portal/agreements',
                '/wp-json/sma-commercial/v1/portal/principal/overview',
                '/wp-json/sma-admin/v1/help',
                '/wp-json/sma-admin/v1/customers',
            ];
            return refusals.reduce(
                (chain, path) => chain.then(() => portalRest(win, path).then(({ status, body }) => {
                    expect([401, 403], path + ' refuses the customer').to.include(status);
                    if (body && typeof body === 'object') {
                        expect(body).to.not.have.property('items');
                    }
                })),
                Promise.resolve()
            );
        });
    });
});
