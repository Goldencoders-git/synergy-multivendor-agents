/**
 * Cypress component spec — MSW→cy.intercept / RTK Query integration: the
 * REAL API integration path (axios → smaAdminApi endpoints → intercepted
 * HTTP).
 *
 * Exact-title 1:1 port of the Jest suite
 * frontend-admin/src/__tests__/smaAdminApi.int.test.js
 * (jest 20 tests → cypress 20 tests, titles preserved verbatim).
 *
 * The msw island is the transposed support module (support/mswInterop.js);
 * fixture shapes, journal contract and serverOverrides are byte-faithful.
 * The jest `await read(...)` dispatches become `cy.wrap(store.dispatch
 * (...))` — nothing mounts; this is the transport seam only.
 */

import { createStore } from '@app/store';
import { appConfig } from '@utils/config-runtime';
import { smaAdminApi } from '@api/rtk/smaAdminApi';

import {
    WP_HOST,
    REST_ROOT,
    REST_SYNERGY,
    ADMIN_AJAX_URL,
    REST_NONCE,
} from '../support/mountApp';
import {
    installFlowNetworkIsland,
    journal,
    serverOverrides,
    resetFlowIslandState,
    dashboardFixture,
    withdrawsFixture,
    productsFixture,
    commissionOrdersFixture,
    commissionSettingsFixture,
} from '../support/mswInterop';

const REST_ROOT_PATH = '/wp-json/sma-admin/v1';
const REST_SYNERGY_PATH = '/wp-json/synergy/v1';

const REP_ADMIN_NONCE = 'cy-rep-nonce-1';

let store;

function setupRuntimeConfig() {
    appConfig.set({
        restRoot: REST_ROOT,
        wpRestNonce: REST_NONCE,
        adminAjax: ADMIN_AJAX_URL,
        repAdminNonce: REP_ADMIN_NONCE,
        currencySymbol: 'تومان',
        i18nLanguage: 'fa',
        assetBaseUrl: WP_HOST + '/wp-content/plugins/synergy-multivendor-agents/build/admin-app/',
    });
}

