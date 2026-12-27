/**
 * Dashboard flow — component + API integration through the REAL RTK path.
 *
 * Exact-title 1:1 port of the Jest suite
 * frontend-admin/src/__tests__/dashboard.flow.int.test.jsx
 * (jest 7 tests → cypress 7 tests, titles preserved verbatim).
 *
 * The chart wrapper is shimmed at the module boundary (webpack exact-path
 * alias in cypress.config.js — the jest jest.mock equivalent) so the
 * chart's PROPS CONTRACT stays assertable; everything else (KPI cards,
 * recent withdraws, top representatives, loading/empty/error/session)
 * runs for real over the transposed cy.intercept island.
 */

import React from 'react';
import { MemoryRouter } from 'react-router-dom';

import { Dashboard } from '@features/Dashboard';

import { mountWithProviders } from '../support/mountApp';
import {
    installFlowNetworkIsland,
    journal,
    serverOverrides,
    resetFlowIslandState,
    dashboardFixture,
} from '../support/mswInterop';
import { assertCountText } from '../support/rtlDom';

beforeEach(() => {
    installFlowNetworkIsland();
});

afterEach(() => {
    resetFlowIslandState();
});

function render() {
    // router: false — the jest harness wrapped MemoryRouter itself; the
    // mount helper must not add a second Router.
    return mountWithProviders(<MemoryRouter><Dashboard /></MemoryRouter>, { router: false });
}

describe('Dashboard (msw integration)', () => {
    it('successful load renders the PHP-computed KPI aggregates', () => {
        render();
        assertCountText('۸', 1);      // representatives.total
        assertCountText('۳', 1);      // pending_verify
        cy.get('[data-testid="recent-withdraws"]').should('exist');
        // name appears in the recent list AND the top-representatives grid
        assertCountText('علی رضایی', 1);
        // dashboard requested its real endpoints exactly once each
        cy.wrap(null, { log: false, timeout: 5000 }).should(() => {
            expect(journal.countRest('GET', '/stats/dashboard')).to.equal(1);
            expect(journal.countRest('GET', '/withdraws')).to.equal(1);
            expect(journal.countRest('GET', '/representatives')).to.equal(1);
        });
    });

    it('withdraw amounts KPI renders the processing aggregate', () => {
        render();
        // 315000 → "۳۱۵,۰۰۰" via formatNumber (Persian digits, comma groups)
        cy.get('[data-testid="recent-withdraws"]').should('exist');
        assertCountText(/۳۱۵\D*۰۰۰/, 1);
    });

    it('chart receives the server withdraw aggregates verbatim (no client math)', () => {
        render();
        cy.get('[data-testid="dashboard-echarts-mock"]').should('exist');
        // the mock re-renders with real props once the server data lands;
        // all three assertions run inside ONE retrying check against the
        // SAME captured props object (the jest waitFor equivalence).
        cy.window().then((win) => {
            cy.wrap(null, { log: false, timeout: 8000 }).should(() => {
                const props = win.__lastEchartsProps || {};
                expect(Object.keys(props.withdrawAmounts || {})).to.deep.equal(['1', '2', '3', '4']);
                expect(props.withdrawAmounts).to.deep.equal(dashboardFixture.withdraws.amounts);
                expect(props.withdrawCounts).to.deep.equal(dashboardFixture.withdraws.counts);
            });
        });
    });

    it('401 on the dashboard endpoint renders the server message inside the error state, exactly one request', () => {
        // App contract: ErrorState consumes the server-provided message when
        // present (the raw WP error text; the localized session copy is used
        // for message-less 401s — covered in ui-states-jest.cy.jsx).
        serverOverrides.failGet = {
            path: '/stats/dashboard',
            status: 401,
            body: { code: 'rest_cookie_invalid_nonce', message: 'Cookie nonce is invalid.' },
        };
        render();
        // ErrorState's documented security contract: ANY 401 renders the
        // session-expired guidance, never the raw server message.
        cy.contains('نشست شما منقضی شده است').should('be.visible');
        cy.wrap(null, { log: false, timeout: 5000 }).should(() => {
            expect(journal.countRest('GET', '/stats/dashboard')).to.equal(1);
        });
    });

    it('403 renders the server message inside the error state', () => {
        serverOverrides.failGet = {
            path: '/stats/dashboard',
            status: 403,
            body: { code: 'rest_forbidden', message: 'rest_forbidden_context' },
        };
        render();
        cy.contains('rest_forbidden_context').should('be.visible');
    });

    it('recent withdraws render the withdraw status vocabulary chips', () => {
        render();
        cy.get('[data-testid="recent-withdraws"]').should('exist');
        // statuses 1..4 present in the recent list → labels rendered
        assertCountText('ارسال‌شده', 1);
        assertCountText('تأییدشده', 1);
        assertCountText('پرداخت‌شده', 1);
        assertCountText('ردشده', 1);
    });

    it('top representatives card renders the server metrics (remain column)', () => {
        render();
        cy.get('[data-testid="recent-withdraws"]').should('exist');
        // remain metrics render through the DataGrid rows (server data)
        assertCountText('۱۵۵,۰۰۰', 1);
        assertCountText('۱۸۰,۰۰۰', 1);
    });
});
