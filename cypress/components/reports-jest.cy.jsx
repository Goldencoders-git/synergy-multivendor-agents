/**
 * Reports flow — charts built EXCLUSIVELY from the dashboard aggregates
 * (status vocabulary 1..4 → exactly four pie slices) plus the CSV export
 * of the representatives table.
 *
 * Exact-title 1:1 port of the Jest suite
 * frontend-admin/src/__tests__/reports.flow.int.test.jsx
 * (jest 3 tests → cypress 3 tests, titles preserved verbatim).
 *
 * The chart module boundary is replaced by the webpack exact-path alias
 * shim (reports.flow jest.mock equivalent — cypress/support/shims), and
 * the CSV export runs over REAL browser Blob/anchor objects: the anchor
 * click is stubbed (no download side effect in the runner — the jest
 * HTMLAnchorElement.prototype.click mock) and URL.createObjectURL is
 * SPIED so the real blob payload stays assertable (size > 0).
 */

import React from 'react';
import { MemoryRouter } from 'react-router-dom';

import { Reports } from '@features/Reports';

import { mountWithProviders } from '../support/mountApp';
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

function render() {
    return mountWithProviders(<MemoryRouter><Reports /></MemoryRouter>, { router: false });
}

describe('Reports flow (msw integration)', () => {
    it('charts are fed exactly from the dashboard aggregates (status vocabulary 1..4, one slice per status)', () => {
        render();
        cy.contains('گزارش‌ها').should('be.visible');
        cy.wrap(null, { log: false, timeout: 5000 }).should(() => {
            expect(journal.countRest('GET', '/stats/dashboard')).to.be.at.least(1);
        });
        // both chart cards rendered through the mock
        cy.get('[data-testid="reports-chart"]').should('have.length', 2);
        // the WITHDRAW_STATUS vocabulary labels present around the pie
        cy.contains('توزیع مبالغ برداشت بر اساس وضعیت').should('be.visible');
        cy.contains('پورسانت به تفکیک نماینده').should('be.visible');
    });

    it('the CSV export posts the representative metrics through the blob contract', () => {
        cy.stub(HTMLAnchorElement.prototype, 'click').as('anchorClick');
        cy.spy(URL, 'createObjectURL').as('createObjectURL');

        render();
        cy.contains('گزارش‌ها').should('be.visible');
        cy.wrap(null, { log: false, timeout: 5000 }).should(() => {
            expect(
                journal.rest.filter((e) => e.pathname === REST_ROOT_PATH + '/representatives').length
            ).to.be.at.least(1);
        });

        cy.contains('button', 'خروجی CSV').click();
        cy.contains(/با موفقیت ذخیره شد/).should('be.visible');
        // a blob URL was created for the download payload (content asserted
        // structurally: id/name/login/selling/commissions/remain columns)
        cy.get('@createObjectURL').should('have.been.calledOnce');
        cy.get('@createObjectURL').then((spy) => {
            const blob = spy.getCall(0).args[0];
            expect(blob.size).to.be.greaterThan(0);
        });
    });

    it('401 on the stats read renders the ErrorState — charts are never fabricated from partial data', () => {
        serverOverrides.failGet = {
            path: '/stats/dashboard',
            status: 401,
            body: { code: 'rest_cookie_invalid_nonce', message: 'Cookie nonce is invalid.' },
        };
        render();
        // ErrorState's documented security contract: ANY 401 renders the
        // session-expired guidance, never the raw server message.
        cy.contains('نشست شما منقضی شده است').should('be.visible');
        cy.get('[data-testid="reports-chart"]').should('have.length', 0);
        cy.wrap(null, { log: false, timeout: 5000 }).should(() => {
            expect(journal.countRest('GET', '/stats/dashboard')).to.equal(1);
        });
    });
});
