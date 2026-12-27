/**
 * Component c-test — ProductsPage bot flag (phase-3.1 D-4 fix family):
 * the contract carries the STRINGS '1'/'0'; Boolean('0') rendered OFF
 * flags as ON. Runs the REAL RTK read through cy.intercept'ed contract
 * fixtures, plus the toggle write contract (updateproductbybot, '1'/'0').
 */

import React from 'react';
import { mountWithProviders, REST_ROOT, REST_SYNERGY } from '../support/mountApp';
import { ProductsPage } from '@features/ProductsPage';

const PRODUCTS = [
    { id: 9001, name: 'لپ‌تاپ مدل A', type: 'simple', price: 42000000, sale_price: 0, stock_status: 'instock', update_by_bot: '1' },
    { id: 9002, name: 'گوشی مدل B', type: 'simple', price: 18000000, sale_price: 17000000, stock_status: 'outofstock', update_by_bot: '0' },
];

describe('features/ProductsPage bot flag (cypress component)', () => {
    it('renders the exact string contract: "1" ON, "0" OFF (D-4 regression)', () => {
        cy.intercept('GET', `${REST_ROOT}/products*`, { statusCode: 200, body: { items: PRODUCTS, total: PRODUCTS.length } }).as('products');
        mountWithProviders(<ProductsPage />);
        cy.wait('@products');
        cy.get('[role="grid"]').contains('لپ‌تاپ مدل A').should('be.visible');
        cy.contains('گوشی مدل B').should('be.visible');
        cy.get('[role="grid"] .MuiSwitch-input').then((inputs) => {
            expect(inputs.length).to.equal(2);
            // DOM truthiness of the switch input matches the flag contract
            expect(inputs[0].checked).to.equal(true); // 9001: '1'
            expect(inputs[1].checked).to.equal(false); // 9002: '0'
        });
    });

    it('toggling writes the updateproductbybot contract with the flipped flag', () => {
        cy.intercept('GET', `${REST_ROOT}/products*`, { statusCode: 200, body: { items: PRODUCTS, total: PRODUCTS.length } }).as('products');
        cy.intercept('POST', `${REST_SYNERGY}/updateproductbybot`, { statusCode: 200, body: { status: 'success', message: 'bot updated' } }).as('botWrite');
        mountWithProviders(<ProductsPage />);
        cy.wait('@products');
        // 9002 renders OFF ('0') after the D-4 fix → clicking enables the bot
        cy.get('[role="grid"] .MuiSwitch-input').eq(1).click();
        cy.wait('@botWrite').then((interception) => {
            expect(interception.request.method).to.eq('POST');
            expect(interception.request.url).to.include('updateproductbybot');
            // D-08: the write payload is a JSON body, not query params
            expect(interception.request.body).to.deep.eq({ id: '9002', update_by_bot: '1' });
        });
    });
});
