/**
 * E2E 31 — Legacy Representative withdrawal pages retired
 * (PO decision 2026-12-17).
 *
 * Covers:
 *   - the Representative portal lists only the two remaining legacy links
 *     (representative, representative-documents); no legacy withdraw link
 *     is supplied or rendered;
 *   - the base legacy pages (representative, representative-documents)
 *     still render their legacy templates outside the portal shell;
 *   - the old URLs /my-account/representative-withdraw-list|archive|new
 *     answer 302 to /my-account/synergy-portal/?section=withdrawals and the
 *     browser lands on the portal Withdrawals section — never on a generic
 *     My Account dashboard or an obsolete withdraw form;
 *   - a Marketer receives no legacy links, no legacy navigation, no
 *     withdrawals section, and /portal/withdrawals is refused (403).
 *
 * Read-only: this spec sends no write request and no financial transfer.
 *
 * Fixtures (tests/live/verification-fixture.php seed):
 *   sma_e2e_mapped_rep  representative (withdraw enabled)
 *   sma_e2e_marketer    active Online marketer
 */

import { itE2e } from '../support/e2e-gate';

const FIXTURE_PASSWORD = 'Sma-E2E-Fixture-#2026!';
const LEGACY_KEYS = ['representative', 'representative-documents'];
const RETIRED_KEYS = [
    'representative-withdraw-list',
    'representative-withdraw-archive',
    'representative-withdraw-new',
];

function loginAs(user) {
    cy.session(['legacy-' + user, FIXTURE_PASSWORD], () => {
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

function portalRest(win, path) {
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

describe('representative legacy pages — withdrawals retired', () => {
    beforeEach(() => {
        Cypress.config('pageLoadTimeout', 120000);
        loginAs('sma_e2e_mapped_rep');
        cy.visit('/my-account/synergy-portal/');
    });

    itE2e('the portal lists only the two remaining legacy links and the base legacy pages render their templates', () => {
        cy.get('[data-testid="portal-nav-legacy"]', { timeout: 40000 }).click({ force: true });
        cy.get('[data-testid="portal-legacy"]', { timeout: 30000 }).should('exist');

        cy.window().then((win) => portalRest(win, '/wp-json/sma-commercial/v1/portal/context')).then(({ status, body }) => {
            expect(status, 'the portal context read succeeds').to.eq(200);
            const links = (body && body.legacy_links) || [];
            expect(links, 'the representative receives two remaining legacy links').to.have.length(2);
            const keys = links.map((link) => link.key);
            expect(keys).to.deep.equal(LEGACY_KEYS);
            keys.forEach((key) => {
                expect(RETIRED_KEYS, 'no retired withdraw key is supplied').to.not.include(key);
            });
            expect(body.sections, 'the withdrawals section is part of the portal').to.include('withdrawals');
        });

        cy.get('[data-testid="portal-legacy-links"] a').should('have.length', 2);
        cy.document().then((doc) => {
            expect(doc.body.innerHTML, 'no retired withdraw link is rendered').to.not.contain('representative-withdraw-');
        });

        // Base legacy pages still render their legacy templates outside the portal shell.
        ['representative', 'representative-documents'].forEach((key) => {
            cy.request({ url: '/my-account/' + key + '/', followRedirect: false, failOnStatusCode: false }).then((response) => {
                expect(response.status, '/my-account/' + key + '/ returns 200').to.eq(200);
                expect(response.body, '/my-account/' + key + '/ has no PHP fatal').to.not.match(/Fatal error|Parse error|Uncaught/i);
            });
            cy.visit('/my-account/' + key + '/');
            cy.get('#sma-portal-root').should('not.exist');
            cy.get('h3.bg-success', { timeout: 30000 }).should('exist');
        });
    });

    itE2e('the three retired withdraw URLs redirect to the portal withdrawals section and never render an old form', () => {
        RETIRED_KEYS.forEach((key) => {
            cy.request({ url: '/my-account/' + key + '/', followRedirect: false, failOnStatusCode: false }).then((response) => {
                expect(response.status, '/my-account/' + key + '/ is retired').to.eq(302);
                const location = String(response.headers.location || '');
                expect(location, 'the retired URL points at the portal').to.contain('/my-account/synergy-portal/');
                expect(location, 'the retired URL asks for the withdrawals section').to.contain('section=withdrawals');
            });

            cy.visit('/my-account/' + key + '/');
            cy.location('pathname').should('contain', '/my-account/synergy-portal');
            cy.get('[data-testid="portal-shell"]', { timeout: 40000 }).should('exist');
            cy.get('[data-testid="portal-withdrawals"]', { timeout: 30000 }).should('exist');
            cy.get('[data-testid="portal-withdrawals-form"]').should('exist');
            cy.document().then((doc) => {
                const html = doc.body.innerHTML;
                expect(html, 'no retired legacy submit form is rendered').to.not.contain('representative_withdraw_submit');
                expect(html, 'no retired legacy endpoint is linked').to.not.contain('representative-withdraw-');
                expect(html, 'no legacy withdraw list template is rendered').to.not.contain('Withdraw Request List');
            });
            cy.get('h3.bg-success').should('not.exist');
        });
    });
});

describe('legacy links and withdrawals — non-representative actors', () => {
    beforeEach(() => {
        Cypress.config('pageLoadTimeout', 120000);
        loginAs('sma_e2e_marketer');
        cy.visit('/my-account/synergy-portal/');
    });

    itE2e('a marketer receives no legacy links, no withdrawals section and is refused the withdrawals route', () => {
        cy.get('[data-testid="portal-role"]', { timeout: 40000 }).should('exist');
        cy.get('[data-testid="portal-nav-legacy"]').should('not.exist');
        cy.get('[data-testid="portal-nav-withdrawals"]').should('not.exist');

        cy.window().then((win) => portalRest(win, '/wp-json/sma-commercial/v1/portal/context')).then(({ status, body }) => {
            expect(status, 'the marketer portal context read succeeds').to.eq(200);
            const links = (body && body.legacy_links) || [];
            expect(links, 'a marketer receives no legacy links').to.have.length(0);
            const sections = Array.isArray(body && body.sections) ? body.sections : [];
            expect(sections).to.not.include('legacy');
            expect(sections).to.not.include('withdrawals');
        });

        cy.window().then((win) => portalRest(win, '/wp-json/sma-commercial/v1/portal/withdrawals')).then(({ status }) => {
            expect(status, 'the withdrawals route is refused for a marketer').to.eq(403);
        });

        cy.document().then((doc) => {
            expect(doc.body.innerHTML, 'no legacy withdraw link is rendered for a marketer')
                .to.not.contain('representative-withdraw-');
        });

        // The old URL redirects to the portal; a marketer sees no withdrawals section there.
        cy.visit('/my-account/representative-withdraw-list/');
        cy.location('pathname').should('contain', '/my-account/synergy-portal');
        cy.get('[data-testid="portal-shell"]', { timeout: 40000 }).should('exist');
        cy.get('[data-testid="portal-withdrawals"]').should('not.exist');
        cy.get('body').should('not.contain', 'Fatal error');
    });
});
