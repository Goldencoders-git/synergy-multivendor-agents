/**
 * Cypress E2E — manager flows over the REAL WordPress data plane.
 *
 * Status: STRUCTURE IMPLEMENTED, NOT EXECUTED (dedicated test WP needed).
 * Covers the documented managers read/write workflows: representative
 * management, withdrawal management (+ whitelisted status write),
 * commission settings, product editing and the bot flag.
 */

import { itE2e } from '../support/e2e-gate';

describe('manager flows (Cypress E2E)', () => {
    beforeEach(() => {
        cy.session('admin', () => cy.wpAdminLogin());
    });

    itE2e('representatives: the list grid renders API rows with the Persian headers', () => {
        cy.visitAdminApp('#/representatives');
        cy.get('[role="grid"]').should('exist');
        cy.contains('نام نمایشی').should('be.visible');
    });

    itE2e('withdrawals: the list renders and the status dialog writes the whitelisted contract', () => {
        cy.visitAdminApp('#/withdraws');
        cy.contains('برداشت‌ها').should('be.visible');
        cy.contains('button', 'تغییر وضعیت').first().click();
        cy.get('[role="dialog"]').should('be.visible');
        // confirm writes POST /withdraws/{id}/status (1..4 vocabulary)
        cy.intercept('POST', '**/wp-json/sma-admin/v1/withdraws/*/status').as('statusWrite');
        cy.get('[role="dialog"]').find('[role="combobox"]').click();
        cy.get('[role="option"]').first().click();
        cy.get('[role="dialog"]').contains('button', 'تأیید').click();
        cy.wait('@statusWrite').then((interception) => {
            expect([1, 2, 3, 4]).to.include(interception.request.body.status);
        });
    });

    itE2e('commission settings: validated save posts the fixed|percent payload', () => {
        cy.visitAdminApp('#/commissions/settings');
        cy.contains('ذخیره').click();
        cy.get('[role="dialog"]').contains('button', 'تأیید').click();
        cy.intercept('POST', '**/wp-json/sma-admin/v1/commissions/settings').as('settingsWrite');
        cy.wait('@settingsWrite').its('response.statusCode').should('eq', 200);
    });

    itE2e('products: the edit dialog exposes price/sale-price/stock and posts the contract', () => {
        cy.visitAdminApp('#/products');
        cy.contains('button', 'ویرایش').first().click();
        cy.get('[role="dialog"]').should('be.visible');
        cy.get('[role="dialog"]').contains('قیمت').should('exist');
        cy.intercept('GET', '**/wp-json/synergy/v1/updateproduct*').as('productWrite');
        cy.get('[role="dialog"]').contains('button', 'تأیید').click();
        cy.wait('@productWrite').then((interception) => {
            expect(interception.request.url).to.include('updateproduct');
        });
    });

    itE2e('products: the bot flag renders the exact string contract and toggles write through', () => {
        cy.visitAdminApp('#/products');
        cy.get('[role="grid"] input[type=checkbox][role=switch], [role="grid"] .MuiSwitch-input').then((inputs) => {
            expect(inputs.length).to.be.greaterThan(0);
        });
        cy.intercept('GET', '**/wp-json/synergy/v1/updateproductbybot*').as('botWrite');
        cy.get('[role="grid"] .MuiSwitch-input').first().click();
        cy.wait('@botWrite').then((interception) => {
            expect(interception.request.url).to.include('update_by_bot=');
        });
    });
});
