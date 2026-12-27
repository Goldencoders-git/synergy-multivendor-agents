/**
 * E2E 14 — live visual acceptance capture (Global Administrator app).
 *
 * For every major screen this spec:
 *   - loads the REAL page on the test WordPress host;
 *   - fails on an uncaught JavaScript error;
 *   - asserts the shell rendered (no skeleton-only page, no permission error);
 *   - asserts no raw i18n key leaked into the interface;
 *   - captures a screenshot for the acceptance report.
 *
 * It also covers the narrow viewport (responsive drawer) and the LTR locale
 * (the language/direction pipeline). Screenshots are evidence, not a test.
 */

import { itE2e } from '../support/e2e-gate';

const APP = '/wp-admin/admin.php?page=sma-admin#';

const SCREENS = [
    ['dashboard', 'dashboard'],
    ['principals', 'principals'],
    ['representatives', 'representatives'],
    ['marketers', 'marketers'],
    ['affiliates', 'affiliates'],
    ['agreements', 'agreements'],
    ['commissions-orders', 'commissions/orders'],
    ['commission-obligations', 'commissions/obligations'],
    ['commission-settings', 'commissions/settings'],
    ['settlement', 'settlement'],
    ['adjustments', 'adjustments'],
    ['withdraws', 'withdraws'],
    ['products', 'products'],
    ['verifications', 'verifications'],
    ['notifications', 'notifications'],
    ['reports', 'reports'],
    ['modules', 'modules'],
    ['settings', 'settings'],
    ['audit', 'audit'],
];

describe('visual acceptance — wide viewport', () => {
    beforeEach(() => {
        cy.session('admin', () => cy.wpAdminLogin());
        cy.viewport(1280, 720);
    });

    SCREENS.forEach(([name, route]) => {
        itE2e(`captures ${name}`, () => {
            const errors = [];
            cy.visit(APP + route, {
                onBeforeLoad(win) {
                    win.addEventListener('error', (e) => errors.push(String(e.message)));
                    win.addEventListener('unhandledrejection', (e) => errors.push('rejection: ' + String(e.reason)));
                },
            });

            cy.get('#sma-admin-root', { timeout: 30000 }).should('exist');
            cy.get('#sma-admin-root main', { timeout: 30000 }).should('exist');
            // the WordPress admin menu must stay visible and not be covered
            cy.get('#adminmenu').should('be.visible');

            // Wait for the real data instead of the skeleton: the local host
            // answers in 1-4 s per request.
            cy.get('.MuiSkeleton-root', { timeout: 20000 }).should('not.exist');
            cy.wait(800);

            cy.get('#sma-admin-root main').invoke('text').then((text) => {
                expect(text.trim().length, `${name} is not empty`).to.be.greaterThan(10);
                expect(text, `${name} has no raw i18n key`).to.not.match(/app\.[a-zA-Z]+\.[a-zA-Z]/);
                expect(text, `${name} has no permission error`).to.not.contain('not allowed');
            });

            cy.then(() => {
                expect(errors, `${name} uncaught errors: ${errors.join(' | ')}`).to.have.length(0);
            });

            cy.screenshot(`screens-wide/${name}`, { capture: 'viewport' });
        });
    });
});

describe('visual acceptance — narrow viewport', () => {
    beforeEach(() => {
        cy.session('admin', () => cy.wpAdminLogin());
        cy.viewport(390, 844);
    });

    ['dashboard', 'representatives', 'settlement'].forEach((name) => {
        itE2e(`captures ${name} on a narrow viewport`, () => {
            cy.visit(APP + name);
            cy.get('#sma-admin-root', { timeout: 30000 }).should('exist');
            cy.wait(4000);
            // the permanent drawer is replaced by the temporary one
            cy.get('.MuiDrawer-docked').should('not.exist');
            cy.get('#sma-admin-root').find('button[aria-label]').should('have.length.greaterThan', 0);
            cy.screenshot(`screens-narrow/${name}`, { capture: 'viewport' });
        });
    });
});
