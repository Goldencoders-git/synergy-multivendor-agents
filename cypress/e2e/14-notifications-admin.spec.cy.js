/**
 * Cypress E2E — Phase 9 central notification administration, executed against
 * the LIVE WordPress/MySQL instance (not a mock).
 *
 * Exercises the real `sma-admin/v1` notification routes through the React
 * screens: list + server pagination, filters, detail (recipients/deliveries),
 * configuration snapshot, bulk preview → draft → execute, analytics + CSV
 * export + tamper-evident audit verification, and persisted localization.
 *
 * Every UI string is read from the shipped fa.json so the spec never guesses
 * a translation; data assertions are made against the real API responses.
 */

import { itE2e } from '../support/e2e-gate';
import fa from '../../frontend-admin/src/i18n/fa.json';

const PRINCIPAL = 'single_vendor:site:1';

/** Reads the WP REST nonce + root injected by AdminAppAssets. */
function apiContext(win) {
    const config = win.smaAdminApp || {};
    const root = String(config.restRoot || '/wp-json/sma-admin/v1').replace(/\/$/, '');
    return { root, nonce: String(config.wpRestNonce || '') };
}

/** Authenticated GET against the real sma-admin namespace. */
function apiGet(win, path, qs = {}) {
    const { root, nonce } = apiContext(win);
    return cy.request({
        method: 'GET',
        url: root + path,
        qs,
        headers: { 'X-WP-Nonce': nonce },
    });
}

/** Resolves a filter select by its visible label (index order is layout-dependent). */
function filterSelect(label) {
    return cy.contains('label', label)
        .closest('.MuiFormControl-root')
        .find('[role="combobox"]');
}

/**
 * MUI X virtualizes columns: the right-most actions column is not in the DOM
 * until the grid is scrolled to it. Scroll the virtual scroller before any
 * assertion that needs the row action.
 */
function scrollGridToActions() {
    cy.get('[role="grid"]').should('contain.text', fa.app.common.view);
}

