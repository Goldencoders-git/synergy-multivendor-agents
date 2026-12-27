/**
 * E2E 00 — WordPress Admin main menu and navigation (Priority Zero).
 *
 * PO-ADMIN-NAV-01: there is exactly ONE administration entry point,
 * `admin.php?page=synergy-systems`. The historical `page=sma-admin` URL is a
 * compatibility redirect to it. It is not a menu row and it does not render a
 * second application.
 *
 * PO-LEGACY-01: the classic list screens (`representatives`,
 * `representative-verifications`, `representatives-withdraw`) are retired.
 * Their destinations are the React routes #/representatives, #/verifications
 * and #/withdraws.
 *
 * The suite asserts against the REAL admin sidebar of the live test WordPress.
 */

import { itE2e } from '../support/e2e-gate';

const MENU_ID = '#toplevel_page_synergy-systems';
const CANONICAL = 'synergy-systems';

// Every retired slug. A direct URL must be refused and no menu row may exist.
const REMOVED_PAGES = [
    'representatives',
    'representative-verifications',
    'representatives-withdraw',
    'management',
    'freelance',
    'representative-data',
    'representatives-product-settings',
    'representatives-withdraw-new',
    'representatives-withdraw-edit',
];

describe('admin main menu and navigation', () => {
    beforeEach(() => {
        cy.session('admin', () => cy.wpAdminLogin());
        cy.viewport(1440, 900);
    });

    itE2e('the Synergy menu has one entry point and no classic screen rows', () => {
        cy.visit('/wp-admin/');

        cy.get(MENU_ID, { timeout: 15000 }).should('be.visible');
        cy.get(MENU_ID).should('contain', 'Synergy Commerce Partners');
        cy.get(MENU_ID).find('.wp-menu-image.dashicons-palmtree').should('exist');

        // the entry point itself
        cy.get(MENU_ID).children('a').first().should('have.attr', 'href').and('include', `page=${CANONICAL}`);

        REMOVED_PAGES.forEach((slug) => {
            cy.get(MENU_ID).find(`a[href*="page=${slug}"]`).should('not.exist');
        });
        cy.get(MENU_ID).find('a[href*="management#"]').should('not.exist');
        cy.get(MENU_ID).find('a[href*="freelance#"]').should('not.exist');
        cy.get(MENU_ID).find('a[href*="page=sma-admin"]').should('not.exist');

        cy.screenshot('admin-menu/sidebar-with-synergy-menu');
    });

    itE2e('other core and third-party menus are not removed or altered', () => {
        cy.visit('/wp-admin/');

        cy.get(MENU_ID).should('exist');

        ['#menu-dashboard', '#menu-posts', '#menu-settings', '#toplevel_page_woocommerce']
            .forEach((selector) => {
                cy.get(selector).should('exist');
            });

        if (Cypress.expose('smaDokanState') !== 'absent') {
            cy.get('#toplevel_page_dokan').should('exist');
        }
    });

    itE2e('the main menu survives a full page reload and stays expanded', () => {
        cy.visit('/wp-admin/');
        cy.get(MENU_ID).should('be.visible');

        cy.reload();
        cy.get(MENU_ID, { timeout: 15000 }).should('be.visible');
        // One entry point: the top-level row is the only navigation item. A
        // submenu list exists only while a second page is registered.
        cy.get(MENU_ID).children('a').first().should('be.visible');
        cy.get(MENU_ID).find('a[href*="page=sma-admin"]').should('not.exist');
    });

    itE2e('the menu is present again after logout and a fresh login', () => {
        cy.visit('/wp-admin/');
        cy.get(MENU_ID).should('be.visible');

        cy.clearCookies();
        cy.clearAllLocalStorage();
        cy.clearAllSessionStorage();
        cy.wpAdminLogin();

        cy.visit('/wp-admin/');
        cy.get(MENU_ID, { timeout: 15000 }).should('be.visible');
    });

    itE2e('the canonical page mounts the real React application', () => {
        const errors = [];

        cy.visit(`/wp-admin/admin.php?page=${CANONICAL}`, {
            onBeforeLoad(win) {
                win.addEventListener('error', (event) => errors.push(event.message));
                win.addEventListener('unhandledrejection', (event) => errors.push(String(event.reason)));
            },
        });

        cy.get(MENU_ID).should('be.visible');
        cy.get('#sma-admin-root', { timeout: 15000 }).should('exist');
        cy.get('#sma-admin-root').children().should('have.length.greaterThan', 0);

        // Direction is a property of the WordPress administration locale.
        cy.document().its('documentElement.lang').then((lang) => {
            expect(lang).to.match(/^(fa|en)/);
            const expectedDir = lang.startsWith('fa') ? 'rtl' : 'ltr';
            cy.get('#sma-admin-root').should('have.attr', 'dir', expectedDir);
            cy.get('#sma-admin-root').should('contain', lang.startsWith('fa') ? 'پیشخوان' : 'Dashboard');
        });

        cy.wait(500).then(() => {
            expect(errors, `uncaught admin-app errors: ${errors.join(' | ')}`).to.have.length(0);
        });

        cy.screenshot('admin-menu/admin-app-dashboard');
    });

    itE2e('the page renders no PHP landing content around the React root', () => {
        cy.visit(`/wp-admin/admin.php?page=${CANONICAL}`);
        cy.get('#sma-admin-root', { timeout: 20000 }).should('exist');
        cy.get('.sma-dashboard-grid, #synergy-dashboard-grid').should('not.exist');
        cy.get('#wpbody-content').then(($body) => {
            const copy = $body.clone();
            copy.find('#sma-admin-root').remove();
            expect(copy.text()).to.not.contain('Verifications');
        });
        cy.screenshot('admin-menu/product-entry-app');
    });

    itE2e('the retired sma-admin URL redirects to the canonical entry point', () => {
        cy.visit('/wp-admin/admin.php?page=sma-admin');
        cy.location('search', { timeout: 20000 }).should('include', `page=${CANONICAL}`);
        cy.get('#sma-admin-root', { timeout: 20000 }).should('exist');
        cy.get('#error-page').should('not.exist');
    });

    itE2e('no classic screen links remain inside the application', () => {
        cy.visit(`/wp-admin/admin.php?page=${CANONICAL}`);
        cy.document().its('documentElement.lang').then((lang) => {
            cy.get('#sma-admin-root', { timeout: 20000 }).should('contain', lang.startsWith('fa') ? 'پیشخوان' : 'Dashboard');
        });

        cy.get('#sma-admin-root').then(($root) => {
            const hrefs = [...$root[0].querySelectorAll('a[href*="admin.php?page="]')]
                .map((a) => a.getAttribute('href'));
            REMOVED_PAGES.forEach((slug) => {
                expect(hrefs.some((href) => href.includes(`page=${slug}`)), `no link to page=${slug}`).to.equal(false);
            });
        });
    });

    itE2e('every retired page is refused on direct access', () => {
        REMOVED_PAGES.forEach((slug) => {
            cy.visit(`/wp-admin/admin.php?page=${slug}`, { failOnStatusCode: false });
            cy.get('#error-page').should('exist');
            cy.get('#sma-admin-root').should('not.exist');
            cy.get('#synergy-representative-withdraw').should('not.exist');
        });
    });

    itE2e('PD-06: an unknown admin-app hash route resolves to the dashboard and survives reload', () => {
        cy.visit(`/wp-admin/admin.php?page=${CANONICAL}#/no-such-screen`);

        cy.location('hash', { timeout: 20000 }).should('eq', '#/dashboard');
        cy.document().its('documentElement.lang').then((lang) => {
            const label = lang.startsWith('fa') ? 'پیشخوان' : 'Dashboard';
            cy.get('#sma-admin-root', { timeout: 20000 }).should('contain', label);

            cy.reload();
            cy.location('hash', { timeout: 20000 }).should('eq', '#/dashboard');
            cy.get('#sma-admin-root', { timeout: 20000 }).should('contain', label);
        });
    });

    itE2e('the menu highlights the current Synergy page', () => {
        cy.visit(`/wp-admin/admin.php?page=${CANONICAL}`);

        // With no submenu registered, WordPress marks the top-level row as
        // current instead of marking a parent as "has current submenu".
        cy.get(MENU_ID).should('have.class', 'current');
    });

    itE2e('an unauthenticated visitor is refused direct access to the app page', () => {
        cy.clearCookies();
        cy.clearAllLocalStorage();
        cy.clearAllSessionStorage();

        cy.visit(`/wp-admin/admin.php?page=${CANONICAL}`);

        cy.location('pathname').should('include', 'wp-login.php');
        cy.get('#sma-admin-root').should('not.exist');
    });
});
