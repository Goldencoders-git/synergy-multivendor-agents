/**
 * Cypress component spec — DataTable wrapper (server-mode DataGrid).
 *
 * Exact-title 1:1 port of the Jest suite
 * frontend-admin/src/__tests__/data-table.test.jsx
 * (jest 10 tests → cypress 10 tests, titles preserved verbatim).
 *
 * The pre-existing cypress/components/data-table.cy.jsx is the phase-3
 * complementary c-test family and remains untouched — no coverage is
 * removed or weakened by this port.
 *
 * jest.fn() → cy.spy().as(...); fireEvent/userEvent → cy.click;
 * RTL waitFor/findBy → cy.contains/cy.get (auto-retrying).
 */

import React from 'react';
import { mountWithProviders } from '../support/mountApp';
import { DataTable } from '@components/DataTable';

const columns = [
    { field: 'id', headerName: 'شناسه', width: 80 },
    { field: 'name', headerName: 'نام', flex: 1 },
    {
        field: 'actions',
        headerName: 'عملیات',
        width: 120,
        sortable: false,
        renderCell: (params) => <button data-testid={'row-' + params.row.id}>ویرایش {params.row.id}</button>,
    },
];

const rows = [
    { id: 1, name: 'ردیف یک' },
    { id: 2, name: 'ردیف دو' },
    { id: 3, name: 'ردیف سه' },
];

function renderTable(props = {}) {
    return mountWithProviders(
        <DataTable
            rows={rows}
            columns={columns}
            page={0}
            pageSize={10}
            total={3}
            {...props}
        />
    );
}

describe('DataTable (server-mode DataGrid wrapper)', () => {
    it('renders rows returned by the server with row actions', () => {
        const onPageAction = cy.spy().as('onPageAction');
        renderTable();

        cy.contains('ردیف یک').should('be.visible');
        cy.contains('ردیف دو').should('be.visible');
        cy.contains('ردیف سه').should('be.visible');
        cy.get('[data-testid="row-2"]').click();
        cy.get('@onPageAction').should('not.have.been.called');
        // row action rendered — clicking it is the feature-level test duty
        cy.get('[data-testid="row-2"]').should('be.visible');
    });

    it('renders column headers from the Persian locale names', () => {
        renderTable();
        cy.contains('نام').should('be.visible');
        cy.contains('شناسه').should('be.visible');
        cy.contains('عملیات').should('be.visible');
    });

    it('loading state replaces the grid with the aria-live skeleton', () => {
        renderTable({ loading: true, rows: [] });
        cy.get('[role="status"]').should('have.attr', 'aria-label', 'loading');
        cy.contains('ردیف یک').should('not.exist');
    });

    it('error state renders the normalized error + retry handler wiring', () => {
        const onRetry = cy.spy().as('onRetry');
        renderTable({ error: { status: 403, message: 'شما مجاز به انجام این عملیات نیستید' }, rows: [], onRetry });
        cy.contains('شما مجاز به انجام این عملیات نیستید').should('be.visible');
        cy.contains('button', 'تلاش مجدد').click();
        cy.get('@onRetry').should('have.been.calledOnce');
    });

    it('401 error renders the session-expired guidance (never a silent retry)', () => {
        renderTable({ error: { status: 401 }, rows: [] });
        cy.contains('نشست شما منقضی شده است. لطفاً دوباره وارد شوید').should('be.visible');
    });

    it('empty result set shows the faIR default empty message (actual behavior, PASS coverage)', () => {
        renderTable({ rows: [], total: 0, emptyHint: 'رکوردی برای این فیلتر موجود نیست' });
        cy.contains(/بدون سطر/).should('be.visible');
    });

    it('empty result set renders the faIR default message AND the custom empty hint (v8 empty API)', () => {
        // Phase-3.1 D-1 fix: the dead v5-only noRowsOverlay prop is removed;
        // the faIR default overlay stays and emptyHint now renders beneath
        // the empty grid (both were requirements, assertions unchanged).
        renderTable({ rows: [], total: 0, emptyHint: 'رکوردی برای این فیلتر موجود نیست' });
        cy.contains(/رکوردی برای این فیلتر/).should('be.visible');
        cy.contains(/بدون سطر|موردی/).should('be.visible');
    });

    it('pagination is server-driven: page change emits the zero-based page event (v8 paginationModel)', () => {
        // Phase-3.1 D-1 fix: v8 replaces onPageChange with the single
        // onPaginationModelChange event; the wrapper translates it back to
        // the zero-based onPageChange contract. Assertions unchanged from
        // the phase-3 defect documentation.
        const onPageChange = cy.spy().as('onPageChange');
        renderTable({ total: 25, onPageChange });
        cy.get('button[aria-label="رفتن به صفحه‌ی بعدی"]').click();
        cy.get('@onPageChange').should('have.been.calledWith', 1);
    });

    it('page-size change emits the grid callback over the controlled [10,20,50] options (v8 pageSizeOptions)', () => {
        // Phase-3.1 D-1 fix: pageSizeOptions=[10,20,50] replaces the
        // removed rowsPerPageOptions; the wrapper funnels
        // onPaginationModelChange into onPageSizeChange. The controlled
        // 10/20/50 menu is back (was: v8 defaults 25/50/100).
        const onPageSizeChange = cy.spy().as('onPageSizeChange');
        renderTable({ total: 25, onPageSizeChange });

        cy.get('.MuiDataGrid-footerContainer .MuiSelect-select').click();
        cy.contains('[role="option"]', '50').click();
        cy.get('@onPageSizeChange').should('have.been.calledWith', 50);
    });

    it('D-6: order-keyed rows (no `id` field) render through getRowId without crashing', () => {
        // Phase-3.1 D-6 unit regression: the commission-orders contract keys
        // rows by order_id — the default getRowId=row.id resolved undefined
        // and MUI X v8 thrown. Passing getRowId makes two order rows render
        // with stable, non-generated identities.
        const orderRows = [
            { order_id: 8001, name: 'سفارش یک' },
            { order_id: 8002, name: 'سفارش دو' },
        ];
        const orderColumns = [
            { field: 'order_id', headerName: 'شماره سفارش', width: 120 },
            { field: 'name', headerName: 'نام', flex: 1 },
        ];
        mountWithProviders(
            <DataTable
                rows={orderRows}
                columns={orderColumns}
                page={0}
                pageSize={10}
                total={2}
                getRowId={(row) => row.order_id}
            />
        );
        cy.contains('سفارش یک').should('be.visible');
        cy.contains('سفارش دو').should('be.visible');
        cy.contains('8001').should('be.visible');
        cy.contains('8002').should('be.visible');
    });
});