describe('notification administration — live WordPress (Cypress E2E)', () => {
    /* The administration language comes from WordPress only (OD-L11); no
     * localStorage override exists, so nothing is pinned here. */
    before(() => {
        cy.session('admin', () => cy.wpAdminLogin());
    });

    beforeEach(() => {
        /* MUI X virtualizes columns: the actions column is only rendered when
         * the grid is wide enough to show it. A wide viewport keeps every
         * column in the DOM (the app itself scrolls horizontally). */
        cy.viewport(1920, 1080);
        cy.session('admin', () => cy.wpAdminLogin());
    });

    itE2e('the durable notification list loads, renders a real row and paginates on the server', () => {
        cy.intercept('GET', '**/wp-json/sma-admin/v1/notifications?*').as('listRead');
        cy.visitAdminApp('#/notifications');
        cy.wait('@listRead').its('response.statusCode').should('eq', 200);

        cy.get('#sma-admin-root').should('contain.text', fa.app.notifications.title);
        cy.get('[role="grid"]').should('exist');
        cy.get('[role="grid"]').should('contain.text', fa.app.notifications.titleColumn);
        scrollGridToActions();

        cy.window().then((win) => {
            apiGet(win, '/notifications', { principal: PRINCIPAL, page: 1, per_page: 10 }).then((res) => {
                expect(res.status).to.eq(200);
                expect(res.body.total, 'durable notifications exist').to.be.greaterThan(0);
                expect(res.body.items.length).to.be.greaterThan(0);
                expect(res.body.per_page).to.eq(10);
            });
            apiGet(win, '/notifications', { principal: PRINCIPAL, page: 2, per_page: 1 }).then((res) => {
                expect(res.status).to.eq(200);
                expect(res.body.page).to.eq(2);
                expect(res.body.per_page).to.eq(1);
                expect(res.body.items.length).to.be.at.most(1);
            });
        });
    });

    itE2e('filters are applied server-side (category, search, status) and the empty state is explicit', () => {
        cy.intercept('GET', '**/wp-json/sma-admin/v1/notifications?*').as('listRead');
        cy.visitAdminApp('#/notifications');
        cy.wait('@listRead').its('response.statusCode').should('eq', 200);

        cy.window().then((win) => {
            apiGet(win, '/notifications', {
                principal: PRINCIPAL,
                page: 1,
                per_page: 10,
                category_key: 'system_operations',
            }).then((res) => {
                expect(res.status).to.eq(200);
                expect(res.body.total, 'seeded system_operations notification is filterable').to.be.greaterThan(0);
                res.body.items.forEach((row) => expect(row.category_key).to.eq('system_operations'));
            });

            apiGet(win, '/notifications', { principal: PRINCIPAL, page: 1, per_page: 10, search: 'SMA E2E' }).then((res) => {
                expect(res.status).to.eq(200);
                expect(res.body.total, 'search matches the seeded English title').to.be.greaterThan(0);
            });

            apiGet(win, '/notifications', { principal: PRINCIPAL, page: 1, per_page: 10, status: 'archived' }).then((res) => {
                expect(res.status).to.eq(200);
                expect(res.body.total, 'no notification has been archived').to.eq(0);
            });
        });

        // Selecting the archived status in the UI re-reads with status=archived
        // and shows the explicit empty hint (never a fabricated row).
        cy.intercept('GET', '**/wp-json/sma-admin/v1/notifications?*status=archived*').as('archivedRead');
        filterSelect(fa.app.notifications.status).click();
        cy.get('[role="option"]').contains(fa.app.notifications.status_archived).click();
        cy.wait('@archivedRead').its('response.statusCode').should('eq', 200);
        cy.get('#sma-admin-root').should('contain.text', fa.app.notifications.empty);
    });

    itE2e('a row opens the detail dialog with authoritative recipients and channel deliveries', () => {
        cy.visitAdminApp('#/notifications');
        cy.get('[role="grid"]').should('exist');

        cy.window()
            .then((win) =>
                apiGet(win, '/notifications', { principal: PRINCIPAL, page: 1, per_page: 10 })
            )
            .then((res) => {
                expect(res.status).to.eq(200);
                const first = res.body.items[0];
                expect(first, 'a notification row exists').to.be.an('object');

                cy.intercept('GET', '**/wp-json/sma-admin/v1/notifications/' + first.id + '*').as('detailRead');
                scrollGridToActions();
                cy.contains('[role="grid"] button', fa.app.common.view).first().click();
                cy.wait('@detailRead').its('response.statusCode').should('eq', 200);

                cy.get('[role="dialog"]').should('be.visible');
                cy.get('[role="dialog"]').should('contain.text', fa.app.notifications.recipients);
                cy.get('[role="dialog"]').should('contain.text', fa.app.notifications.deliveries);
                cy.get('[role="dialog"]').should('contain.text', '181');
                cy.get('[role="dialog"]').should('contain.text', 'in_app');
            });
    });

    itE2e('notification configuration exposes the approved classification, categories, retention and channels', () => {
        cy.intercept('GET', '**/wp-json/sma-admin/v1/notifications/config*').as('configRead');
        cy.visitAdminApp('#/notifications/settings');
        cy.wait('@configRead').its('response.statusCode').should('eq', 200);

        cy.get('#sma-admin-root').should('contain.text', fa.app.notifications.settingsTitle);
        cy.get('#sma-admin-root').should('contain.text', fa.app.notifications.classification);
        cy.get('#sma-admin-root').should('contain.text', fa.app.notifications.categories);
        cy.get('#sma-admin-root').should('contain.text', fa.app.notifications.retention);
        cy.get('#sma-admin-root').should('contain.text', fa.app.notifications.channels);
        cy.get('#sma-admin-root').should('contain.text', fa.app.notifications.templates);
        cy.get('#sma-admin-root').should('contain.text', fa.app.notifications.preferencesTitle);

        cy.window().then((win) => {
            apiGet(win, '/notifications/config', { principal: PRINCIPAL }).then((res) => {
                expect(res.status).to.eq(200);
                expect(res.body.categories).to.have.length(7);
                expect(res.body.importance).to.have.length(3);
                expect(res.body.impact).to.have.length(4);
                expect(res.body.retention).to.have.length(5);
                expect(res.body.templates).to.have.length(6);
                expect(res.body.channels.in_app.enabled).to.eq(true);
                expect(res.body.channels.email.enabled).to.eq(true);
            });
        });
    });

    itE2e('bulk preview resolves real targets server-side and reports the approved content', () => {
        cy.intercept('GET', '**/wp-json/sma-admin/v1/notifications/config*').as('configRead');
        cy.intercept('POST', '**/wp-json/sma-admin/v1/notifications/bulk/preview?*').as('previewWrite');
        cy.visitAdminApp('#/notifications/bulk');
        cy.wait('@configRead').its('response.statusCode').should('eq', 200);

        cy.contains('label', fa.app.notifications.titleEn)
            .closest('.MuiFormControl-root')
            .find('input')
            .filter(':visible')
            .first()
            .clear()
            .type('E2E bulk preview');
        cy.contains('label', fa.app.notifications.messageEn)
            .closest('.MuiFormControl-root')
            .find('textarea')
            .filter(':visible')
            .first()
            .clear()
            .type('Previewed against the live engine.');

        cy.contains('label', fa.app.notifications.targetType)
            .closest('.MuiFormControl-root')
            .find('[role="combobox"]')
            .click();
        cy.get('[role="option"]').contains(fa.app.notifications.targetUsers).click();
        cy.contains('label', fa.app.notifications.userIds)
            .closest('.MuiFormControl-root')
            .find('input')
            .clear()
            .type('181');

        cy.contains('button', fa.app.notifications.preview).click();
        cy.wait('@previewWrite').then((interception) => {
            expect(interception.response.statusCode).to.eq(200);
            expect(interception.request.body.definition.target_type).to.eq('users');
            expect(interception.request.body.definition.user_ids).to.deep.eq([181]);
            expect(interception.response.body.ok).to.eq(true);
            expect(interception.response.body.target_count).to.eq(1);
            expect(interception.response.body.channels).to.include('in_app');
        });
        cy.get('#sma-admin-root').should('contain.text', 'E2E bulk preview');
    });

    itE2e('bulk draft then execute creates a durable notification through the real pipeline', () => {
        cy.intercept('GET', '**/wp-json/sma-admin/v1/notifications/config*').as('configRead');
        cy.intercept('POST', '**/wp-json/sma-admin/v1/notifications/bulk/preview?*').as('previewWrite');
        cy.intercept('POST', '**/wp-json/sma-admin/v1/notifications/bulk?*').as('createWrite');
        cy.intercept('POST', '**/wp-json/sma-admin/v1/notifications/bulk/*/execute*').as('executeWrite');
        cy.visitAdminApp('#/notifications/bulk');
        cy.wait('@configRead').its('response.statusCode').should('eq', 200);

        cy.contains('label', fa.app.notifications.titleEn)
            .closest('.MuiFormControl-root')
            .find('input')
            .filter(':visible')
            .first()
            .clear()
            .type('E2E bulk execution');
        cy.contains('label', fa.app.notifications.messageEn)
            .closest('.MuiFormControl-root')
            .find('textarea')
            .filter(':visible')
            .first()
            .clear()
            .type('Executed against the live durable pipeline.');
        cy.contains('label', fa.app.notifications.targetType)
            .closest('.MuiFormControl-root')
            .find('[role="combobox"]')
            .click();
        cy.get('[role="option"]').contains(fa.app.notifications.targetUsers).click();
        cy.contains('label', fa.app.notifications.userIds)
            .closest('.MuiFormControl-root')
            .find('input')
            .clear()
            .type('181');

        cy.contains('button', fa.app.notifications.createDraft).click();
        cy.wait('@createWrite').then((interception) => {
            expect(interception.response.statusCode).to.eq(200);
            expect(interception.response.body.campaign_id).to.be.greaterThan(0);
            expect(interception.response.body.status).to.eq('draft');
            const label = String(fa.app.notifications.campaignId).replace('{{id}}', String(interception.response.body.campaign_id));
            cy.get('#sma-admin-root').should('contain.text', label);
        });

        cy.contains('button', fa.app.notifications.execute).click();
        cy.wait('@executeWrite').then((interception) => {
            expect(interception.response.statusCode).to.eq(200);
            expect(interception.response.body.status).to.eq('completed');
            expect(interception.response.body.results.accepted).to.be.greaterThan(0);
        });
        cy.get('#sma-admin-root').should('contain.text', 'completed');
    });

    itE2e('analytics, CSV export and audit-chain verification run against the live store', () => {
        cy.intercept('GET', '**/wp-json/sma-admin/v1/notifications/analytics?*').as('analyticsRead');
        cy.intercept('GET', '**/wp-json/sma-admin/v1/notifications/audit?*').as('auditRead');
        cy.intercept('GET', '**/wp-json/sma-admin/v1/notifications/audit/verify*').as('verifyRead');
        cy.visitAdminApp('#/notifications/analytics');
        cy.wait('@analyticsRead').its('response.statusCode').should('eq', 200);
        cy.wait('@auditRead').its('response.statusCode').should('eq', 200);
        cy.wait('@verifyRead').then((interception) => {
            expect(interception.response.statusCode).to.eq(200);
            expect(interception.response.body.ok).to.eq(true);
        });

        cy.get('#sma-admin-root').should('contain.text', fa.app.notifications.analyticsTitle);
        cy.get('#sma-admin-root').should('contain.text', fa.app.notifications.generated);
        cy.get('#sma-admin-root').should('contain.text', fa.app.notifications.auditTitle);
        cy.get('#sma-admin-root').should('contain.text', fa.app.notifications.auditVerified);

        cy.intercept('GET', '**/wp-json/sma-admin/v1/notifications/analytics/export*').as('exportRead');
        cy.contains('button', fa.app.notifications.exportCsv).click();
        cy.wait('@exportRead').then((interception) => {
            expect(interception.response.statusCode).to.eq(200);
            expect(interception.response.body.format).to.eq('csv');
            expect(interception.response.body.filename).to.match(/^notifications-\d+-\d{8}-\d{6}\.csv$/);
            expect(interception.response.body.content).to.be.a('string');
            expect(interception.response.body.content.length).to.be.greaterThan(0);
        });
    });

    itE2e('the WordPress administration language is the only language source', () => {
        cy.visitAdminApp('#/notifications');
        cy.get('#sma-admin-root').should('contain.text', fa.app.notifications.title);
        cy.document().its('documentElement').should('have.attr', 'dir', 'rtl');

        // OD-L11: there is no in-app language override. A stale localStorage
        // entry must NOT change the language; the WordPress locale wins.
        cy.window().then((win) => win.localStorage.setItem('smaAdminLanguage', 'en'));
        cy.reload();
        cy.get('#sma-admin-root').should('contain.text', fa.app.notifications.title);
        cy.get('#sma-admin-root').should('not.contain.text', 'Notification Settings');
        cy.document().its('documentElement').should('have.attr', 'dir', 'rtl');

        cy.window().then((win) => win.localStorage.removeItem('smaAdminLanguage'));
    });
});
