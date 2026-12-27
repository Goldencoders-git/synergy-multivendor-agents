/**
 * Component spec — audit projection and the verification/eligibility parity
 * additions.
 *
 * Everything runs against the real module graph with cy.intercept stubs, so
 * no request leaves the browser and no financial operation can occur.
 */

import React from 'react';

import { mountWithProviders, REST_ROOT } from '../support/mountApp';
import { createStore } from '@app/store';
import { smaAdminApi } from '@api/rtk/smaAdminApi';
import { Audit } from '@features/Audit';
import { Verifications } from '@features/Verifications';

function auditRow(overrides = {}) {
    return {
        id: 12,
        principal_id: 3,
        actor_id: 181,
        actor_name: 'SMA E2E',
        action: 'principal.admin.granted',
        detail: { user_id: 42, reason: 'operator approved' },
        created_at: '2026-12-06 16:52:16',
        ...overrides,
    };
}

describe('administration audit trail', () => {
    it('renders the server rows and states the coverage limits', () => {
        cy.intercept('GET', REST_ROOT + '/ecosystem/audit*', {
            items: [auditRow()],
            total: 1,
            page: 1,
            per_page: 25,
            total_pages: 1,
            store: 'available',
            actions: ['principal.admin.granted', 'principal.created'],
            coverage: { principal_access: true, settlement: false },
        }).as('audit');

        mountWithProviders(<Audit />);
        cy.wait('@audit');

        cy.contains('گزارش رویدادهای مدیریتی').should('exist');
        cy.contains('principal.admin.granted').should('exist');
        cy.contains('SMA E2E').should('exist');
        // the read-only promise is visible and no mutation control is offered
        cy.contains('این صفحه فقط‌خواندنی است').should('exist');
        cy.get('button').contains('حذف').should('not.exist');
    });

    it('shows an explicit empty message instead of pretending there is data', () => {
        cy.intercept('GET', REST_ROOT + '/ecosystem/audit*', {
            items: [],
            total: 0,
            page: 1,
            per_page: 25,
            total_pages: 0,
            store: 'available',
            actions: [],
            coverage: { principal_access: true, settlement: false },
        }).as('auditEmpty');

        mountWithProviders(<Audit />);
        cy.wait('@auditEmpty');
        cy.contains('هیچ رویدادی با این فیلترها یافت نشد').should('exist');
    });

    it('sends the selected action filter to the server', () => {
        cy.intercept('GET', REST_ROOT + '/ecosystem/audit*', {
            items: [],
            total: 0,
            page: 1,
            per_page: 25,
            total_pages: 0,
            store: 'available',
            actions: ['principal.created'],
            coverage: {},
        }).as('auditFilter');

        mountWithProviders(<Audit />);
        cy.wait('@auditFilter');

        cy.get('[role="combobox"]').first().click();
        cy.get('li[role="option"]').contains('principal.created').click();

        cy.wait('@auditFilter').its('request.url').should('include', 'action=principal.created');
    });
});

describe('verification parity', () => {
    it('requests the not-submitted view on the server and shows only bare rows', () => {
        cy.intercept('GET', REST_ROOT + '/representatives*', (req) => {
            req.reply({
                items: [
                    {
                        id: 21,
                        display_name: 'No Docs',
                        user_login: 'no_docs',
                        personal_verify_status: '',
                        address_verify_status: '',
                    },
                    {
                        id: 22,
                        display_name: 'Has Docs',
                        user_login: 'has_docs',
                        personal_verify_status: 'submitted',
                        address_verify_status: '',
                    },
                ],
                total: 2,
                page: 1,
                per_page: 10,
            });
        }).as('reps');

        mountWithProviders(<Verifications />);
        cy.wait('@reps');

        // second select on the screen is the status filter
        cy.get('[role="combobox"]').eq(1).click();
        cy.get('li[role="option"]').contains('ارسال نشده').click();

        cy.wait('@reps').its('request.url').should('include', 'verification=unsubmitted');
        cy.contains('No Docs').should('exist');
        cy.contains('Has Docs').should('not.exist');
    });

    it('searches on the server instead of filtering one page', () => {
        cy.intercept('GET', REST_ROOT + '/representatives*', {
            items: [],
            total: 0,
            page: 1,
            per_page: 10,
        }).as('reps');

        mountWithProviders(<Verifications />);
        cy.wait('@reps');

        cy.get('input[type="text"]').first().type('ali');
        cy.wait('@reps').its('request.url').should('include', 'search=ali');
    });
});

describe('settlement eligibility contract', () => {
    it('calls the read-only eligibility route and never a lifecycle action', () => {
        cy.intercept('GET', '**/wp-json/sma-commercial/v1/settlement/eligibility*', {
            eligible: true,
            obligation: 77,
            currency: 'IRR',
        }).as('eligibility');

        cy.intercept('POST', '**/wp-json/sma-commercial/v1/settlement/batches/**', {
            ok: true,
        }).as('forbiddenWrite');

        const store = createStore();
        store.dispatch(smaAdminApi.endpoints.fetchSettlementEligibility.initiate({
            obligation: 77,
            currency: 'IRR',
        }));

        cy.wait('@eligibility').its('request.url').should('include', 'obligation=77');
        cy.get('@forbiddenWrite.all').should('have.length', 0);
    });
});
