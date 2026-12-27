/**
 * E2E 30 — Help Center localization, guide links and responsive checks
 * (product audit 2026-12-16).
 *
 * Covers:
 *   - every role receives a valid English and Persian guide with identical
 *     chapter/topic structure and different localized text;
 *   - non-administrator guides never contain administrator capabilities or
 *     administrator chapters;
 *   - guide links navigate to the matching section for Representative,
 *     Principal, Marketer and Affiliate;
 *   - the Help screens and Principal panel hold a narrow mobile viewport
 *     (390 px) without horizontal overflow of the portal/app surface.
 */

import { itE2e } from '../support/e2e-gate';

const FIXTURE_PASSWORD = 'Sma-E2E-Fixture-#2026!';

function loginAs(user) {
    cy.session(['help-' + user, FIXTURE_PASSWORD], () => {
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

function restGet(win, path) {
    const nonce = String(
        (win.smaAdminApp && win.smaAdminApp.wpRestNonce)
        || (win.smaPortalApp && win.smaPortalApp.wpRestNonce)
        || (win.smaClientApp && win.smaClientApp.wpRestNonce)
        || ''
    );
    return win.fetch(path, {
        method: 'GET',
        credentials: 'same-origin',
        headers: { Accept: 'application/json', 'X-WP-Nonce': nonce },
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

function parity(pair, guide, role) {
    const en = pair[0];
    const fa = pair[1];
    expect(en.status, guide + ' en status').to.eq(200);
    expect(fa.status, guide + ' fa status').to.eq(200);
    expect(en.body.guide, 'en guide key').to.eq(guide);
    expect(fa.body.guide, 'fa guide key').to.eq(guide);
    expect(en.body.locale, 'en locale').to.eq('en');
    expect(fa.body.locale, 'fa locale').to.eq('fa');
    expect(chapterIds(en.body), 'en/fa chapter parity').to.deep.eq(chapterIds(fa.body));
    expect(topicIds(en.body), 'en/fa topic parity').to.deep.eq(topicIds(fa.body));
    expect(topicIds(en.body).length, 'the guide has topics').to.be.greaterThan(0);
    expect(en.body.intro, 'the localized intro text differs').to.not.eq(fa.body.intro);

    if (role) {
        expect(en.body.audience, 'audience is the resolved role').to.eq(role);
        expect(JSON.stringify(en.body), 'no administrator capability leaks').to.not.contain('manage_options');
        ['settlement', 'withdrawals', 'configuration', 'operations'].forEach((adminChapter) => {
            expect(chapterIds(en.body), 'no administrator chapter leaks').to.not.include(adminChapter);
        });
    }
}

function assertNoHorizontalOverflow(selector) {
    cy.get(selector, { timeout: 30000 }).should('exist').then(($el) => {
        const el = $el[0];
        expect(el.scrollWidth, selector + ' fits its own width').to.be.at.most(el.clientWidth + 2);
    });
}

describe('help center — localization parity for every role', () => {
    itE2e('the site administrator guide exists in English and Persian with identical structure', () => {
        Cypress.config('pageLoadTimeout', 120000);
        cy.session('admin-help-audit', () => cy.wpAdminLogin());
        cy.visitAdminApp('#/help');
        cy.window().then((win) => Promise.all([
            restGet(win, '/wp-json/sma-admin/v1/help?lang=en'),
            restGet(win, '/wp-json/sma-admin/v1/help?lang=fa'),
        ])).then((pair) => {
            parity(pair, 'admin', null);
            expect(chapterIds(pair[0].body).length, '13 administrator chapters').to.eq(13);
            expect(topicIds(pair[0].body).length, '36 administrator topics').to.eq(36);
        });
    });

    itE2e('the Representative guide exists in English and Persian with identical structure', () => {
        Cypress.config('pageLoadTimeout', 120000);
        loginAs('sma_e2e_mapped_rep');
        cy.visit('/my-account/synergy-portal/');
        cy.get('[data-testid="portal-nav-help"]', { timeout: 40000 }).should('exist');
        cy.window().then((win) => Promise.all([
            restGet(win, '/wp-json/sma-commercial/v1/portal/help?lang=en'),
            restGet(win, '/wp-json/sma-commercial/v1/portal/help?lang=fa'),
        ])).then((pair) => parity(pair, 'representative', 'representative'));
    });

    itE2e('the Marketer guide exists in English and Persian with identical structure', () => {
        Cypress.config('pageLoadTimeout', 120000);
        loginAs('sma_e2e_marketer');
        cy.visit('/my-account/synergy-portal/');
        cy.get('[data-testid="portal-nav-help"]', { timeout: 40000 }).should('exist');
        cy.window().then((win) => Promise.all([
            restGet(win, '/wp-json/sma-commercial/v1/portal/help?lang=en'),
            restGet(win, '/wp-json/sma-commercial/v1/portal/help?lang=fa'),
        ])).then((pair) => parity(pair, 'marketer', 'marketer'));
    });

    itE2e('the Affiliate guide exists in English and Persian with identical structure', () => {
        Cypress.config('pageLoadTimeout', 120000);
        loginAs('sma_e2e_affiliate');
        cy.visit('/my-account/synergy-portal/');
        cy.get('[data-testid="portal-nav-help"]', { timeout: 40000 }).should('exist');
        cy.window().then((win) => Promise.all([
            restGet(win, '/wp-json/sma-commercial/v1/portal/help?lang=en'),
            restGet(win, '/wp-json/sma-commercial/v1/portal/help?lang=fa'),
        ])).then((pair) => parity(pair, 'affiliate', 'affiliate'));
    });

    itE2e('the Principal guide exists in English and Persian with identical structure', () => {
        Cypress.config('pageLoadTimeout', 120000);
        loginAs('sma_e2e_manager');
        cy.visit('/my-account/synergy-portal/');
        cy.get('[data-testid="portal-nav-help"]', { timeout: 40000 }).should('exist');
        cy.window().then((win) => Promise.all([
            restGet(win, '/wp-json/sma-commercial/v1/portal/help?lang=en'),
            restGet(win, '/wp-json/sma-commercial/v1/portal/help?lang=fa'),
        ])).then((pair) => parity(pair, 'principal', 'principal'));
    });

    itE2e('the Customer guide exists in English and Persian with identical structure', () => {
        Cypress.config('pageLoadTimeout', 120000);
        loginAs('sma_e2e_client_a');
        cy.visit('/my-account/synergy-client/');
        cy.get('[data-testid="client-help-toggle"]', { timeout: 40000 }).should('exist');
        cy.window().then((win) => Promise.all([
            restGet(win, '/wp-json/sma-commercial/v1/portal/client-help?lang=en'),
            restGet(win, '/wp-json/sma-commercial/v1/portal/client-help?lang=fa'),
        ])).then((pair) => parity(pair, 'customer', 'customer'));
    });
});

describe('help center — guide links navigate to the matching section', () => {
    itE2e('the Representative guide link opens the Agreements section', () => {
        Cypress.config('pageLoadTimeout', 120000);
        loginAs('sma_e2e_mapped_rep');
        cy.visit('/my-account/synergy-portal/');
        cy.get('[data-testid="portal-nav-help"]', { timeout: 40000 }).click({ force: true });
        cy.get('[data-testid="portal-help-chapter-agreements"]', { timeout: 30000 }).click({ force: true });
        cy.get('[data-testid="portal-help-link-agreements-view"]', { timeout: 20000 }).click({ force: true });
        cy.get('[data-testid="portal-agreements"]', { timeout: 30000 }).should('exist');
        cy.get('[data-testid="portal-nav-agreements"]').should('have.attr', 'aria-current', 'page');
    });

    itE2e('the Principal guide link opens the Subordinates section', () => {
        Cypress.config('pageLoadTimeout', 120000);
        loginAs('sma_e2e_manager');
        cy.visit('/my-account/synergy-portal/');
        cy.get('[data-testid="portal-nav-help"]', { timeout: 40000 }).click({ force: true });
        cy.get('[data-testid="portal-help-chapter-subordinates"]', { timeout: 30000 }).click({ force: true });
        cy.get('[data-testid="portal-help-link-subordinates-review"]', { timeout: 20000 }).click({ force: true });
        cy.get('[data-testid="principal-subordinates"]', { timeout: 30000 }).should('exist');
        cy.get('[data-testid="portal-nav-subordinates"]').should('have.attr', 'aria-current', 'page');
    });

    itE2e('the Marketer guide link opens the Orders section', () => {
        Cypress.config('pageLoadTimeout', 120000);
        loginAs('sma_e2e_marketer');
        cy.visit('/my-account/synergy-portal/');
        cy.get('[data-testid="portal-nav-help"]', { timeout: 40000 }).click({ force: true });
        cy.get('[data-testid="portal-help-chapter-orders"]', { timeout: 30000 }).click({ force: true });
        cy.get('[data-testid="portal-help-link-orders-view"]', { timeout: 20000 }).click({ force: true });
        cy.get('[data-testid="portal-orders"]', { timeout: 30000 }).should('exist');
        cy.get('[data-testid="portal-nav-orders"]').should('have.attr', 'aria-current', 'page');
    });

    itE2e('the Affiliate guide link opens the Supervision section', () => {
        Cypress.config('pageLoadTimeout', 120000);
        loginAs('sma_e2e_affiliate');
        cy.visit('/my-account/synergy-portal/');
        cy.get('[data-testid="portal-nav-help"]', { timeout: 40000 }).click({ force: true });
        cy.get('[data-testid="portal-help-chapter-agreements"]', { timeout: 30000 }).click({ force: true });
        cy.get('[data-testid="portal-help-link-active-affiliations"]', { timeout: 20000 }).click({ force: true });
        cy.get('[data-testid="portal-affiliations-table"]', { timeout: 30000 }).should('exist');
        cy.get('[data-testid="portal-nav-supervision"]').should('have.attr', 'aria-current', 'page');
    });
});

describe('help center — narrow mobile viewport (390 px)', () => {
    beforeEach(() => {
        Cypress.config('pageLoadTimeout', 120000);
        cy.viewport(390, 844);
    });

    itE2e('the Representative help screen holds a 390 px viewport', () => {
        loginAs('sma_e2e_mapped_rep');
        cy.visit('/my-account/synergy-portal/');
        cy.get('[data-testid="portal-nav-help"]', { timeout: 40000 }).click({ force: true });
        cy.get('[data-testid="portal-help"]', { timeout: 30000 }).should('exist');
        assertNoHorizontalOverflow('.sma-portal-help');
        cy.screenshot('portal-audit/responsive-representative-help', { capture: 'viewport' });
    });

    itE2e('the Principal escalation screen holds a 390 px viewport', () => {
        loginAs('sma_e2e_manager');
        cy.visit('/my-account/synergy-portal/');
        cy.get('[data-testid="portal-nav-escalations"]', { timeout: 40000 }).click({ force: true });
        cy.get('[data-testid="principal-escalations"]', { timeout: 30000 }).should('exist');
        assertNoHorizontalOverflow('.sma-portal');
        cy.screenshot('portal-audit/responsive-principal-escalations', { capture: 'viewport' });
    });

    itE2e('the Customer help panel holds a 390 px viewport', () => {
        loginAs('sma_e2e_client_a');
        cy.visit('/my-account/synergy-client/');
        cy.get('[data-testid="client-help-toggle"]', { timeout: 40000 }).click({ force: true });
        cy.get('[data-testid="client-help"]', { timeout: 30000 }).should('exist');
        assertNoHorizontalOverflow('[data-testid="client-help"]');
        cy.screenshot('portal-audit/responsive-customer-help', { capture: 'viewport' });
    });

    itE2e('the administrator help screen holds a 390 px viewport', () => {
        cy.session('admin-help-audit', () => cy.wpAdminLogin());
        cy.visitAdminApp('#/help');
        cy.get('[data-testid="help-center"]', { timeout: 60000 }).should('exist');
        cy.get('[data-testid="help-center"]').then(($el) => {
            const el = $el[0];
            expect(el.scrollWidth, 'the administrator help fits the narrow viewport').to.be.at.most(el.clientWidth + 2);
        });
        cy.screenshot('portal-audit/responsive-admin-help', { capture: 'viewport' });
    });
});
