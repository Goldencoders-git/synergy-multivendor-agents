/**
 * Component tests — notification bulk campaigns (Phase 9; P9-BULK).
 *
 * The REAL NotificationBulk screen runs inside the REAL PrincipalProvider.
 * Proves the server-owned targeting contract: preview/create/execute post the
 * approved definition shape only, execution stays disabled until a real draft
 * campaign id exists, group/user targeting maps exactly, invalid previews are
 * shown as invalid (never a fabricated target count), and server failures
 * surface their message.
 */

import React from 'react';

import { NotificationBulk } from '@features/NotificationBulk';
import { PrincipalProvider } from '@app/PrincipalContext';
import { mountWithProviders, REST_ROOT } from '../support/mountApp';
import fa from '../../frontend-admin/src/i18n/fa.json';

const PRINCIPAL = {
    key: 'single_vendor:site:1',
    label: 'Store One',
    mode: 'single',
    provider: null,
    status: 'active',
};

const CONFIG = {
    importance: [{ level_key: 'normal', label_en: 'Normal', label_fa: 'عادی', rank: 0, active: 1 }],
    impact: [{ level_key: 'medium', label_en: 'Medium', label_fa: 'متوسط', rank: 1, active: 1 }],
    categories: [
        { category_key: 'orders', label_en: 'Orders', label_fa: 'سفارش‌ها', group_availability: [] },
        { category_key: 'payments', label_en: 'Payments', label_fa: 'پرداخت‌ها', group_availability: [] },
    ],
    templates: [],
    retention: [],
    matrix: [],
    preferences: { admin: [], user: [] },
    channels: { in_app: { enabled: true }, email: { enabled: true }, retry: { max_attempts: 3, interval_seconds: 300 } },
    access: { denied_categories: [] },
};

function pathRe(path) {
    return new RegExp('^' + path + '(?:[?].*)?$');
}

function stubPrincipals(items) {
    return cy
        .intercept('GET', pathRe(REST_ROOT + '/principals'), {
            statusCode: 200,
            body: { items, claimable: [] },
        })
        .as('principals');
}

function stubConfig() {
    return cy
        .intercept('GET', pathRe(REST_ROOT + '/notifications/config'), {
            statusCode: 200,
            body: CONFIG,
        })
        .as('config');
}

function mountScreen() {
    return mountWithProviders(
        <PrincipalProvider>
            <NotificationBulk />
        </PrincipalProvider>,
        { route: '/notifications/bulk' }
    );
}

function fillCopy() {
    cy.contains('label', fa.app.notifications.titleEn)
        .closest('.MuiFormControl-root')
        .find('input')
        .type('Maintenance window');
    // MUI renders the notched-outline legend with the same label text, so the
    // English message textarea is addressed positionally (only two exist).
    cy.get('textarea').first().type('Service will pause tonight.');
}

