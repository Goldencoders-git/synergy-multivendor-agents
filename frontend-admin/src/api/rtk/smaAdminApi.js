/**
 * RTK Query endpoint inventory — the single source of truth for how the
 * React app talks to WordPress data.
 *
 * Read endpoints come from the Phase 2 sma-admin/v1 controller;
 * mutations that already exist in Phase 1 hardening (product updates,
 * product bot flag) are called in place instead of reimplemented;
 * admin-ajax mutations (verification / selling / docs-approve) flow
 * through useRepresentativeActions which then invalidates read tags.
 */

import { createApi } from '@reduxjs/toolkit/query/react';
import { createApiClient } from '@api/client';
import { appConfig } from '@utils/config-runtime';

/**
 * Axios-backed baseQuery honoring the injected runtime configuration.
 *
 * @param {Object} query {url, method, params, data, absoluteUrl}
 */
async function axiosBaseQuery(query) {
    const client = createApiClient(appConfig.get());
    const request = {
        url: query.absoluteUrl || query.url,
        method: query.method || 'GET',
        data: query.data,
        params: query.params,
    };
    try {
        const response = await client(request);
        return { data: response.data };
    } catch (caught) {
        return {
            error: {
                status: caught.httpStatus || 'CUSTOM',
                shape: caught.errorShape || 'server',
                code: caught.errorCode || 'unknown',
                message: caught.message || 'Request failed',
            },
        };
    }
}

function absoluteRestUrl(path) {
    const base = appConfig.get().restRoot || '';
    const restBase = base.replace(/\/wp-json\/sma-admin\/v1$/, '');
    return restBase + '/wp-json/synergy/v1/' + path.replace(/^\//, '');
}

export const smaAdminApi = createApi({
    reducerPath: 'smaAdminApi',
    baseQuery: axiosBaseQuery,
    tagTypes: ['Dashboard', 'Representatives', 'Representative', 'Withdraws', 'CommissionOrders', 'CommissionSettings', 'Products'],
    endpoints: (builder) => ({
        fetchDashboardStats: builder.query({
            query: () => ({ url: '/stats/dashboard' }),
            providesTags: ['Dashboard'],
        }),
        listRepresentatives: builder.query({
            query: (params) => ({ url: '/representatives', params }),
            providesTags: ['Representatives'],
        }),
        fetchRepresentative: builder.query({
            query: (id) => ({ url: '/representatives/' + Number(id) }),
            providesTags: (result, error, id) => [{ type: 'Representative', id }],
        }),
        listWithdraws: builder.query({
            query: (params) => ({ url: '/withdraws', params }),
            providesTags: ['Withdraws'],
        }),
        setWithdrawStatus: builder.mutation({
            query: ({ id, status }) => ({
                url: '/withdraws/' + Number(id) + '/status',
                method: 'POST',
                data: { status: Number(status) },
            }),
            invalidatesTags: [{ type: 'Withdraws' }, 'Dashboard'],
        }),
        listCommissionOrders: builder.query({
            query: (params) => ({ url: '/commissions/orders', params }),
            providesTags: (result, error, params) => [{ type: 'CommissionOrders', id: params && params.user_id }],
        }),
        fetchCommissionSettings: builder.query({
            query: () => ({ url: '/commissions/settings' }),
            providesTags: ['CommissionSettings'],
        }),
        saveCommissionSettings: builder.mutation({
            query: (settings) => ({
                url: '/commissions/settings',
                method: 'POST',
                data: { settings },
            }),
            invalidatesTags: ['CommissionSettings', 'Dashboard'],
        }),
        listProducts: builder.query({
            query: (params) => ({ url: '/products', params }),
            providesTags: ['Products'],
        }),
        updateProduct: builder.mutation({
            query: ({ id, price, salePrice, inStock }) => ({
                // Phase 1 contract: GET /wp-json/synergy/v1/updateproduct.
                absoluteUrl: absoluteRestUrl('/updateproduct?t=' + Date.now()),
                method: 'GET',
                params: {
                    id: String(id),
                    price: String(price),
                    sale_price: salePrice && String(salePrice).length ? String(salePrice) : undefined,
                    is_in_stock: inStock ? '1' : '0',
                },
            }),
            invalidatesTags: ['Products'],
        }),
        updateProductByBot: builder.mutation({
            query: ({ id, enable }) => ({
                absoluteUrl: absoluteRestUrl('/updateproductbybot'),
                method: 'GET',
                params: {
                    id: String(id),
                    update_by_bot: enable ? '1' : '0',
                },
            }),
            invalidatesTags: ['Products'],
        }),
    }),
});

export const {
    useFetchDashboardStatsQuery,
    useListRepresentativesQuery,
    useFetchRepresentativeQuery,
    useListWithdrawsQuery,
    useSetWithdrawStatusMutation,
    useListCommissionOrdersQuery,
    useFetchCommissionSettingsQuery,
    useSaveCommissionSettingsMutation,
    useListProductsQuery,
    useUpdateProductMutation,
    useUpdateProductByBotMutation,
} = smaAdminApi;
