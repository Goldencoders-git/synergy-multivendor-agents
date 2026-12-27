/**
 * Representatives flow — list rendering, sell-status and docs-approve
 * mutations through the confirmation dialogs (admin-ajax gates), detail
 * drill-down with PHP-computed financials, and error/404 handling.
 *
 * Exact-title 1:1 port of the Jest suite
 * frontend-admin/src/__tests__/representatives.flow.int.test.jsx
 * (jest 7 tests → cypress 7 tests, titles preserved verbatim).
 *
 * RTL getAllByText(...).length count contracts ride on the RTL-equivalent
 * countText helper (support/rtlDom.jsx); journal waits use the retrying
 * should() form. Pagination interactions are intentionally NOT exercised
 * here: they are covered in data-table-jest.cy.jsx.
 */

import React from 'react';
import { MemoryRouter, Routes, Route, useParams } from 'react-router-dom';

import { Representatives, RepresentativeDetail } from '@features/Representatives';

import { mountWithProviders } from '../support/mountApp';
import {
    installFlowNetworkIsland,
    journal,
    serverOverrides,
    resetFlowIslandState,
} from '../support/mswInterop';
import { assertCountText } from '../support/rtlDom';

const REP_ADMIN_NONCE = 'cy-rep-nonce-1';

beforeEach(() => {
    installFlowNetworkIsland();
});

afterEach(() => {
    resetFlowIslandState();
});

/** Route the userId through react-router's useParams (the jest port). */
function DetailProxy() {
    const { userId } = useParams();
    return <RepresentativeDetail userId={Number(userId)} />;
}

describe('Representatives list flow (msw integration)', () => {
    it('renders the server rows: names, sell chips, verification badges and metrics', () => {
        mountWithProviders(<MemoryRouter><Representatives /></MemoryRouter>, { router: false });
        cy.contains('نمایندگان').should('be.visible');
        assertCountText('علی رضایی', 1);
        assertCountText('مریم صادقی', 1);
        assertCountText('حسین کاظمی', 1);
        // selling = 1/0/1 → فعال + غیرفعال chips both present
        assertCountText('فعال', 2);
        assertCountText('غیرفعال', 1);
        // fully_verified chips
        assertCountText('تأییدشده', 2);
        // money cells (Persian digits, comma grouping)
        assertCountText('۶۲۰,۰۰۰', 1);
        assertCountText('۱۵۵,۰۰۰', 1);
        cy.wrap(null, { log: false, timeout: 5000 }).should(() => {
            expect(journal.countRest('GET', '/representatives')).to.equal(1);
        });
    });

    it('sell toggle: confirmation dialog names the action → confirm posts the admin-ajax gate', () => {
        mountWithProviders(<MemoryRouter><Representatives /></MemoryRouter>, { router: false });
        assertCountText('علی رضایی', 1);

        cy.get('button:contains("تغییر وضعیت فروش")').eq(0).click();

        cy.get('[role="dialog"]').within(() => {
            cy.contains('وضعیت فروش این نماینده تغییر می‌کند. ادامه می‌دهید؟').should('be.visible');
            cy.contains('button', 'تأیید').click();
        });

        cy.wrap(null, { log: false, timeout: 5000 }).should(() => {
            const ajax = journal.lastAjax();
            expect(ajax && ajax.body.action).to.equal('process_represetative_status');
            expect(ajax.body.nonce).to.equal(REP_ADMIN_NONCE);
            expect(ajax.body.data).to.equal('101');
        });
        // legacy snackbar message surfaces
        cy.contains('انجام شد').should('be.visible');
    });

    it('docs-approve toggle posts process_represetative_request_status after confirmation', () => {
        mountWithProviders(<MemoryRouter><Representatives /></MemoryRouter>, { router: false });
        assertCountText('علی رضایی', 1);

        cy.get('button:contains("تغییر وضعیت بازبینی مدارک")').eq(0).click();

        cy.get('[role="dialog"]').within(() => {
            cy.contains('وضعیت بازبینی مدارک تغییر می‌کند. ادامه می‌دهید؟').should('be.visible');
            cy.contains('button', 'تأیید').click();
        });

        cy.wrap(null, { log: false, timeout: 5000 }).should(() => {
            const ajax = journal.lastAjax();
            expect(ajax && ajax.body.action).to.equal('process_represetative_request_status');
            expect(ajax.body.data).to.equal('101');
        });
    });

    it('cancel in the confirmation dialog sends nothing', () => {
        mountWithProviders(<MemoryRouter><Representatives /></MemoryRouter>, { router: false });
        assertCountText('علی رضایی', 1);

        cy.get('button:contains("تغییر وضعیت فروش")').eq(0).click();
        cy.get('[role="dialog"]').contains('button', 'لغو').click();

        cy.get('[role="dialog"]').should('not.exist');
        cy.wrap(null, { log: false, timeout: 5000 }).should(() => {
            expect(journal.ajaxCount()).to.equal(0);
        });
    });

    it('401 on the list read surfaces the session guidance from the server message', () => {
        serverOverrides.failGet = {
            path: '/representatives',
            status: 401,
            body: { code: 'rest_cookie_invalid_nonce', message: 'Cookie nonce is invalid.' },
        };
        mountWithProviders(<MemoryRouter><Representatives /></MemoryRouter>, { router: false });
        // ErrorState's documented security contract: ANY 401 renders the
        // session-expired guidance, never the raw server message.
        cy.contains('نشست شما منقضی شده است').should('be.visible');
        cy.wrap(null, { log: false, timeout: 5000 }).should(() => {
            expect(journal.countRest('GET', '/representatives')).to.equal(1);
        });
    });
});

