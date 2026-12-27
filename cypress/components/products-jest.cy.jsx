/**
 * Products flow — server-paged catalogue + Phase-1 mutation contracts.
 *
 * Exact-title 1:1 port of the Jest suite
 * frontend-admin/src/__tests__/products.flow.int.test.jsx
 * (jest 9 tests → cypress 9 tests, titles preserved verbatim).
 *
 * Covers: list rendering (price/sale price/stock states), search param
 * propagation, the price-update confirmation path (synergy/v1/updateproduct
 * contract incl. the `t` cache-buster and sale_price omission semantics),
 * the edit dialog fields now rendering inside ConfirmDialog (D-3 fix),
 * the bot flag switch contract + fixed string-flag rendering ('0' is OFF,
 * D-4 fix), server failure snackbars, and the 401 read path.
 *
 * Pagination interactions are not exercised here — they live in
 * data-table-jest.cy.jsx.
 */

import React from 'react';
import { MemoryRouter } from 'react-router-dom';

import { ProductsPage } from '@features/ProductsPage';

import { mountWithProviders } from '../support/mountApp';
import {
    installFlowNetworkIsland,
    journal,
    serverOverrides,
    resetFlowIslandState,
} from '../support/mswInterop';
import { assertCountText } from '../support/rtlDom';

const REST_ROOT_PATH = '/wp-json/sma-admin/v1';
const REST_SYNERGY_PATH = '/wp-json/synergy/v1';

beforeEach(() => {
    installFlowNetworkIsland();
});

afterEach(() => {
    resetFlowIslandState();
});

function render() {
    return mountWithProviders(<MemoryRouter><ProductsPage /></MemoryRouter>, { router: false });
}

/** Waits for the grid rows to actually mount before cell-level queries. */
function waitRowsMount() {
    cy.contains('محصولات').should('be.visible');
    cy.contains('لپ‌تاپ مدل A').should('be.visible');
    cy.contains('گوشی مدل B').should('be.visible');
}

