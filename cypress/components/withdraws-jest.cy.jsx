/**
 * Withdraws flow — component + API integration through the REAL RTK path.
 *
 * Exact-title 1:1 port of the Jest suite
 * frontend-admin/src/__tests__/withdraws.flow.int.test.jsx
 * (jest 4 tests → cypress 4 tests, titles preserved verbatim).
 *
 * Phase-3.1 remediation (D-2) semantics preserved: the list renders for
 * real through the MUI X v8 valueGetter signature — display names PROVE
 * the valueGetter (they exist nowhere else in the payload contract);
 * chips/money/Jalali prove the cell renderers; the status-dialog flow
 * (ConfirmDialog children → uncontrolled select → POST /withdraws/{id}/status)
 * stays fully wired. The low-level contracts (filter query, invalidation
 * refetch, whitelist) live in smaAdminApi-jest.cy.jsx.
 */

import React from 'react';
import { MemoryRouter } from 'react-router-dom';

import { Withdraws } from '@features/Withdraws';

import { mountWithProviders, REST_ROOT } from '../support/mountApp';
import {
    installFlowNetworkIsland,
    journal,
    serverOverrides,
    resetFlowIslandState,
} from '../support/mswInterop';
import { assertCountText } from '../support/rtlDom';

beforeEach(() => {
    installFlowNetworkIsland();
});

afterEach(() => {
    resetFlowIslandState();
});

function render() {
    return mountWithProviders(<MemoryRouter><Withdraws /></MemoryRouter>, { router: false });
}

describe('Withdraws flow (msw integration)', () => {
    it('D-2: the withdraws list renders representative API data (v8 valueGetter proven)', () => {
        // Formerly "[KNOWN DEFECT D-2] the list crashes": after the v8
        // signature migration the four display names are the valueGetter's
        // output; the chips prove the renderCell stack, and the row buttons
        // prove the list is interactive — all replaced the old
        // crash-boundary assertions directly.
        render();
        assertCountText('علی رضایی', 1);
        assertCountText('مریم صادقی', 1);
        assertCountText('حسین کاظمی', 1);
        assertCountText('سارا نوری', 1);
        // status chips over the strict 1..4 vocabulary
        assertCountText('ارسال‌شده', 1);
        assertCountText('تأییدشده', 1);
        assertCountText('پرداخت‌شده', 1);
        assertCountText('ردشده', 1);
        // one status button per row (was unreachable: the screen crashed)
        cy.get('button:contains("تغییر وضعیت")').should('have.length', 4);
        cy.wrap(null, { log: false, timeout: 5000 }).should(() => {
            expect(journal.countRest('GET', '/withdraws')).to.equal(1);
        });
    });

    it('D-2: the status-change dialog now renders its children and writes through the real contract', () => {
        // The ConfirmDialog children fix makes the WithdrawStatusChip +
        // uncontrolled status select reachable; the confirm path is the
        // financial write contract (POST /withdraws/{id}/status).
        render();
        assertCountText('علی رضایی', 1);

        cy.get('button:contains("تغییر وضعیت")').eq(0).click();
        cy.get('[role="dialog"]').within(() => {
            // PO-WITHDRAWAL-01: the dialog records a decision.
            cy.contains('ثبت تصمیم').should('be.visible');
            // children of the dialog (D-3/D-2 interplay): the current-status
            // chip AND the status select both restate 'ارسال‌شده' inside the
            // dialog — existence proves ≥1 (the getAllByText ≥1 contract).
            cy.contains('ارسال‌شده').should('be.visible');
        });
        // the children status select is reachable; its uncontrolled default
        // is the current status ("ارسال‌شده" = 1)
        const statusSelect = cy.get('[role="dialog"]').find('.MuiSelect-select');
        statusSelect.should('have.text', 'ارسال‌شده');
        statusSelect.click();
        cy.contains('[role="option"]', 'تأییدشده').click();

        cy.get('[role="dialog"]').contains('button', 'تأیید').click();

        cy.wrap(null, { log: false, timeout: 5000 }).should(() => {
            expect(journal.countRest('POST', '/withdraws/55/status')).to.equal(1);
        });
        cy.then(() => {
            const posted = journal.rest.find((entry) => entry.method === 'POST');
            expect(posted.body).to.deep.equal({ status: 2, reason: '' });
        });
        // success snackbar over the app vocabulary
        cy.contains('با موفقیت ذخیره شد').should('be.visible');
    });

    it('401 on the withdraws read renders the session error state (ErrorState replaces the grid)', () => {
        serverOverrides.failGet = {
            path: '/withdraws',
            status: 401,
            body: { code: 'rest_cookie_invalid_nonce', message: 'Cookie nonce is invalid.' },
        };
        render();
        // ErrorState's documented security contract: ANY 401 renders the
        // session-expired guidance, never the raw server message.
        cy.contains('نشست شما منقضی شده است').should('be.visible');
        cy.get('[role="grid"]').should('not.exist');
        cy.wrap(null, { log: false, timeout: 5000 }).should(() => {
            expect(journal.countRest('GET', '/withdraws')).to.equal(1);
        });
    });

    it('an empty result set renders the empty-state message instead of a fabricated list', () => {
        // one-time handler with manual journaling: handler-level overrides
        // take priority over the fixture island (last-registered matches
        // first), so journaling is replicated here for the count assertion
        // — exactly as the jest mswServer.use(...) override did.
        cy.intercept('GET', new RegExp(`^${REST_ROOT}/withdraws(?:[?].*)?$`), (req) => {
            const pathname = '/wp-json/sma-admin/v1/withdraws';
            journal.rest.push({
                method: 'GET',
                path: pathname + '?',
                pathname,
                search: { ...(req.query || {}) },
                headers: {},
                params: undefined,
                body: undefined,
            });
            req.reply({ items: [], total: 0 });
        });
        render();
        cy.contains('برداشت‌ها').should('be.visible');
        // v8 grid default empty message (see empty state in data-table)
        cy.contains(/بدون سطر/).should('be.visible');
        cy.wrap(null, { log: false, timeout: 5000 }).should(() => {
            expect(journal.countRest('GET', '/withdraws')).to.equal(1);
        });
    });
});