describe('smaAdminApi integration (msw)', () => {
    beforeEach(() => {
        installFlowNetworkIsland();
        setupRuntimeConfig();
        store = createStore();
    });

    afterEach(() => {
        resetFlowIslandState();
    });

    function read(endpoint, arg) {
        return cy.wrap(store.dispatch(smaAdminApi.endpoints[endpoint].initiate(arg)), { log: false });
    }

    const firstEntry = () => journal.rest[0];

    /* ---- reads ---------------------------------------------------------- */

    it('fetchDashboardStats GETs /stats/dashboard with the nonce header', () => {
        read('fetchDashboardStats').then(({ data }) => {
            expect(data).to.deep.equal(dashboardFixture);
            expect(firstEntry().pathname).to.equal(REST_ROOT_PATH + '/stats/dashboard');
            expect(firstEntry().method).to.equal('GET');
            expect(firstEntry().headers['x-wp-nonce']).to.equal(REST_NONCE);
        });
    });

    it('listRepresentatives passes pagination/search params verbatim and applies server search', () => {
        read('listRepresentatives', { page: 2, per_page: 20, search: 'علی' }).then(() => {
            expect(firstEntry().pathname).to.equal(REST_ROOT_PATH + '/representatives');
            expect(firstEntry().search).to.deep.equal({ page: '2', per_page: '20', search: 'علی' });

            return cy.wrap(
                store.dispatch(smaAdminApi.endpoints.listRepresentatives.initiate({ search: 'مریم' })).unwrap()
            );
        }).then((filtered) => {
            expect(filtered.items.map((row) => row.id)).to.deep.equal([102]);
            expect(filtered.total).to.equal(1);
        });
    });

    it('fetchRepresentative resolves the detail contract for an existing rep', () => {
        read('fetchRepresentative', 101).then(({ data }) => {
            expect(data.display_name).to.equal('علی رضایی');
            expect(data.confirmations.company_verify_status).to.equal('verified');
            expect(data.metrics.completed_orders).to.equal(24);
        });
    });

    it('fetchRepresentative surfaces the real 404 WP_Error for a foreign id', () => {
        read('fetchRepresentative', 9999).then(({ error }) => {
            expect(error.status).to.equal(404);
            expect(error.shape).to.equal('validation');
            expect(error.code).to.equal('sma_admin_rest_not_found');
        });
    });

    it('listWithdraws honors the status filter query', () => {
        read('listWithdraws', { status: 3 }).then(({ data }) => {
            expect(data.items.map((row) => row.id)).to.deep.equal([57]);
            expect(firstEntry().search).to.deep.equal({ status: '3' });
        });
    });

    it('commission orders / settings / products return the contract shapes', () => {
        read('listCommissionOrders', { user_id: 101, page: 1, per_page: 10 }).then((orders) => {
            expect(orders.data.items).to.deep.equal(commissionOrdersFixture);
            return read('fetchCommissionSettings');
        }).then((settings) => {
            expect(settings.data).to.deep.equal(commissionSettingsFixture);
            return read('listProducts', { page: 1, per_page: 10 });
        }).then((products) => {
            expect(products.data.items).to.deep.equal(productsFixture);
        });
    });

    /* ---- mutations ------------------------------------------------------ */

    it('setWithdrawStatus POSTs a numeric status to the exact REST path + nonce', () => {
        read('setWithdrawStatus', { id: 57, status: 4 }).then(({ data }) => {
            const post = firstEntry();
            expect(data).to.deep.equal({ success: true, id: 57, status: 4 });
            expect(post.method).to.equal('POST');
            expect(post.pathname).to.equal(REST_ROOT_PATH + '/withdraws/57/status');
            // PO-WITHDRAWAL-01: the decision carries an optional reason and
            // never an amount or an owner.
            expect(post.body).to.deep.equal({ status: 4, reason: '' });
            expect(post.headers['x-wp-nonce']).to.equal(REST_NONCE);
        });
    });

    it('setWithdrawStatus rejects a forbidden vocabulary value with a validation error', () => {
        read('setWithdrawStatus', { id: 57, status: 9 }).then(({ error }) => {
            expect(error.status).to.equal(400);
            expect(error.shape).to.equal('validation');
            expect(error.code).to.equal('sma_admin_rest_invalid_status');
        });
    });

    it('saveCommissionSettings POSTs {settings} and hits the exact path', () => {
        const settings = {
            '12': { type: 'fixed', amount: 30000, min: 2 },
            '14': { type: 'percent', amount: 7, min: 1 },
        };
        read('saveCommissionSettings', settings).then(({ data }) => {
            expect(data).to.deep.equal({ saved: true });
            expect(firstEntry().method).to.equal('POST');
            expect(firstEntry().pathname).to.equal(REST_ROOT_PATH + '/commissions/settings');
            expect(firstEntry().body).to.deep.equal({ settings });
        });
    });

    it('saveCommissionSettings fails closed on a negative amount (server validation)', () => {
        read('saveCommissionSettings', {
            '12': { type: 'fixed', amount: -1, min: 0 },
        }).then(({ error }) => {
            expect(error.status).to.equal(400);
            expect(error.code).to.equal('sma_admin_rest_invalid_settings');
        });
    });

    it('saveCommissionSettings fails closed on a legacy-unwritable type (flat)', () => {
        read('saveCommissionSettings', {
            '12': { type: 'flat', amount: 30000, min: 2 },
        }).then(({ error }) => {
            expect(error.status).to.equal(400);
            expect(error.code).to.equal('sma_admin_rest_invalid_settings');
        });
    });

    it('updateProduct uses the D-08 POST JSON contract with stringified values', () => {
        read('updateProduct', { id: 9001, price: 39000000, salePrice: '', inStock: true }).then(({ data }) => {
            const entry = firstEntry();
            expect(data.status).to.equal('success');
            expect(entry.method).to.equal('POST');
            expect(entry.pathname).to.equal(REST_SYNERGY_PATH + '/updateproduct');
            // sale_price empty → omitted (contract value handled upstream)
            expect(entry.body).to.deep.equal({ id: '9001', price: '39000000', is_in_stock: '1' });
            expect(entry.body).to.not.have.property('sale_price');
            expect(entry.headers['x-wp-nonce']).to.equal(REST_NONCE);
        });
    });

    it('updateProduct includes sale_price when provided in the POST JSON body', () => {
        read('updateProduct', { id: 9002, price: 17500000, salePrice: 16500000, inStock: false }).then(() => {
            const entry = firstEntry();
            expect(entry.method).to.equal('POST');
            expect(entry.search).to.deep.equal({});
            expect(entry.body).to.deep.equal({
                id: '9002', price: '17500000', sale_price: '16500000', is_in_stock: '0',
            });
        });
    });

    it('updateProductByBot sends the enable flag as 1/0 in the POST JSON body', () => {
        read('updateProductByBot', { id: 9002, enable: true }).then(() => {
            const entry = firstEntry();
            expect(entry.method).to.equal('POST');
            expect(entry.pathname).to.equal(REST_SYNERGY_PATH + '/updateproductbybot');
            expect(entry.search).to.deep.equal({});
            expect(entry.body).to.deep.equal({ id: '9002', update_by_bot: '1' });
        });
    });

    it('updateProductByBot sends the disable flag as 0 in the POST JSON body', () => {
        read('updateProductByBot', { id: 9002, enable: false }).then(() => {
            const entry = firstEntry();
            expect(entry.method).to.equal('POST');
            expect(entry.body).to.deep.equal({ id: '9002', update_by_bot: '0' });
        });
    });

    /* ---- failure shapes -------------------------------------------------- */

    it('401 maps to the SESSION error shape rest_cookie_invalid_nonce (never retried)', () => {
        serverOverrides.failGet = {
            path: '/stats/dashboard',
            status: 401,
            body: { code: 'rest_cookie_invalid_nonce', message: 'Cookie nonce is invalid.' },
        };
        read('fetchDashboardStats').then(({ error }) => {
            expect(error.status).to.equal(401);
            expect(error.shape).to.equal('session');
            expect(error.code).to.equal('rest_cookie_invalid_nonce');
            // exactly one request was performed: no silent retry
            expect(journal.countRest('GET', '/stats/dashboard')).to.equal(1);
        });
    });

    it('403 maps to the PERMISSION error shape', () => {
        serverOverrides.failGet = {
            path: '/withdraws',
            status: 403,
            body: { code: 'rest_forbidden', message: 'rest_forbidden_context' },
        };
        read('listWithdraws').then(({ error }) => {
            expect(error.status).to.equal(403);
            expect(error.shape).to.equal('permission');
            expect(error.code).to.equal('rest_forbidden');
        });
    });

    it('400 on a read maps to the VALIDATION shape', () => {
        serverOverrides.failGet = {
            path: '/products',
            status: 400,
            body: { code: 'sma_admin_rest_bad_per_page', message: 'per_page exceeds ceiling.' },
        };
        read('listProducts', { per_page: 500 }).then(({ error }) => {
            expect(error.status).to.equal(400);
            expect(error.shape).to.equal('validation');
        });
    });

    it('network failure maps to the NETWORK shape (CUSTOM status, not fabricated HTTP)', () => {
        serverOverrides.failGet = { path: '/stats/dashboard', network: true };
        read('fetchDashboardStats').then(({ error }) => {
            expect(error.status).to.equal('CUSTOM');
            expect(error.shape).to.equal('network');
        });
    });

    /* ---- cache invalidation + refetch after mutation --------------------- */

    it('setWithdrawStatus invalidates Withdraws and Dashboard → next initiate refetches', () => {
        read('listWithdraws').then((first) => {
            expect(first.data.items).to.deep.equal(withdrawsFixture);
            return read('fetchDashboardStats');
        }).then((dash) => {
            expect(dash.data).to.deep.equal(dashboardFixture);
            expect(journal.countRest('GET', '/withdraws')).to.equal(1);

            return cy.wrap(
                store.dispatch(smaAdminApi.endpoints.setWithdrawStatus.initiate({ id: 57, status: 4 }))
            );
        }).then(() => {
            // The Withdraws cache entry is invalidated; further initiates must
            // hit the server again (not return the stale cached items). The
            // Dashboard tag is invalidated in the same mutation.
            store.dispatch(smaAdminApi.endpoints.listWithdraws.initiate({ page: 1 }));
            cy.wrap(null, { log: false, timeout: 5000 }).should(() => {
                expect(journal.countRest('GET', '/withdraws')).to.be.at.least(2);
                expect(journal.countRest('GET', '/stats/dashboard')).to.be.at.least(2);
            });
        });
    });

    it('saveCommissionSettings refetches CommissionSettings after a successful save', () => {
        read('fetchCommissionSettings').then(() => {
            expect(journal.countRest('GET', '/commissions/settings')).to.equal(1);
            return cy.wrap(
                store.dispatch(
                    smaAdminApi.endpoints.saveCommissionSettings.initiate({
                        '12': { type: 'fixed', amount: 30000, min: 2 },
                        '14': { type: 'percent', amount: 6, min: 1 },
                    })
                )
            );
        }).then(() => {
            store.dispatch(smaAdminApi.endpoints.fetchCommissionSettings.initiate());
            cy.wrap(null, { log: false, timeout: 5000 }).should(() => {
                expect(journal.countRest('GET', '/commissions/settings')).to.equal(2);
            });
        });
    });
});
