/**
 * E2E 26 — In-product Help Center (User Guide addendum).
 *
 * Verifies:
 *   - the Site Administrator guide loads inside the canonical app and search works;
 *   - each role receives only its own role/level-aware guide inside its panel;
 *   - level flags change the content (Representative with supervised marketers
 *     receives the subordinate-management topic; Online Marketer does not
 *     receive the customer-contact topic);
 *   - direct API access is authorized server-side (anonymous and cross-role
 *     refusals, no admin guide through a portal route).
 *
 * Fixtures (tests/live/verification-fixture.php seed):
 *   sma_e2e_mapped_rep   representative supervising sma_e2e_marketer
 *   sma_e2e_marketer     active marketer, Online mode (no contact access)
 *   sma_e2e_affiliate    active affiliate + active affiliates agreement
 *   sma_e2e_client_a     customer with one order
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

function restGet(path, win) {
    const nonce = String(
        (win.smaPortalApp && win.smaPortalApp.wpRestNonce)
        || (win.smaClientApp && win.smaClientApp.wpRestNonce)
        || ''
    );
    return win.fetch(path, {
        method: 'GET',
        credentials: 'same-origin',
        headers: {
            Accept: 'application/json',
            'X-WP-Nonce': nonce,
        },
    }).then(async (res) => ({ status: res.status, body: await res.json().catch(() => null) }));
}

function chapterIds(body) {
    return (body && Array.isArray(body.chapters) ? body.chapters : []).map((chapter) => chapter.id);
}

function topicIds(body) {
    const ids = [];
    (body && Array.isArray(body.chapters) ? body.chapters : []).forEach((chapter) => {
        (chapter.topics || []).forEach((topic) => ids.push(topic.id));
    });
    return ids;
}

describe('help center — site administrator', () => {
    beforeEach(() => {
        Cypress.config('pageLoadTimeout', 120000);
        cy.session('admin-help', () => cy.wpAdminLogin());
    });

    itE2e('the administrator guide opens in the canonical app and search narrows it', () => {
        cy.visitAdminApp('#/help');

        cy.get('[data-testid="help-center"]', { timeout: 30000 }).should('exist');
        cy.get('[data-testid^="help-chapter-"]').should('have.length.at.least', 10);
        cy.get('[data-testid="help-topic-admin-entry"]', { timeout: 15000 }).should('exist');

        cy.document().its('documentElement.lang').then((lang) => {
            const fa = lang.startsWith('fa');
            // The sidebar entry is visible in its own Help group.
            cy.contains(fa ? 'راهنمای کاربر' : 'User Guide').should('exist');

            // Search narrows the chapter list to matching topics only.
            cy.get('[data-testid="help-search"]').clear().type(fa ? 'برداشت' : 'withdrawal');
            cy.get('[data-testid="help-topic-admin-entry"]').should('not.exist');
            cy.get('[data-testid="help-chapter-withdrawals"]', { timeout: 15000 }).click();
            cy.get('[data-testid="help-topic-withdraw-decision"]', { timeout: 15000 }).should('exist');
        });

        // A search with no match shows the honest empty state.
        cy.get('[data-testid="help-search"]').clear().type('zz-no-such-topic-zz');
        cy.get('[data-testid="help-empty"]').should('exist');

        cy.get('[data-testid="help-search"]').clear();
        cy.get('[data-testid="help-topic-admin-entry"]', { timeout: 15000 }).should('exist');
        cy.screenshot('help-center/admin-guide');

        // A linked screen opens a real application route (in-app hash
        // navigation, no document reload).
        cy.get('[data-testid="help-topic-admin-entry"] a').click();
        cy.location('hash').should('include', '#/dashboard');
        cy.get('[data-testid="help-center"]').should('not.exist');
    });

    itE2e('a guide link points to an accessible administration screen', () => {
        cy.visitAdminApp('#/help');
        cy.get('[data-testid="help-chapter-representatives"]', { timeout: 30000 }).click();
        cy.get('[data-testid="help-topic-representatives-browse"]', { timeout: 15000 }).should('exist');
        cy.get('[data-testid="help-topic-representatives-browse"] a').click();
        cy.location('hash').should('include', '#/representatives');
        cy.get('[data-testid="help-center"]').should('not.exist');
    });
});

describe('help center — direct API authorization', () => {
    itE2e('an anonymous caller is refused on the admin and portal help routes', () => {
        cy.clearCookies();
        cy.clearAllLocalStorage();
        cy.clearAllSessionStorage();

        ['/wp-json/sma-admin/v1/help', '/wp-json/sma-commercial/v1/portal/help', '/wp-json/sma-commercial/v1/portal/client-help'].forEach((url) => {
            cy.request({ url, failOnStatusCode: false }).then((response) => {
                expect(response.status, url + ' refuses an anonymous caller').to.be.oneOf([401, 403]);
                if (response.body && typeof response.body === 'object') {
                    expect(response.body).to.not.have.property('chapters');
                }
            });
        });
    });

    itE2e('a non-administrator is refused on the admin help route', () => {
        loginAs('sma_e2e_marketer');
        cy.request({ url: '/wp-json/sma-admin/v1/help', failOnStatusCode: false }).then((response) => {
            expect(response.status, 'a marketer cannot read the administrator guide').to.be.oneOf([401, 403]);
        });
    });
});

describe('help center — representative', () => {
    itE2e('the representative panel shows the representative guide with subordinate management', () => {
        loginAs('sma_e2e_mapped_rep');
        cy.visit('/my-account/synergy-portal/');

        cy.get('[data-testid="portal-nav-help"]', { timeout: 30000 }).click({ force: true });
        cy.get('[data-testid="portal-help"]', { timeout: 20000 }).should('exist');
        cy.get('[data-testid="portal-help-guide"]').should('contain', 'representative');
        cy.get('[data-testid="portal-help-content"]').should('contain', 'پورتال شما');
        cy.get('[data-testid="portal-nav-orders"]').should('not.exist');

        cy.window().then((win) => restGet('/wp-json/sma-commercial/v1/portal/help?lang=fa', win)).then(({ status, body }) => {
            expect(status, 'the representative help route succeeds').to.eq(200);
            expect(body.guide).to.eq('representative');
            expect(body.locale).to.eq('fa');
            expect(body.flags.supervises_marketers, 'the fixture representative supervises a marketer').to.eq(true);
            expect(topicIds(body), 'a supervisor receives the subordinate-management topic').to.include('supervision-supervise');
            expect(chapterIds(body), 'no administrator chapter leaks into the portal guide').to.not.include('settlement');
            expect(body.audience).to.eq('representative');
        });

        // Search narrows the portal guide and an unmatched search is explicit.
        cy.get('[data-testid="portal-help-search"]').clear({ force: true }).type('zz-no-such-topic-zz', { force: true });
        cy.get('[data-testid="portal-help-empty"]', { timeout: 15000 }).should('exist');

        cy.get('[data-testid="portal-help-search"]').clear({ force: true }).type('افیلیت', { force: true });
        cy.get('[data-testid="portal-help-chapter-agreements"]', { timeout: 15000 }).click({ force: true });
        cy.get('[data-testid="portal-help-topic-agreements-view"]', { timeout: 15000 }).should('exist');

        cy.get('[data-testid="portal-help-search"]').clear({ force: true });
        cy.screenshot('help-center/representative-guide');
    });
});

describe('help center — marketer', () => {
    itE2e('the marketer panel shows the marketer guide and hides customer contact when Online', () => {
        loginAs('sma_e2e_marketer');
        cy.visit('/my-account/synergy-portal/');

        cy.get('[data-testid="portal-nav-help"]', { timeout: 30000 }).click({ force: true });
        cy.get('[data-testid="portal-help"]', { timeout: 20000 }).should('exist');
        cy.get('[data-testid="portal-help-guide"]').should('contain', 'marketer');
        cy.get('[data-testid="portal-help-content"]').should('contain', 'پورتال شما');

        cy.window().then((win) => restGet('/wp-json/sma-commercial/v1/portal/help?lang=en', win)).then(({ status, body }) => {
            expect(status).to.eq(200);
            expect(body.guide).to.eq('marketer');
            expect(body.locale).to.eq('en');
            expect(body.flags.contact_access, 'the fixture marketer is Online').to.eq(false);
            expect(topicIds(body), 'an Online marketer does not receive the contact topic').to.not.include('contact-access');
            expect(chapterIds(body)).to.not.include('settlement');
            expect(chapterIds(body)).to.not.include('withdrawals');
        });

        cy.window().then((win) => restGet('/wp-json/sma-commercial/v1/portal/client-help', win)).then(({ status }) => {
            expect(status, 'a marketer cannot read the customer guide').to.eq(403);
        });

        cy.screenshot('help-center/marketer-guide');
    });
});

describe('help center — affiliate', () => {
    itE2e('the affiliate panel shows the affiliate guide, role and active affiliations', () => {
        loginAs('sma_e2e_affiliate');
        cy.visit('/my-account/synergy-portal/');

        cy.get('[data-testid="portal-role"]', { timeout: 30000 }).should('contain', 'افیلیت');
        cy.get('[data-testid="portal-nav-orders"]').should('not.exist');

        cy.get('[data-testid="portal-nav-supervision"]').click({ force: true });
        cy.get('[data-testid="portal-affiliations-table"]', { timeout: 20000 }).should('contain', 'SMA E2E Vendor');

        cy.get('[data-testid="portal-nav-help"]').click({ force: true });
        cy.get('[data-testid="portal-help"]', { timeout: 20000 }).should('exist');
        cy.get('[data-testid="portal-help-guide"]').should('contain', 'affiliate');
        cy.get('[data-testid="portal-help-content"]').should('contain', 'پورتال شما');

        cy.window().then((win) => restGet('/wp-json/sma-commercial/v1/portal/help?lang=en', win)).then(({ status, body }) => {
            expect(status).to.eq(200);
            expect(body.guide).to.eq('affiliate');
            expect(body.audience).to.eq('affiliate');
            expect(topicIds(body)).to.include('active-affiliations');
            expect(topicIds(body)).to.not.include('supervision-supervise');
            expect(chapterIds(body)).to.not.include('settlement');
        });

        cy.screenshot('help-center/affiliate-guide');
    });
});

describe('help center — customer', () => {
    itE2e('the customer panel shows the customer guide and refuses the portal guide', () => {
        loginAs('sma_e2e_client_a');
        cy.visit('/my-account/synergy-client/');

        cy.get('[data-testid="client-help-toggle"]', { timeout: 30000 }).click({ force: true });
        cy.get('[data-testid="client-help"]', { timeout: 20000 }).should('exist');
        cy.get('[data-testid="client-help"] [data-testid="portal-help-topic-own-orders"]', { timeout: 15000 }).should('exist');

        cy.window().then((win) => restGet('/wp-json/sma-commercial/v1/portal/client-help?lang=en', win)).then(({ status, body }) => {
            expect(status).to.eq(200);
            expect(body.guide).to.eq('customer');
            expect(body.audience).to.eq('customer');
            expect(JSON.stringify(body).toLowerCase()).to.not.contain('manage_options');
            expect(chapterIds(body)).to.not.include('settlement');
        });

        cy.window().then((win) => restGet('/wp-json/sma-commercial/v1/portal/help', win)).then(({ status }) => {
            expect(status, 'a customer cannot read the participant portal guide').to.eq(403);
        });

        cy.screenshot('help-center/customer-guide');
    });
});
