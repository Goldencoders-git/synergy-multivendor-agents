/**
 * Cypress component spec — Principal Context Switcher (Phase 8.2).
 *
 * Proves the P-04…P-07 contract at the real component/HTTP seam:
 *   1. only the Principals returned by the server are offered;
 *   2. the selection is validated through POST /principals/context and the
 *      validated key rides on subsequent requests as X-SMA-Principal;
 *   3. an unassociated Principal is offered only through the explicit
 *      claim action, never implicitly;
 *   4. a server-rejected selection is cleared and no header is sent.
 */

import React from 'react';
import { mountWithProviders, REST_ROOT } from '../support/mountApp';
import { PrincipalProvider } from '@app/PrincipalContext';
import { PrincipalSwitcher } from '@components/PrincipalSwitcher';
import { createStore } from '@app/store';
import { smaAdminApi } from '@api/rtk/smaAdminApi';

const PRINCIPALS_URL = REST_ROOT + '/principals';
const CONTEXT_URL = REST_ROOT + '/principals/context';
const CLAIM_URL = REST_ROOT + '/principals/claim';
const DASHBOARD_URL = REST_ROOT + '/stats/dashboard';

const SINGLE = {
    key: 'single_vendor:site:1',
    mode: 'single',
    type: 'single_vendor',
    status: 'active',
    label: 'Main Store',
    provider: null,
    provider_state: 'not_applicable',
    available: true,
    operations: [],
};

const VENDOR = {
    key: 'provider:dokan:10',
    mode: 'multivendor',
    type: 'provider_vendor',
    status: 'active',
    label: 'Store Ten',
    provider: 'dokan',
    provider_state: 'valid',
    available: true,
    operations: ['revalidate'],
};

function mountSwitcher(store) {
    return mountWithProviders(
        <PrincipalProvider>
            <PrincipalSwitcher />
        </PrincipalProvider>,
        { store }
    );
}

function headerValue(headers, name) {
    if (!headers) {
        return undefined;
    }
    const wanted = name.toLowerCase();
    const key = Object.keys(headers).find((candidate) => candidate.toLowerCase() === wanted);
    return key ? headers[key] : undefined;
}

describe('Principal Context Switcher', () => {
    it('offers only server-authorized Principals and sends the validated context header', () => {
        cy.intercept('GET', PRINCIPALS_URL, {
            statusCode: 200,
            body: { items: [SINGLE, VENDOR], total: 2, claimable: [], current: null },
        }).as('principals');
        cy.intercept('POST', CONTEXT_URL, (req) => {
            expect(req.body.principal).to.equal(VENDOR.key);
            req.reply({ statusCode: 200, body: { principal: VENDOR } });
        }).as('context');
        cy.intercept('GET', DASHBOARD_URL, { statusCode: 200, body: {} }).as('dashboard');

        const store = createStore();
        mountSwitcher(store);

        cy.wait('@principals');
        cy.get('[data-testid="principal-switcher"] [role="combobox"]').click();
        cy.get('[role="option"]').contains('Store Ten').click();
        cy.wait('@context');

        cy.then(() => store.dispatch(smaAdminApi.endpoints.fetchDashboardStats.initiate()));
        cy.wait('@dashboard').then(({ request }) => {
            expect(headerValue(request.headers, 'X-SMA-Principal')).to.equal(VENDOR.key);
        });

        cy.get('[data-testid="principal-switcher"]').contains('Store Ten').should('be.visible');
    });

    it('offers an explicit claim for an unassociated Principal and activates it only after claim + validation', () => {
        let claimed = false;

        cy.intercept('GET', PRINCIPALS_URL, (req) => {
            req.reply({
                statusCode: 200,
                body: claimed
                    ? { items: [SINGLE], total: 1, claimable: [], current: null }
                    : { items: [], total: 0, claimable: [{ key: SINGLE.key, label: 'Main Store' }], current: null },
            });
        }).as('principals');
        cy.intercept('POST', CLAIM_URL, (req) => {
            expect(req.body.principal).to.equal(SINGLE.key);
            claimed = true;
            req.reply({ statusCode: 200, body: { claimed: true, principal: SINGLE } });
        }).as('claim');
        cy.intercept('POST', CONTEXT_URL, { statusCode: 200, body: { principal: SINGLE } }).as('context');

        mountSwitcher(createStore());

        cy.wait('@principals');
        cy.get('[data-testid="principal-switcher"] [role="combobox"]').should('not.exist');
        cy.get('[data-testid="principal-switcher"]').contains('button', 'تصاحب این کسب‌وکار').click();
        cy.get('[role="menuitem"]').contains('Main Store').click();

        cy.wait('@claim');
        cy.wait('@context');
        cy.get('[data-testid="principal-switcher"] [role="combobox"]').should('exist');
        cy.get('[data-testid="principal-switcher"]').contains('Main Store').should('be.visible');
    });

    it('clears a server-rejected context and never forwards a forged header', () => {
        cy.intercept('GET', PRINCIPALS_URL, {
            statusCode: 200,
            body: { items: [SINGLE, VENDOR], total: 2, claimable: [], current: null },
        }).as('principals');
        cy.intercept('POST', CONTEXT_URL, {
            statusCode: 403,
            body: { code: 'sma_principal_not_authorized', message: 'not authorized' },
        }).as('context');
        cy.intercept('GET', DASHBOARD_URL, { statusCode: 200, body: {} }).as('dashboard');

        const store = createStore();
        mountSwitcher(store);

        cy.wait('@principals');
        cy.get('[data-testid="principal-switcher"] [role="combobox"]').click();
        cy.get('[role="option"]').contains('Store Ten').click();
        cy.wait('@context');

        cy.get('[data-testid="principal-switcher-error"]').should('exist');

        cy.then(() => store.dispatch(smaAdminApi.endpoints.fetchDashboardStats.initiate()));
        cy.wait('@dashboard').then(({ request }) => {
            expect(headerValue(request.headers, 'X-SMA-Principal')).to.be.undefined;
        });
    });
});
