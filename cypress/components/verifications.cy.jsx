/**
 * Component c-test — Verifications queue (phase-3.1 D-2 fix family): the
 * doc_status column uses the v8 valueGetter signature, so the
 * personal/submitted row renders with its chip and the approve/reject
 * actions are reachable. The admin-ajax gate write is covered at hook
 * level in the jest suite; here the queue READ + filter are proven
 * through the real RTK path.
 */

import React from 'react';
import { mountWithProviders, REST_ROOT } from '../support/mountApp';
import { Verifications } from '@features/Verifications';

const REPRESENTATIVES = {
    items: [
        { id: 101, display_name: 'علی رضایی', user_login: 'ali.rezaei', selling: 1, fully_verified: 1, personal_verify_status: 'approved', address_verify_status: 'submitted', metrics: { commissions_total: 620000, remain: 155000, withdraws_total: 465000, completed_orders: 24 } },
        { id: 102, display_name: 'مریم صادقی', user_login: 'maryam.s', selling: 0, fully_verified: 0, personal_verify_status: 'submitted', address_verify_status: 'rejected', metrics: { commissions_total: 180000, remain: 180000, withdraws_total: 0, completed_orders: 9 } },
    ],
};

describe('features/Verifications queue (cypress component)', () => {
    it('renders the personal/submitted row with its chip and row actions (D-2)', () => {
        cy.intercept('GET', `${REST_ROOT}/representatives*`, { statusCode: 200, body: REPRESENTATIVES }).as('reps');
        mountWithProviders(<Verifications />);
        cy.wait('@reps');
        cy.get('[role="grid"]').contains('مریم صادقی').should('be.visible');
        cy.get('[role="grid"]').contains('در انتظار بررسی').should('exist');
        cy.contains('button', 'تأیید').should('be.visible');
        cy.contains('button', 'حذف').should('be.visible');
        // only the submitted-personal queue row is listed
        cy.get('[role="grid"]').contains('علی رضایی').should('not.exist');
    });
});
