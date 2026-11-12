/**
 * Component c-test — CommissionOrders (phase-3.1 D-6 fix family) through
 * the REAL RTK read: the contract keys rows by order_id (no id field) and
 * the getRowId fix means MULTIPLE PHP-computed orders render without the
 * MUI X unique-id crash.
 */

import React from 'react';
import { mountWithProviders, REST_ROOT } from '../support/mountApp';
import { CommissionOrders } from '@features/CommissionOrders';

const REPRESENTATIVES = {
    items: [
        { id: 101, display_name: 'علی رضایی', user_login: 'ali.rezaei', selling: 1, fully_verified: 1, personal_verify_status: 'approved', address_verify_status: 'submitted', metrics: { commissions_total: 620000, remain: 155000, withdraws_total: 465000, completed_orders: 24 } },
    ],
};

const ORDERS = [
    { order_id: 8001, date: '2025-07-30 14:10:00', total: 245000, commission: 24500, items: [{ name: 'کالای نمونه', quantity: 2 }] },
    { order_id: 8002, date: '2025-08-02 11:05:00', total: 88000, commission: 4400, items: [{ name: 'کالای دوم', quantity: 1 }] },
];

describe('features/CommissionOrders row identity (cypress component)', () => {
    it('renders multiple order_id-keyed orders via the deep-link user_id contract (D-6)', () => {
        cy.intercept('GET', `${REST_ROOT}/representatives*`, { statusCode: 200, body: REPRESENTATIVES }).as('reps');
        cy.intercept('GET', `${REST_ROOT}/commissions/orders*`, { statusCode: 200, body: { items: ORDERS, total: ORDERS.length } }).as('orders');
        mountWithProviders(<CommissionOrders />, { route: '/commissions/orders?user_id=101' });
        cy.wait('@reps');
        cy.wait('@orders').then((interception) => {
            expect(interception.request.query.user_id).to.equal('101');
        });
        // BOTH PHP-computed orders mount (pre-fix the unique-id check threw)
        cy.get('[role="grid"]').contains('کالای نمونه').should('be.visible');
        cy.get('[role="grid"]').contains('کالای دوم').should('be.visible');
        cy.contains('8001').should('exist');
        cy.contains('8002').should('exist');
    });
});