describe('Representative detail flow (msw integration)', () => {
    it('renders the detail contract: identity, confirmations badges and financial card', () => {
        // Route the userId through react-router's useParams
        mountWithProviders(
            <MemoryRouter initialEntries={['/representatives/101']}>
                <Routes>
                    <Route path="/representatives/:userId" element={<DetailProxy />} />
                </Routes>
            </MemoryRouter>,
            { router: false }
        );

        cy.contains(/جزئیات نماینده/).should('be.visible');
        cy.contains(/علی رضایی/).should('be.visible');
        // personal card
        cy.contains('ali.rezaei').should('be.visible');
        cy.contains('ali.rezaei@example.test').should('be.visible');
        // confirmations: approved → تأییدشده, submitted → در انتظار بررسی, verified → تأییدشده
        assertCountText('تأییدشده', 2);
        cy.contains('در انتظار بررسی').should('be.visible');
        // financial card (PHP-computed metrics — only rendered)
        assertCountText('۲۴', 1);           // completed_orders
        assertCountText('۶۲۰,۰۰۰', 1);      // commissions_total
        assertCountText('۴۶۵,۰۰۰', 1);      // withdraws_total
        assertCountText('۱۵۵,۰۰۰', 1);      // remain
        // orders deep link preserves the user_id contract
        cy.contains('a', 'مشاهده سفارش‌ها').should('have.attr', 'href', '/commissions/orders?user_id=101');
    });

    it('the settings panel writes the representative override layer through the defaults route (AUD-06)', () => {
        mountWithProviders(
            <MemoryRouter initialEntries={['/representatives/101']}>
                <Routes>
                    <Route path="/representatives/:userId" element={<DetailProxy />} />
                </Routes>
            </MemoryRouter>,
            { router: false }
        );

        cy.contains('h6', 'بازنویسی نماینده').should('be.visible');
        cy.contains('h6', 'بازنویسی نماینده')
            .parents('.MuiCard-root')
            .within(() => {
                // the stored override layer is loaded into the fields
                cy.get('input').eq(0).should('have.value', 'پیش‌فرض نماینده');
                cy.get('input').eq(0).clear().type('برچسب آزمایشی');
                cy.contains('button', 'ذخیره').click();
            });

        cy.wrap(null, { log: false, timeout: 5000 }).should(() => {
            const posted = journal.rest
                .filter(
                    (entry) =>
                        entry.method === 'POST' &&
                        entry.pathname.includes('/ecosystem/settings/representative-defaults')
                )
                .pop();
            expect(posted, 'the defaults route is called').to.not.equal(undefined);
            expect(posted.body.scope).to.equal('representatives');
            expect(posted.body.target_id).to.equal(101);
            expect(posted.body.values.label).to.equal('برچسب آزمایشی');
        });
        cy.contains('با موفقیت ذخیره شد').should('be.visible');
    });

    it('a foreign id (404 WP_Error) renders the error state, never a fabricated profile', () => {
        mountWithProviders(
            <MemoryRouter initialEntries={['/representatives/9999']}>
                <Routes>
                    <Route path="/representatives/:userId" element={<DetailProxy />} />
                </Routes>
            </MemoryRouter>,
            { router: false }
        );

        cy.contains('Representative not found.').should('be.visible');
        cy.contains('button', 'بستن').should('be.visible');
        cy.wrap(null, { log: false, timeout: 5000 }).should(() => {
            expect(journal.countRest('GET', '/representatives/9999')).to.equal(1);
        });
    });
});
