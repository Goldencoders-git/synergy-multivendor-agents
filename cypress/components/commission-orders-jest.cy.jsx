/**
 * Commission orders flow — per-representative completed orders.
 *
 * Exact-title 1:1 port of the Jest suite
 * frontend-admin/src/__tests__/commission-orders.flow.int.test.jsx
 * (jest 4 tests → cypress 4 tests, titles preserved verbatim).
 *
 * Renders through the test-only CrashBoundary (the jest test-utils
 * boundary) so render-crash defects stay ASSERTABLE, never a silent pass.
 */

import React from 'react';
import { MemoryRouter } from 'react-router-dom';

import { CommissionOrders } from '@features/CommissionOrders';

import { mountWithProviders } from '../support/mountApp';
import { CrashBoundary } from '../support/rtlDom';
import {
    installFlowNetworkIsland,
    journal,
    serverOverrides,
    resetFlowIslandState,
} from '../support/mswInterop';

const REST_ROOT_PATH = '/wp-json/sma-admin/v1';

beforeEach(() => {
    installFlowNetworkIsland();
});

afterEach(() => {
    resetFlowIslandState();
});

/** Renders through a boundary so render-crash defects can be asserted. */
function render(initialUrl) {
    // router: false — the jest harness composed CrashBoundary + MemoryRouter
    return mountWithProviders(
        <CrashBoundary>
            <MemoryRouter initialEntries={[initialUrl || '/commissions/orders']}>
                <CommissionOrders />
            </MemoryRouter>
        </CrashBoundary>,
        { router: false }
    );
}

describe('CommissionOrders flow (msw integration)', () => {
    it('without a selection the orders query is skipped (no fabricated default dataset)', () => {
        render();
        cy.contains('پورسانت‌ها').should('be.visible');
        // the representative picker is populated from its own read
        cy.wrap(null, { log: false, timeout: 5000 }).should(() => {
            expect(journal.countRest('GET', '/representatives')).to.be.at.least(1);
        });
        cy.wrap(null, { log: false, timeout: 2000 }).should(() => {
            expect(journal.rest.some((entry) => entry.pathname.includes('/commissions/orders'))).to.equal(false);
        });
    });

    it('selecting a representative queries the orders endpoint with the user_id contract', () => {
        render();
        cy.contains('پورسانت‌ها').should('be.visible');
        // rep picker options are fed by the representatives read
        cy.wrap(null, { log: false, timeout: 5000 }).should(() => {
            expect(journal.countRest('GET', '/representatives')).to.be.at.least(1);
        });

        cy.contains('label', 'انتخاب نماینده').closest('.MuiFormControl-root').find('[role="combobox"], .MuiSelect-select').click();
        cy.contains('[role="option"]', 'علی رضایی').click();

        cy.wrap(null, { log: false, timeout: 5000 }).should(() => {
            const fetches = journal.rest.filter((entry) => entry.pathname === REST_ROOT_PATH + '/commissions/orders');
            expect(fetches.some((entry) => entry.search.user_id === '101')).to.equal(true);
        });
    });

    it('D-6: multiple order rows render through the order_id row identity (no generated ids)', () => {
        // Formerly "[KNOWN DEFECT D-6] rows are keyed by order_id only →
        // the grid crashes": the feature now passes
        // getRowId={(row) => row.order_id}, so BOTH PHP-computed rows of
        // the fixture mount (the contract carries no `id` field; the order
        // identifier IS the stable identity, nothing is generated).
        render();
        cy.contains('پورسانت‌ها').should('be.visible');
        cy.wrap(null, { log: false, timeout: 5000 }).should(() => {
            expect(journal.countRest('GET', '/representatives')).to.be.at.least(1);
        });

        cy.contains('label', 'انتخاب نماینده').closest('.MuiFormControl-root').find('[role="combobox"], .MuiSelect-select').click();
        cy.contains('[role="option"]', 'علی رضایی').click();

        cy.wrap(null, { log: false, timeout: 5000 }).should(() => {
            expect(journal.rest.some((e) => e.pathname.includes('/commissions/orders'))).to.equal(true);
        });
        // both orders render their PHP-computed item captions (the cell
        // text is "name ×qty", matched with a regex on the exact name)
        cy.get('[role="grid"]').within(() => {
            cy.contains(/کالای نمونه/).should('be.visible');
            cy.contains(/کالای دوم/).should('be.visible');
        });
        cy.wrap(null, { log: false, timeout: 5000 }).should(() => {
            expect(journal.countRest('GET', '/commissions/orders')).to.equal(1);
        });
    });

    it('401 on the orders read renders the server error message + retry, never fabricated rows', () => {
        serverOverrides.failGet = {
            path: '/commissions/orders',
            status: 401,
            body: { code: 'rest_cookie_invalid_nonce', message: 'Cookie nonce is invalid.' },
        };
        render('/commissions/orders?user_id=101');
        // ErrorState's documented security contract: ANY 401 renders the
        // session-expired guidance, never the raw server message.
        cy.contains('نشست شما منقضی شده است').should('be.visible');
        cy.contains('button', 'تلاش مجدد').should('be.visible');
        cy.wrap(null, { log: false, timeout: 5000 }).should(() => {
            expect(journal.countRest('GET', '/commissions/orders')).to.equal(1);
        });
    });
});
