/**
 * Component c-test — Withdraws (phase-3.1 D-2/D-3 fix families) through
 * the REAL RTK path: the v8 valueGetter renders the list, the status
 * dialog renders its children (WithdrawStatusChip + uncontrolled select)
 * — proving the frozen Store data is never mutated — and the confirm
 * writes the strict financial contract POST /withdraws/{id}/status.
 */

import React from 'react';
import { mountWithProviders, REST_ROOT } from '../support/mountApp';
import { Withdraws } from '@features/Withdraws';

const WITHDRAWS = {
    items: [
        { id: 55, date: '2025-08-12 10:30:00', user: { display_name: 'علی رضایی' }, amount: 150000, status: 1, description: 'درخواست اول', decision: { reason: '', decided_by: 0, decided_by_name: '', decided_at: '' }, history: [] },
        {
            id: 56,
            date: '2025-08-14 12:00:00',
            user: { display_name: 'مریم صادقی' },
            amount: 90000,
            status: 2,
            description: '',
            decision: { reason: 'بررسی شد', decided_by: 1, decided_by_name: 'مدیر', decided_at: '2025-08-15 08:00:00' },
            history: [
                { status: 2, status_label: 'تأییدشده', previous_status: 1, previous_label: 'ارسال‌شده', actor_id: 1, actor_name: 'مدیر', has_reason: true, at: '2025-08-15 08:00:00' },
            ],
        },
    ],
    total: 2,
};

describe('features/Withdraws dialog flow (cypress component)', () => {
    it('renders representative rows through the v8 valueGetter (D-2)', () => {
        cy.intercept('GET', `${REST_ROOT}/withdraws*`, { statusCode: 200, body: WITHDRAWS }).as('withdraws');
        mountWithProviders(<Withdraws />);
        cy.wait('@withdraws');
        cy.contains('علی رضایی').should('be.visible');
        cy.contains('مریم صادقی').should('be.visible');
        cy.contains('ارسال‌شده').should('be.visible');
        cy.contains('button', 'تغییر وضعیت').should('be.visible');
    });

    it('the status dialog renders its children and writes POST /withdraws/55/status {status:2}', () => {
        cy.intercept('GET', `${REST_ROOT}/withdraws*`, { statusCode: 200, body: WITHDRAWS }).as('withdraws');
        cy.intercept('POST', `${REST_ROOT}/withdraws/*/status`, (req) => {
            req.reply({ statusCode: 200, body: { success: true, id: 55, status: req.body.status } });
        }).as('statusWrite');
        mountWithProviders(<Withdraws />);
        cy.wait('@withdraws');

        cy.contains('button', 'تغییر وضعیت').click();
        // PO-WITHDRAWAL-01: the dialog records a DECISION, not an edit.
        cy.get('[role="dialog"]').contains('ثبت تصمیم').should('be.visible');
        // children reachability (frozen-RTK protection: the select is a
        // controlled-in-state widget, it never mutates cached row data)
        cy.get('[role="dialog"]').contains('ارسال‌شده').should('exist');
        cy.get('[role="dialog"]').contains('وضعیت').should('exist');

        cy.get('[role="dialog"]').find('[role="combobox"]').click();
        cy.get('[role="option"]').contains('تأییدشده').click();
        cy.get('[role="dialog"]').contains('button', 'تأیید').click();

        cy.wait('@statusWrite').then((interception) => {
            expect(interception.request.url).to.include('/withdraws/55/status');
            expect(interception.request.body).to.deep.equal({ status: 2, reason: '' });
        });
        cy.contains('با موفقیت ذخیره شد').should('be.visible');
    });

    it('shows the stored decision reason in the list and the decision history dialog (AUD-07)', () => {
        cy.intercept('GET', `${REST_ROOT}/withdraws*`, { statusCode: 200, body: WITHDRAWS }).as('withdraws');
        mountWithProviders(<Withdraws />);
        cy.wait('@withdraws');

        // the list column shows the stored reason and a dash when empty
        cy.contains('دلیل تصمیم').should('be.visible');
        cy.contains('بررسی شد').should('be.visible');
        cy.contains('—').should('be.visible');

        cy.get('button:contains("سابقه")').eq(1).click();
        cy.get('[role="dialog"]').within(() => {
            cy.contains('سابقهٔ تصمیم').should('be.visible');
            cy.contains('بررسی شد').should('be.visible');
            cy.contains('مدیر').should('be.visible');
            cy.contains('ارسال‌شده → تأییدشده').should('be.visible');
        });
        cy.get('[role="dialog"]').contains('button', 'بستن').click();
        cy.get('[role="dialog"]').should('not.exist');
    });
});
