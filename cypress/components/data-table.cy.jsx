/**
 * Component c-test — DataTable wrapper (phase-3.1 D-1/D-6 fix family).
 * The grid is the single server-paging enforcement point of the app:
 * faIR locale + RTL, server-mode pagination events, empty/error states,
 * and the getRowId order-key identity. Same contracts as the jest suite,
 * through the approved Cypress standard.
 */

import React from 'react';
import { mountWithProviders } from '../support/mountApp';
import { DataTable } from '@components/DataTable';

const columns = [
    { field: 'id', headerName: 'شناسه', width: 80 },
    { field: 'name', headerName: 'نام', flex: 1 },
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

describe('components/DataTable (cypress component)', () => {
    it('renders server rows with the Persian column headers', () => {
        renderTable();
        cy.contains('ردیف یک').should('be.visible');
        cy.contains('ردیف دو').should('be.visible');
        cy.contains('ردیف سه').should('be.visible');
        cy.contains('نام').should('be.visible');
        cy.contains('شناسه').should('be.visible');
    });

    it('advances server pagination: page change emits the zero-based event (v8 paginationModel, D-1)', () => {
        const pageSpy = cy.spy().as('onPageChange');
        renderTable({ total: 25, onPageChange: pageSpy });
        cy.get('button[aria-label="رفتن به صفحه‌ی بعدی"]').click();
        cy.get('@onPageChange').should('have.been.calledWith', 1);
    });

    it('exposes the controlled pageSizeOptions [10,20,50] and emits the size callback (D-1)', () => {
        const sizeSpy = cy.spy().as('onPageSizeChange');
        renderTable({ total: 25, onPageSizeChange: sizeSpy });
        cy.get('.MuiDataGrid-footerContainer .MuiSelect-select').click();
        cy.contains('[role="option"]', '50').click();
        cy.get('@onPageSizeChange').should('have.been.calledWith', 50);
    });

    it('shows BOTH the faIR default empty overlay AND the custom hint (v8 empty API, D-1)', () => {
        renderTable({ rows: [], total: 0, emptyHint: 'رکوردی برای این فیلتر موجود نیست' });
        cy.contains(/بدون سطر/).should('be.visible');
        cy.contains(/رکوردی برای این فیلتر/).should('be.visible');
    });

    it('401 renders session-expired guidance; retry wiring stays silent (never auto-retry)', () => {
        const retrySpy = cy.spy().as('onRetry');
        renderTable({ rows: [], total: 0, error: { status: 401, message: 'نشست شما منقضی شده است. لطفاً دوباره وارد شوید' }, onRetry: retrySpy });
        cy.contains('نشست شما منقضی شده است').should('be.visible');
        cy.contains('button', 'تلاش مجدد').click();
        cy.get('@onRetry').should('have.been.calledOnce');
    });

    it('D-6: order-keyed rows (no id field) render through getRowId — nothing generated', () => {
        const orderRows = [
            { order_id: 8001, name: 'سفارش یک' },
            { order_id: 8002, name: 'سفارش دو' },
        ];
        mountWithProviders(
            <DataTable
                rows={orderRows}
                columns={[
                    { field: 'order_id', headerName: 'شماره سفارش', width: 120 },
                    { field: 'name', headerName: 'نام', flex: 1 },
                ]}
                page={0}
                pageSize={10}
                total={2}
                getRowId={(row) => row.order_id}
            />
        );
        cy.contains('سفارش یک').should('be.visible');
        cy.contains('سفارش دو').should('be.visible');
        cy.contains('8001').should('exist');
        cy.contains('8002').should('exist');
    });
});