describe('Products flow (msw integration)', () => {
    it('renders the catalogue with price cells and stock states', () => {
        render();
        waitRowsMount();
        // stock vocabulary computed from stock_status (instock → موجود)
        assertCountText('موجود', 1);
        assertCountText('ناموجود', 1);
        // price money formatting (Persian digits, comma grouping)
        assertCountText('۴۲,۰۰۰,۰۰۰', 1);
        cy.wrap(null, { log: false, timeout: 5000 }).should(() => {
            expect(journal.countRest('GET', '/products')).to.equal(1);
        });
    });

    it('the search field propagates the search param to the products endpoint', () => {
        render();
        waitRowsMount();

        cy.contains('label', 'جستجو').closest('.MuiFormControl-root').find('input').type('گوشی');
        cy.wrap(null, { log: false, timeout: 5000 }).should(() => {
            const fetches = journal.rest.filter((entry) => entry.pathname === REST_ROOT_PATH + '/products');
            expect(fetches.some((entry) => entry.search.search === 'گوشی')).to.equal(true);
        });
    });

    it('D-3: the edit dialog renders the price/sale-price fields and the stock switch (ConfirmDialog children)', () => {
        render();
        waitRowsMount();

        cy.get('button:contains("ویرایش")').eq(1).click(); // row 9002 (گوشی مدل B)

        cy.get('[role="dialog"]').within(() => {
            // the message names the target and the update prompt
            cy.contains(/گوشی مدل B/).should('be.visible');
            cy.contains(/قیمت و موجودی این محصول/).should('be.visible');
            // Phase-3.1 D-3 fix: the editable children now render with the
            // row's stored values prefilled (the dialog was message-only).
            cy.contains('label', 'قیمت').closest('.MuiFormControl-root').find('input').should('have.value', '18000000');
            cy.contains('label', 'قیمت فروش ویژه').closest('.MuiFormControl-root').find('input').should('have.value', '17000000');
            cy.get('[role="switch"]').should('not.be.checked'); // 9002 stock_status=outofstock
            cy.contains('ناموجود').should('be.visible');
        });
    });

    it('edit → confirm posts the stored draft values through synergy/v1/updateproduct as a POST JSON body (D-08)', () => {
        render();
        waitRowsMount();

        cy.get('button:contains("ویرایش")').eq(1).click(); // row 9002 (گوشی مدل B)

        cy.get('[role="dialog"]').contains('button', 'تأیید').click();

        cy.wrap(null, { log: false, timeout: 5000 }).should(() => {
            const update = journal.rest.find((entry) => entry.pathname === REST_SYNERGY_PATH + '/updateproduct');
            expect(update).to.exist;
            expect(update.method).to.equal('POST');
            expect(update.body).to.exist;
            expect(update.body.id).to.equal('9002');
            // confirming without touching the fields is a no-op echo of the
            // server data (the prefilled draft is exactly what gets written)
            expect(update.body.price).to.equal('18000000');
            expect(update.body.sale_price).to.equal('17000000');
            expect(update.body.is_in_stock).to.equal('0');
            expect(update.search.t).to.be.undefined;
        });
        cy.contains('با موفقیت ذخیره شد').should('be.visible');
    });

    it('D-3: editing the dialog values then confirming posts the edited draft through the contract', () => {
        render();
        waitRowsMount();

        cy.get('button:contains("ویرایش")').eq(1).click(); // row 9002 (گوشی مدل B)

        // change the price and flip the stock switch ON; the sale price
        // stays untouched so the stored 17000000 is written unchanged
        cy.get('[role="dialog"]').within(() => {
            cy.contains('label', 'قیمت').closest('.MuiFormControl-root').find('input').clear().type('20000000');
            cy.get('[role="switch"]').click();
        });

        cy.get('[role="dialog"]').contains('button', 'تأیید').click();

        cy.wrap(null, { log: false, timeout: 5000 }).should(() => {
            const update = journal.rest.find((entry) => entry.pathname === REST_SYNERGY_PATH + '/updateproduct');
            expect(update).to.exist;
            expect(update.method).to.equal('POST');
            expect(update.body.id).to.equal('9002');
            expect(update.body.price).to.equal('20000000');
            expect(update.body.sale_price).to.equal('17000000');
            // the toggled stock flag runs the existing Boolean→'1'/'0' contract
            expect(update.body.is_in_stock).to.equal('1');
            expect(update.search.t).to.be.undefined;
        });
        cy.contains('با موفقیت ذخیره شد').should('be.visible');
    });

    it('D-4: the bot flag renders the exact string contract — "1" ON, "0" OFF', () => {
        render();
        waitRowsMount();

        // fixture: 9001 update_by_bot='1', 9002 update_by_bot='0'. After the
        // phase-3.1 isEnabledFlag fix the string '0' no longer leaks as an
        // ON switch (Boolean('0') was true before the fix).
        cy.get('[role="switch"]').should('have.length', 2);
        cy.get('[role="switch"]').eq(0).should('be.checked');  // 9001: '1'
        cy.get('[role="switch"]').eq(1).should('not.be.checked'); // 9002: '0'
        cy.wrap(null, { log: false }).should(() => {
            expect(journal.rest.find((e) => e.pathname.includes('/updateproductbybot'))).to.be.undefined;
        });
    });

    it('toggling the bot switches posts the updateproductbybot contract with each new enable flag', () => {
        render();
        waitRowsMount();

        // 9002 renders OFF ('0') after the D-4 fix → clicking it enables the
        // bot and the contract receives '1'
        cy.get('[role="switch"]').should('have.length', 2);
        cy.get('[role="switch"]').eq(1).click(); // row 9002 (گوشی مدل B)

        cy.wrap(null, { log: false, timeout: 5000 }).should(() => {
            const bot = journal.rest.find((entry) => entry.pathname === REST_SYNERGY_PATH + '/updateproductbybot');
            expect(bot).to.exist;
            expect(bot.method).to.equal('POST');
            expect(bot.body.id).to.equal('9002');
            expect(bot.body.update_by_bot).to.equal('1');
        });
        cy.contains('با موفقیت ذخیره شد').should('be.visible');

        // and the reverse: disabling 9001 (rendered ON) posts '0'
        // (the grid may refetch after the first write → re-acquire switches)
        cy.get('[role="switch"]').eq(0).click(); // row 9001 (لپ‌تاپ مدل A)
        cy.wrap(null, { log: false, timeout: 5000 }).should(() => {
            const bot = journal.rest.find(
                (entry) => entry.pathname === REST_SYNERGY_PATH + '/updateproductbybot' && entry.body && entry.body.id === '9001'
            );
            expect(bot).to.exist;
            expect(bot.method).to.equal('POST');
            expect(bot.body.update_by_bot).to.equal('0');
        });
    });

    it('a failing bot update surfaces the normalized server message and no success cue', () => {
        serverOverrides.failGet = {
            path: '/updateproductbybot',
            status: 401,
            body: { code: 'rest_cookie_invalid_nonce', message: 'Cookie nonce is invalid.' },
        };
        render();
        waitRowsMount();

        cy.get('[role="switch"]').should('have.length', 2);
        cy.get('[role="switch"]').eq(0).click(); // row 9001

        cy.wrap(null, { log: false, timeout: 5000 }).should(() => {
            expect(journal.rest.some((entry) => entry.pathname === REST_SYNERGY_PATH + '/updateproductbybot')).to.equal(true);
        });
        // the api layer normalizes fetch errors → error.message (see smaAdminApi.js:38)
        cy.contains('Cookie nonce is invalid.').should('be.visible');
        cy.contains('با موفقیت ذخیره شد').should('not.exist');
    });

    it('401 on the catalogue read renders the server error message + retry', () => {
        serverOverrides.failGet = {
            path: '/products',
            status: 401,
            body: { code: 'rest_cookie_invalid_nonce', message: 'Cookie nonce is invalid.' },
        };
        render();
        // ErrorState's documented security contract: ANY 401 renders the
        // session-expired guidance, never the raw server message.
        cy.contains('نشست شما منقضی شده است').should('be.visible');
        cy.contains('button', 'تلاش مجدد').should('be.visible');
        cy.wrap(null, { log: false, timeout: 5000 }).should(() => {
            expect(journal.countRest('GET', '/products')).to.equal(1);
        });
    });
});
