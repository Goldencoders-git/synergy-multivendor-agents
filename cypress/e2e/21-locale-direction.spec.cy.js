/**
 * E2E 15 — locale-driven language and direction, captured as evidence.
 *
 * The spec is environment-agnostic: it reads the ADMINISTRATOR'S WordPress
 * locale and asserts that the mount node, the document and the drawer anchor
 * all follow it. Run it once with a Persian administrator (RTL) and once
 * with an English administrator (LTR); each run stores a screenshot named
 * after the actual locale.
 *
 * It also fails when a raw i18n key or the other language's shell label
 * leaks into this locale's interface.
 */

import { itE2e } from '../support/e2e-gate';

const APP = '/wp-admin/admin.php?page=sma-admin#';

describe('locale-driven language and direction', () => {
    beforeEach(() => {
        cy.session('admin', () => cy.wpAdminLogin());
        cy.viewport(1280, 720);
    });

    itE2e('the shell follows the administrator locale (lang, dir, drawer side, copy)', () => {
        cy.visit(APP + 'dashboard');
        cy.get('#sma-admin-root', { timeout: 30000 }).should('exist');
        cy.wait(2500);

        cy.document().its('documentElement.lang').then((lang) => {
            const persian = String(lang).startsWith('fa');
            const expectedDir = persian ? 'rtl' : 'ltr';

            cy.document().its('documentElement.dir').should('eq', expectedDir);
            cy.get('#sma-admin-root').should('have.attr', 'dir', expectedDir);

            // the drawer anchors to the inline-start side of the CONTENT area
            // (the WordPress admin menu owns the first 160px on that side)
            cy.window().its('innerWidth').then((innerWidth) => {
                cy.get('.MuiDrawer-paper').then(($paper) => {
                    const box = $paper[0].getBoundingClientRect();
                    if (persian) {
                        expect(Math.round(box.right)).to.be.closeTo(innerWidth - 160, 60);
                    } else {
                        expect(Math.round(box.left)).to.be.closeTo(160, 60);
                    }
                });
            });

            // the dashboard heading is in THIS locale, never the other one
            cy.get('#sma-admin-root main').invoke('text').then((text) => {
                if (persian) {
                    expect(text).to.contain('پیشخوان');
                    expect(text).to.not.contain('Dashboard');
                } else {
                    expect(text).to.contain('Dashboard');
                    expect(text).to.not.contain('پیشخوان');
                }
            });

            cy.screenshot(`locale/${persian ? 'fa-rtl' : 'en-ltr'}-dashboard`, { capture: 'viewport' });
        });
    });

    itE2e('tables and filters follow the same locale', () => {
        cy.visit(APP + 'representatives');
        cy.get('#sma-admin-root main', { timeout: 30000 }).should('exist');
        cy.wait(2500);

        cy.document().its('documentElement.lang').then((lang) => {
            const persian = String(lang).startsWith('fa');
            cy.get('#sma-admin-root main').invoke('text').should('not.match', /app\.[a-zA-Z]+\.[a-zA-Z]/);
            cy.screenshot(`locale/${persian ? 'fa-rtl' : 'en-ltr'}-representatives`, { capture: 'viewport' });
        });
    });
});