describe('admin — notification bulk campaigns', () => {
    it('refuses to render a context and posts nothing without an association', () => {
        stubPrincipals([]);
        cy.intercept('POST', pathRe(REST_ROOT + '/notifications/bulk/preview'), {
            statusCode: 200,
            body: { ok: true, target_count: 5 },
        }).as('preview');

        mountScreen();

        cy.wait('@principals');
        cy.contains(fa.app.notifications.selectPrincipal).should('be.visible');
        cy.get('@preview.all').should('have.length', 0);
    });

    it('previews server-resolved targets and renders the approved localized content', () => {
        stubPrincipals([PRINCIPAL]);
        cy.intercept('POST', REST_ROOT + '/principals/context', {
            statusCode: 200,
            body: { principal: PRINCIPAL },
        }).as('validate');
        stubConfig();
        cy.intercept('POST', pathRe(REST_ROOT + '/notifications/bulk/preview'), (req) => {
            expect(req.query.principal).to.eq(PRINCIPAL.key);
            expect(req.body.definition.category_key).to.eq('orders');
            expect(req.body.definition.target_type).to.eq('all');
            expect(req.body.definition).not.to.have.property('user_ids');
            req.reply({
                statusCode: 200,
                body: {
                    ok: true,
                    target_count: 4,
                    content: { en: { title: 'Maintenance', message: 'Tonight' } },
                },
            });
        }).as('preview');

        mountScreen();
        cy.wait('@config');
        fillCopy();

        cy.contains('button', fa.app.notifications.preview).click();
        cy.wait('@preview');

        cy.contains(fa.app.notifications.targetCount.replace('{{count}}', '4')).should('be.visible');
        cy.contains('Maintenance — Tonight').should('be.visible');
        // execution is still impossible: no draft campaign id exists yet
        cy.contains('button', fa.app.notifications.execute).should('be.disabled');
    });

    it('reports an invalid definition from the server instead of a target count', () => {
        stubPrincipals([PRINCIPAL]);
        cy.intercept('POST', REST_ROOT + '/principals/context', {
            statusCode: 200,
            body: { principal: PRINCIPAL },
        }).as('validate');
        stubConfig();
        cy.intercept('POST', pathRe(REST_ROOT + '/notifications/bulk/preview'), {
            statusCode: 200,
            body: { ok: false, target_count: 0, reason: 'no_targets' },
        }).as('preview');

        mountScreen();
        cy.wait('@config');

        cy.contains('button', fa.app.notifications.preview).click();
        cy.wait('@preview');

        cy.contains(fa.app.notifications.bulkInvalid).should('be.visible');
        cy.contains(fa.app.notifications.targetCount.replace('{{count}}', '0')).should('be.visible');
        cy.contains('button', fa.app.notifications.execute).should('be.disabled');
    });

    it('draft → execute runs the real two-step campaign contract', () => {
        stubPrincipals([PRINCIPAL]);
        cy.intercept('POST', REST_ROOT + '/principals/context', {
            statusCode: 200,
            body: { principal: PRINCIPAL },
        }).as('validate');
        stubConfig();
        cy.intercept('POST', pathRe(REST_ROOT + '/notifications/bulk/preview'), {
            statusCode: 200,
            body: { ok: true, target_count: 2, content: { en: { title: 'A', message: 'B' } } },
        }).as('preview');
        cy.intercept('POST', pathRe(REST_ROOT + '/notifications/bulk'), (req) => {
            expect(req.query.principal).to.eq(PRINCIPAL.key);
            expect(req.body.definition.title_en).to.eq('Campaign one');
            req.reply({ statusCode: 200, body: { ok: true, campaign_id: 42, campaign_key: 'k42' } });
        }).as('create');
        cy.intercept('POST', pathRe(REST_ROOT + '/notifications/bulk/42/execute'), (req) => {
            expect(req.query.principal).to.eq(PRINCIPAL.key);
            req.reply({ statusCode: 200, body: { ok: true, status: 'completed', created: 2 } });
        }).as('execute');

        mountScreen();
        cy.wait('@config');

        cy.contains('label', fa.app.notifications.titleEn)
            .closest('.MuiFormControl-root')
            .find('input')
            .type('Campaign one');

        cy.contains('button', fa.app.notifications.execute).should('be.disabled');
        cy.contains('button', fa.app.notifications.createDraft).click();
        cy.wait('@create');

        cy.contains(fa.app.notifications.campaignId.replace('{{id}}', '42')).should('be.visible');
        cy.contains('button', fa.app.notifications.execute).should('not.be.disabled').click();
        cy.wait('@execute');

        cy.contains(fa.app.notifications.executionResult).should('be.visible');
        cy.contains('completed').should('be.visible');
        cy.contains(fa.app.notifications.bulkExecuted).should('be.visible');
    });

    it('maps group targeting and user-id targeting to the approved payload only', () => {
        stubPrincipals([PRINCIPAL]);
        cy.intercept('POST', REST_ROOT + '/principals/context', {
            statusCode: 200,
            body: { principal: PRINCIPAL },
        }).as('validate');
        stubConfig();
        const definitions = [];
        cy.intercept('POST', pathRe(REST_ROOT + '/notifications/bulk/preview'), (req) => {
            definitions.push(req.body.definition);
            req.reply({ statusCode: 200, body: { ok: true, target_count: 1, content: { en: { title: 'A', message: 'B' } } } });
        }).as('preview');

        mountScreen();
        cy.wait('@config');

        // groups: choose the two approved audiences
        cy.contains('label', fa.app.notifications.targetType)
            .closest('.MuiFormControl-root')
            .find('.MuiSelect-select')
            .click();
        cy.contains('[role="option"]', fa.app.notifications.targetGroups).click();
        cy.contains('label', 'vendor').find('input').check();
        cy.contains('label', 'representative').find('input').check();
        cy.contains('button', fa.app.notifications.preview).click();
        cy.wait('@preview');

        // users: free text is parsed, invalid entries are dropped
        cy.contains('label', fa.app.notifications.targetType)
            .closest('.MuiFormControl-root')
            .find('.MuiSelect-select')
            .click();
        cy.contains('[role="option"]', fa.app.notifications.targetUsers).click();
        cy.contains('label', fa.app.notifications.userIds)
            .closest('.MuiFormControl-root')
            .find('input')
            .type('12, 0, abc, 34');
        cy.contains('button', fa.app.notifications.preview).click();
        cy.wait('@preview');

        cy.then(() => {
            expect(definitions).to.have.length(2);
            expect(definitions[0].target_type).to.eq('groups');
            expect(definitions[0].audiences).to.deep.eq(['vendor', 'representative']);
            expect(definitions[0]).not.to.have.property('user_ids');
            expect(definitions[1].target_type).to.eq('users');
            expect(definitions[1].user_ids).to.deep.eq([12, 34]);
            expect(definitions[1]).not.to.have.property('audiences');
        });
    });

    it('surfaces a rejected preview without inventing a target count', () => {
        stubPrincipals([PRINCIPAL]);
        cy.intercept('POST', REST_ROOT + '/principals/context', {
            statusCode: 200,
            body: { principal: PRINCIPAL },
        }).as('validate');
        stubConfig();
        cy.intercept('POST', pathRe(REST_ROOT + '/notifications/bulk/preview'), {
            statusCode: 403,
            body: { code: 'sma_notification_forbidden', message: 'Principal is not authorized for this category.' },
        }).as('preview');

        mountScreen();
        cy.wait('@config');

        cy.contains('button', fa.app.notifications.preview).click();
        cy.wait('@preview');

        cy.contains('Principal is not authorized for this category.').should('be.visible');
        cy.contains(fa.app.notifications.targetCount.replace('{{count}}', '0')).should('not.exist');
    });
});
