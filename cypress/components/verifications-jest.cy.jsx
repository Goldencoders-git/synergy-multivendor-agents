/**
 * Verifications flow — the pending-review queue.
 *
 * Exact-title 1:1 port of the Jest suite
 * frontend-admin/src/__tests__/verifications.flow.int.test.jsx
 * (jest 4 tests → cypress 4 tests, titles preserved verbatim).
 *
 * Phase-3.1 remediation (D-2) semantics preserved: the doc_status column
 * uses the MUI X v8 valueGetter signature, so the queue renders for real;
 * the doc-kind filter and the approve path through the ConfirmDialog gate
 * into the hardened admin-ajax handler (data[nonce]/id/status/type
 * contract) stay fully wired. The hook-level whitelist and invalidation
 * details live in useRepresentativeActions-jest.cy.jsx and
 * smaAdminApi-jest.cy.jsx.
 */

import React from 'react';
import { MemoryRouter } from 'react-router-dom';

import { Verifications } from '@features/Verifications';

import { mountWithProviders } from '../support/mountApp';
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
    return mountWithProviders(<MemoryRouter><Verifications /></MemoryRouter>, { router: false });
}

describe('Verifications flow (msw integration)', () => {
    it('D-2: the queue renders the personal/submitted row with its chip and actions (v8 valueGetter proven)', () => {
        // Formerly "[KNOWN DEFECT D-2] the queue crashes": after the v8
        // signature migration the submitted-only row renders; the chip is
        // asserted INSIDE the grid because the status filter select displays
        // the same label as its current value.
        render();
        cy.contains('تأیید مدارک').should('be.visible');
        cy.get('[role="grid"]').should('exist');
        // default filters: kind=personal + status=submitted → only rep 102
        assertCountText('مریم صادقی', 1);
        cy.contains('علی رضایی').should('not.exist');
        cy.contains('حسین کاظمی').should('not.exist');
        // the valueGetter/doc chip renders inside the grid
        cy.get('[role="grid"]').within(() => {
            cy.contains('در انتظار بررسی').should('be.visible');
            // both row actions reachable (were unreachable: the screen crashed)
            cy.get('button').should('have.length.of.at.least', 1);
            cy.contains('button', 'تأیید').should('be.enabled');
            cy.contains('button', 'حذف').should('be.enabled');
        });
        cy.wrap(null, { log: false, timeout: 5000 }).should(() => {
            expect(journal.countRest('GET', '/representatives')).to.equal(1);
        });
    });

    it('D-2: switching the doc kind re-filters clientside to the address/submitted row', () => {
        render();
        cy.contains('تأیید مدارک').should('be.visible');
        cy.get('[role="grid"]').should('exist');

        cy.contains('label', 'وضعیت مدارک').closest('.MuiFormControl-root').find('.MuiSelect-select').click();
        cy.contains('[role="option"]', 'مدارک آدرس').click();

        assertCountText('علی رضایی', 1);
        cy.contains('مریم صادقی').should('not.exist');
    });

    it('approve flow: dialog gate → hardened admin-ajax write with the data[] nonce contract', () => {
        render();
        assertCountText('مریم صادقی', 1);

        cy.get('button:contains("تأیید")').eq(0).click();
        cy.get('[role="dialog"]').within(() => {
            // the confirmation dialog states the target + the effect precisely
            cy.contains('تأیید مدارک').should('be.visible');
            cy.contains('وضعیت مدرک نماینده «102» به «تأییدشده» تغییر می‌کند.').should('be.visible');
        });

        // confirm INSIDE the dialog (the row button shares the label)
        cy.get('[role="dialog"]').contains('button', 'تأیید').click();

        cy.wrap(null, { log: false, timeout: 5000 }).should(() => {
            expect(journal.ajaxCount()).to.equal(1);
        });
        cy.then(() => {
            const posted = journal.lastAjax();
            expect(posted.body.action).to.equal('change_representative_verify_status');
            expect(posted.body['data[nonce]']).to.exist;
            expect(posted.body['data[id]']).to.equal('102');
            expect(posted.body['data[status]']).to.equal('approved');
            expect(posted.body['data[type]']).to.equal('personal');
        });
        // success snackbar over the app vocabulary (the legacy success
        // message 'انجام شد' is consumed by the hook, never shown raw)
        cy.contains('با موفقیت ذخیره شد').should('be.visible');
    });

    it('401 on the queue read renders the server error message + retry button', () => {
        serverOverrides.failGet = {
            path: '/representatives',
            status: 401,
            body: { code: 'rest_cookie_invalid_nonce', message: 'Cookie nonce is invalid.' },
        };
        render();
        // ErrorState's documented security contract: ANY 401 renders the
        // session-expired guidance, never the raw server message.
        cy.contains('نشست شما منقضی شده است').should('be.visible');
        cy.contains('button', 'تلاش مجدد').should('be.visible');
        cy.wrap(null, { log: false, timeout: 5000 }).should(() => {
            expect(journal.countRest('GET', '/representatives')).to.equal(1);
        });
    });
});
