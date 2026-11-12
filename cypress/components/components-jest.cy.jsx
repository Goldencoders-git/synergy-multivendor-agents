/**
 * Cypress component spec — RTL presentation atoms + ConfirmDialog behavior.
 *
 * Exact-title 1:1 port of the Jest suite
 * frontend-admin/src/__tests__/components.test.jsx
 * (jest 6 tests → cypress 6 tests, titles preserved verbatim).
 *
 * The pre-existing cypress/components/confirm-dialog.cy.jsx is the phase-3
 * complementary c-test family and remains untouched — no coverage is
 * removed or weakened by this port.
 *
 * jest.fn() → cy.spy().as(...). The jest RTL <I18nextProvider>+
 * <MemoryRouter> harness maps onto mountWithProviders (the same provider
 * stack, with i18n booted to fa exactly like the jest beforeAll hook).
 */

import React from 'react';
import { mountWithProviders } from '../support/mountApp';
import { ConfirmDialog } from '@components/ConfirmDialog';
import { SellingChip, WithdrawStatusChip } from '@components/Atom';

describe('RTL/Persian presentation atoms', () => {
    it('WithdrawStatusChip renders the authoritative Persian label for status 3', () => {
        mountWithProviders(<WithdrawStatusChip status={3} />);
        cy.contains('پرداخت‌شده').should('be.visible');
    });

    it('WithdrawStatusChip renders a dash for invented statuses (never fabricated labels)', () => {
        mountWithProviders(<WithdrawStatusChip status={9} />);
        cy.contains('—').should('be.visible');
    });

    it('SellingChip swaps between the active/inactive vocabulary', () => {
        mountWithProviders(<SellingChip selling />);
        cy.contains('فعال').should('be.visible');
        // rerender with selling={false} → fresh mount of the same component
        // into the same (auto-unmounted per test) domain, i18n unchanged.
        mountWithProviders(<SellingChip selling={false} />);
        cy.contains('غیرفعال').should('be.visible');
    });
});

describe('ConfirmDialog behavior', () => {
    it('message present; cancel closes; busy locks the confirm button', () => {
        const onClose = cy.spy().as('onClose');
        const onConfirm = cy.spy().as('onConfirm');
        mountWithProviders(
            <ConfirmDialog
                open
                busy
                title="تغییر وضعیت"
                message="وضعیت درخواست برداشت «55» به «پرداخت‌شده» تغییر می‌کند."
                onClose={onClose}
                onConfirm={onConfirm}
            />
        );
        cy.contains(/تغییر می‌کند/).should('be.visible');
        // When busy, the whole dialog is locked (cancel included) so the
        // user cannot dismiss mid-mutation.
        cy.get('[role="dialog"]').contains('button', 'لغو').should('be.disabled').click({ force: true });
        cy.get('@onClose').should('not.have.been.called');

        cy.get('[role="dialog"]').contains('button', 'در حال بارگذاری…').should('be.disabled').click({ force: true });
        cy.get('@onConfirm').should('not.have.been.called');
    });

    it('confirm fires onConfirm when not busy', () => {
        const onConfirm = cy.spy().as('onConfirm');
        mountWithProviders(
            <ConfirmDialog open title="t" message="m" onClose={() => {}} onConfirm={onConfirm} />
        );
        cy.get('[role="dialog"]').contains('button', 'تأیید').click();
        cy.get('@onConfirm').should('have.been.calledOnce');
    });

    it('dialog is not rendered when open=false', () => {
        mountWithProviders(<ConfirmDialog open={false} title="t" message="m" onClose={() => {}} onConfirm={() => {}} />);
        cy.contains('m').should('not.exist');
    });
});
