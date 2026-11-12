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
        { id: 55, date: '2025-08-12 10:30:00', user: { display_name: 'علی رضایی' }, amount: 150000, status: 1, description: 'درخواست اول' },
        { id: 56, date: '2025-08-14 12:00:00', user: { display_name: 'مریم صادقی' }, amount: 90000, status: 2, description: '' },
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
        cy.get('[role="dialog"]').contains('تغییر وضعیت').should('be.visible');
        // children reachability (frozen-RTK protection: the select is a
        // controlled-in-state widget, it never mutates cached row data)
        cy.get('[role="dialog"]').contains('ارسال‌شده').should('exist');
        cy.get('[role="dialog"]').contains('وضعیت').should('exist');

        cy.get('[role="dialog"]').find('[role="combobox"]').click();
        cy.get('[role="option"]').contains('تأییدشده').click();
        cy.get('[role="dialog"]').contains('button', 'تأیید').click();

        cy.wait('@statusWrite').then((interception) => {
            expect(interception.request.url).to.include('/withdraws/55/status');
            expect(interception.request.body).to.deep.equal({ status: 2 });
        });
        cy.contains('با موفقیت ذخیره شد').should('be.visible');
    });
});
