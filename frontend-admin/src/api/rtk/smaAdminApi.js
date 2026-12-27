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

/**
 * Absolute URL inside the EXISTING commercial namespace. The commercial
 * controllers keep their own authorization (require_admin / participant);
 * the client adds no authority of its own.
 *
 * @param {String} path Path below sma-commercial/v1 (no leading slash).
 * @returns {String}
 */
function commercialRestUrl(path) {
    const base = appConfig.get().restRoot || '';
    const restBase = base.replace(/\/wp-json\/sma-admin\/v1$/, '');
    return restBase + '/wp-json/sma-commercial/v1/' + path.replace(/^\//, '');
}

/** Settlement lifecycle actions, exactly the approved route names. */
export const SETTLEMENT_ACTIONS = [
    'calculate',
    'reserve',
    'finalize',
    'cancel',
    'retry',
    'approve',
    'reject',
    'payment/dispatch',
    'payment/retry',
    'payment/inquire',
    'payment/reconcile',
];

export const smaAdminApi = createApi({
    reducerPath: 'smaAdminApi',
    baseQuery: axiosBaseQuery,
    tagTypes: [
        'Dashboard', 'Representatives', 'Representative', 'Withdraws',
        'CommissionOrders', 'CommissionSettings', 'Products', 'Principals',
        'Notifications', 'NotificationConfig', 'NotificationAnalytics',
        'NotificationAudit', 'Ecosystem', 'Agreements', 'Marketers',
        'Affiliates', 'Settings', 'Modules', 'PrincipalAdmins',
        'LegacyMappings', 'CommissionObligations', 'Adjustments', 'Settlement',
        'Audit', 'Help', 'Customers',
    ],
    endpoints: (builder) => ({
        // Phase 8.2 Principal context (P-05/P-07). `listPrincipals` returns
        // ONLY the Principals the signed-in Administrator is explicitly
        // associated with; the server owns that decision. `context` is the
        // per-selection server-side validation the switcher must await
        // before it treats a context as active.
        listPrincipals: builder.query({
            query: () => ({ url: '/principals' }),
            providesTags: ['Principals'],
        }),
        validatePrincipalContext: builder.mutation({
            query: ({ principal }) => ({
                url: '/principals/context',
                method: 'POST',
                data: { principal },
            }),
            invalidatesTags: ['Principals'],
        }),
        claimPrincipal: builder.mutation({
            query: ({ principal }) => ({
                url: '/principals/claim',
                method: 'POST',
                data: { principal },
            }),
            invalidatesTags: ['Principals'],
        }),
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
        /* PO-WITHDRAWAL-01: the administrator records a DECISION (approve /
         * reject) plus an optional reason. No amount and no owner field is
         * sent; the server refuses them. */
        setWithdrawStatus: builder.mutation({
            query: ({ id, status, reason }) => ({
                url: '/withdraws/' + Number(id) + '/status',
                method: 'POST',
                data: { status: Number(status), reason: reason || '' },
            }),
            invalidatesTags: [{ type: 'Withdraws' }, 'Dashboard', 'Audit'],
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
                // D-08: state-changing write uses POST with a JSON body. The
                // server keeps the legacy GET route for existing consumers.
                absoluteUrl: absoluteRestUrl('/updateproduct'),
                method: 'POST',
                data: {
                    id: String(id),
                    price: String(price),
                    ...(salePrice && String(salePrice).length ? { sale_price: String(salePrice) } : {}),
                    is_in_stock: inStock ? '1' : '0',
                },
            }),
            invalidatesTags: ['Products'],
        }),
        updateProductByBot: builder.mutation({
            query: ({ id, enable }) => ({
                // D-08: POST with a JSON body (legacy GET kept server-side).
                absoluteUrl: absoluteRestUrl('/updateproductbybot'),
                method: 'POST',
                data: {
                    id: String(id),
                    update_by_bot: enable ? '1' : '0',
                },
            }),
            invalidatesTags: ['Products'],
        }),

        // -----------------------------------------------------------------
        // Phase 9 central notification administration (P9-PO-11; §17.1).
        // `principal` is re-resolved and association-checked server-side on
        // every call; the client never treats the selection as authority.
        // -----------------------------------------------------------------
        listNotifications: builder.query({
            query: ({ principal, ...params }) => ({
                url: '/notifications',
                params: { principal, ...params },
            }),
            providesTags: ['Notifications'],
        }),
        fetchNotification: builder.query({
            query: ({ principal, id }) => ({
                url: '/notifications/' + Number(id),
                params: { principal },
            }),
            providesTags: (result, error, arg) => [{ type: 'Notifications', id: arg.id }],
        }),
        retryNotificationDelivery: builder.mutation({
            query: ({ principal, id }) => ({
                url: '/notifications/deliveries/' + Number(id) + '/retry',
                method: 'POST',
                params: { principal },
            }),
            invalidatesTags: ['Notifications'],
        }),
        fetchNotificationConfig: builder.query({
            query: ({ principal }) => ({
                url: '/notifications/config',
                params: { principal },
            }),
            providesTags: ['NotificationConfig'],
        }),
        saveNotificationConfig: builder.mutation({
            query: ({ principal, type, payload }) => ({
                url: '/notifications/config',
                method: 'POST',
                params: { principal },
                data: { type, payload },
            }),
            invalidatesTags: ['NotificationConfig'],
        }),
        fetchNotificationPreferences: builder.query({
            query: ({ principal }) => ({
                url: '/notifications/preferences',
                params: { principal },
            }),
            providesTags: ['NotificationConfig'],
        }),
        saveNotificationPreferences: builder.mutation({
            query: ({ principal, scope, preference }) => ({
                url: '/notifications/preferences',
                method: 'POST',
                params: { principal },
                data: { scope, preference },
            }),
            invalidatesTags: ['NotificationConfig'],
        }),
        fetchNotificationAnalytics: builder.query({
            query: ({ principal, ...params }) => ({
                url: '/notifications/analytics',
                params: { principal, ...params },
            }),
            providesTags: ['NotificationAnalytics'],
        }),
        exportNotificationAnalytics: builder.query({
            query: ({ principal, ...params }) => ({
                url: '/notifications/analytics/export',
                params: { principal, ...params },
            }),
        }),
        fetchNotificationAudit: builder.query({
            query: ({ principal, ...params }) => ({
                url: '/notifications/audit',
                params: { principal, ...params },
            }),
            providesTags: ['NotificationAudit'],
        }),
        verifyNotificationAudit: builder.query({
            query: ({ principal }) => ({
                url: '/notifications/audit/verify',
                params: { principal },
            }),
            providesTags: ['NotificationAudit'],
        }),
        previewNotificationBulk: builder.mutation({
            query: ({ principal, definition }) => ({
                url: '/notifications/bulk/preview',
                method: 'POST',
                params: { principal },
                data: { definition },
            }),
        }),
        createNotificationBulk: builder.mutation({
            query: ({ principal, definition }) => ({
                url: '/notifications/bulk',
                method: 'POST',
                params: { principal },
                data: { definition },
            }),
            invalidatesTags: ['Notifications', 'NotificationAnalytics'],
        }),
        executeNotificationBulk: builder.mutation({
            query: ({ principal, id }) => ({
                url: '/notifications/bulk/' + Number(id) + '/execute',
                method: 'POST',
                params: { principal },
            }),
            invalidatesTags: ['Notifications', 'NotificationAnalytics'],
        }),

        // -----------------------------------------------------------------
        // Global Administrator ecosystem read model (admin-only, read-only)
        // -----------------------------------------------------------------
        fetchEcosystemSummary: builder.query({
            query: () => ({ url: '/ecosystem/summary' }),
            providesTags: ['Ecosystem'],
        }),
        listAgreements: builder.query({
            query: (params) => ({ url: '/ecosystem/agreements', params }),
            providesTags: ['Agreements'],
        }),
        listMarketers: builder.query({
            query: (params) => ({ url: '/ecosystem/marketers', params }),
            providesTags: ['Marketers'],
        }),
        listAffiliates: builder.query({
            query: (params) => ({ url: '/ecosystem/affiliates', params }),
            providesTags: ['Affiliates'],
        }),
        fetchEcosystemSettings: builder.query({
            query: () => ({ url: '/ecosystem/settings' }),
            providesTags: ['Settings', 'Modules'],
        }),
        listAuditTrail: builder.query({
            query: (params) => ({ url: '/ecosystem/audit', params }),
            providesTags: ['Audit'],
        }),

        // -----------------------------------------------------------------
        // Principal administration (P-04…P-08). Every call is re-authorized
        // server-side against the durable association table.
        // -----------------------------------------------------------------
        listPrincipalAdmins: builder.query({
            query: ({ principal }) => ({ url: '/principals/admins', params: { principal } }),
            providesTags: ['PrincipalAdmins'],
        }),
        grantPrincipalAdmin: builder.mutation({
            query: ({ principal, targetUser, reason }) => ({
                url: '/principals/grant',
                method: 'POST',
                data: { principal, target_user: Number(targetUser), reason: reason || '' },
            }),
            invalidatesTags: ['PrincipalAdmins', 'Principals'],
        }),
        revokePrincipalAdmin: builder.mutation({
            query: ({ principal, targetUser, reason }) => ({
                url: '/principals/revoke',
                method: 'POST',
                data: { principal, target_user: Number(targetUser), reason: reason || '' },
            }),
            invalidatesTags: ['PrincipalAdmins', 'Principals'],
        }),
        revalidatePrincipal: builder.mutation({
            query: ({ principal }) => ({
                url: '/principals/revalidate',
                method: 'POST',
                data: { principal },
            }),
            invalidatesTags: ['Principals'],
        }),
        listLegacyMappings: builder.query({
            query: (params) => ({ url: '/principals/legacy-mappings', params }),
            providesTags: ['LegacyMappings'],
        }),
        runLegacyScan: builder.mutation({
            query: () => ({ url: '/principals/legacy-scan', method: 'POST' }),
            invalidatesTags: ['LegacyMappings', 'Principals'],
        }),

        // -----------------------------------------------------------------
        // Commercial administration (existing sma-commercial/v1 routes).
        // No business rule is re-implemented here: the server validates,
        // authorizes and executes every operation.
        // -----------------------------------------------------------------
        listCommissionObligations: builder.query({
            query: (params) => ({
                absoluteUrl: commercialRestUrl('commissions'),
                params,
            }),
            providesTags: ['CommissionObligations'],
        }),
        registerCommissionObligation: builder.mutation({
            query: ({ obligation }) => ({
                absoluteUrl: commercialRestUrl('commissions/register'),
                method: 'POST',
                data: { obligation: Number(obligation) },
            }),
            invalidatesTags: ['CommissionObligations'],
        }),
        processCommissionRefund: builder.mutation({
            query: ({ order, refund }) => ({
                absoluteUrl: commercialRestUrl('commissions/refund/process'),
                method: 'POST',
                data: { order: Number(order), refund: Number(refund) },
            }),
            invalidatesTags: ['CommissionObligations'],
        }),
        listAdjustments: builder.query({
            query: (params) => ({
                absoluteUrl: commercialRestUrl('financial/adjustments'),
                params,
            }),
            providesTags: ['Adjustments'],
        }),
        createAdjustment: builder.mutation({
            query: (payload) => ({
                absoluteUrl: commercialRestUrl('financial/adjustments'),
                method: 'POST',
                data: payload,
            }),
            invalidatesTags: ['Adjustments'],
        }),
        listSettlementBatches: builder.query({
            query: (params) => ({
                absoluteUrl: commercialRestUrl('settlement/batches'),
                params,
            }),
            providesTags: ['Settlement'],
        }),
        fetchSettlementBatch: builder.query({
            query: ({ id }) => ({
                absoluteUrl: commercialRestUrl('settlement/batches/' + Number(id)),
            }),
            providesTags: (result, error, arg) => [{ type: 'Settlement', id: arg.id }],
        }),
        runSettlementAction: builder.mutation({
            query: ({ id, action, reason }) => ({
                absoluteUrl: commercialRestUrl('settlement/batches/' + Number(id) + '/' + action),
                method: 'POST',
                // Reject requires a durable reason (server: 422 invalid_reason
                // when empty); approve takes an empty JSON object. A bodyless
                // POST is rejected with HTTP 400.
                data: reason ? { reason: String(reason) } : {},
            }),
            invalidatesTags: (result, error, arg) => ['Settlement', { type: 'Settlement', id: arg.id }],
        }),
        fetchSettlementEligibility: builder.query({
            query: ({ obligation, currency }) => ({
                absoluteUrl: commercialRestUrl('settlement/eligibility'),
                params: { obligation: Number(obligation), currency: currency || '' },
            }),
            providesTags: ['Settlement'],
        }),
        setSettlementHold: builder.mutation({
            query: ({ obligation, reason }) => ({
                absoluteUrl: commercialRestUrl('settlement/holds'),
                method: 'POST',
                data: { obligation: Number(obligation), reason },
            }),
            invalidatesTags: ['Settlement'],
        }),
        releaseSettlementHold: builder.mutation({
            query: ({ obligation, note }) => ({
                absoluteUrl: commercialRestUrl('settlement/holds/release'),
                method: 'POST',
                data: { obligation: Number(obligation), note: note || '' },
            }),
            invalidatesTags: ['Settlement'],
        }),
        /* Final Release Readiness: payment adapter selection and write-only
         * callback secret. The response never contains the secret value. */
        savePaymentGatewaySettings: builder.mutation({
            query: (payload) => ({
                url: '/ecosystem/settings/payment-gateway',
                method: 'POST',
                data: {
                    adapter: String(payload.adapter || ''),
                    callback_secret: payload.callback_secret ? String(payload.callback_secret) : '',
                    clear_secret: Boolean(payload.clear_secret),
                },
            }),
            invalidatesTags: ['Settings', 'Ecosystem'],
        }),
        /* PO-ADMIN-02: one defaults layer at a time. */
        saveRepresentativeDefaults: builder.mutation({
            query: ({ scope, targetId, values }) => ({
                url: '/ecosystem/settings/representative-defaults',
                method: 'POST',
                data: { scope, target_id: Number(targetId || 0), values },
            }),
            invalidatesTags: ['Settings', 'Ecosystem'],
        }),
        fetchModules: builder.query({
            query: () => ({ absoluteUrl: commercialRestUrl('modules') }),
            providesTags: ['Modules'],
        }),
        /* User Guide addendum: the complete administrator guide (admin-gated). */
        fetchHelpGuide: builder.query({
            query: (params) => ({ url: '/help', params }),
            providesTags: ['Help'],
        }),
        updateModules: builder.mutation({
            query: (modules) => ({
                absoluteUrl: commercialRestUrl('modules/status'),
                method: 'POST',
                data: { modules },
            }),
            invalidatesTags: ['Modules', 'Ecosystem', 'Settings'],
        }),

        // -----------------------------------------------------------------
        // Gap-closure mission: administrator customer, representative,
        // enrollment, agreement-template, agreement and Principal Manager
        // workflows. Every route is manage_options-gated server-side.
        // -----------------------------------------------------------------
        listCustomers: builder.query({
            query: (params) => ({ url: '/customers', params }),
            providesTags: ['Customers'],
        }),
        createCustomer: builder.mutation({
            query: (payload) => ({ url: '/customers', method: 'POST', data: payload }),
            invalidatesTags: ['Customers', 'Customers'],
        }),
        updateCustomer: builder.mutation({
            query: ({ id, ...payload }) => ({
                url: '/customers/' + Number(id),
                method: 'POST',
                data: payload,
            }),
            invalidatesTags: ['Customers'],
        }),
        createRepresentative: builder.mutation({
            query: (payload) => ({ url: '/representatives', method: 'POST', data: payload }),
            invalidatesTags: ['Representatives'],
        }),
        updateRepresentative: builder.mutation({
            query: ({ id, ...payload }) => ({
                url: '/representatives/' + Number(id),
                method: 'POST',
                data: payload,
            }),
            invalidatesTags: ['Representatives'],
        }),
        updateMarketerStatus: builder.mutation({
            query: ({ id, status }) => ({
                url: '/ecosystem/marketers/' + Number(id) + '/status',
                method: 'POST',
                data: { status },
            }),
            invalidatesTags: ['Marketers'],
        }),
        updateAffiliateStatus: builder.mutation({
            query: ({ id, status }) => ({
                url: '/ecosystem/affiliates/' + Number(id) + '/status',
                method: 'POST',
                data: { status },
            }),
            invalidatesTags: ['Affiliates'],
        }),
        listAgreementTemplates: builder.query({
            query: () => ({ url: '/ecosystem/agreement-templates' }),
            providesTags: ['Agreements'],
        }),
        saveAgreementTemplate: builder.mutation({
            query: (payload) => ({
                url: '/ecosystem/agreement-templates',
                method: 'POST',
                data: payload,
            }),
            invalidatesTags: ['Agreements'],
        }),
        createAgreement: builder.mutation({
            query: (payload) => ({ url: '/ecosystem/agreements', method: 'POST', data: payload }),
            invalidatesTags: ['Agreements'],
        }),
        changeAgreementStatus: builder.mutation({
            query: ({ id, status }) => ({
                url: '/ecosystem/agreements/' + Number(id) + '/status',
                method: 'POST',
                data: { status },
            }),
            invalidatesTags: ['Agreements'],
        }),
        listPrincipalManagers: builder.query({
            query: (params) => ({ url: '/principals/managers', params }),
            providesTags: ['PrincipalAdmins'],
        }),
        assignPrincipalManager: builder.mutation({
            query: ({ principal, userId, reason }) => ({
                url: '/principals/managers',
                method: 'POST',
                data: { principal, user_id: Number(userId), reason: reason || '' },
            }),
            invalidatesTags: ['PrincipalAdmins'],
        }),
        revokePrincipalManager: builder.mutation({
            query: ({ principal, userId, reason }) => ({
                url: '/principals/managers/revoke',
                method: 'POST',
                data: { principal, user_id: Number(userId), reason: reason || '' },
            }),
            invalidatesTags: ['PrincipalAdmins'],
        }),
        listPrincipalEscalations: builder.query({
            query: (params) => ({ url: '/principals/escalations', params }),
            providesTags: ['PrincipalAdmins'],
        }),
        resolvePrincipalEscalation: builder.mutation({
            query: ({ id, note }) => ({
                url: '/principals/escalations/' + Number(id) + '/resolve',
                method: 'POST',
                data: { note: note || '' },
            }),
            invalidatesTags: ['PrincipalAdmins'],
        }),
        createSettlementBatch: builder.mutation({
            query: (payload) => ({
                absoluteUrl: commercialRestUrl('settlement/batches'),
                method: 'POST',
                data: payload,
            }),
            invalidatesTags: ['Settlement'],
        }),
    }),
});

export const {
    useListPrincipalsQuery,
    useValidatePrincipalContextMutation,
    useClaimPrincipalMutation,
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
    useListNotificationsQuery,
    useFetchNotificationQuery,
    useRetryNotificationDeliveryMutation,
    useFetchNotificationConfigQuery,
    useSaveNotificationConfigMutation,
    useFetchNotificationPreferencesQuery,
    useSaveNotificationPreferencesMutation,
    useFetchNotificationAnalyticsQuery,
    useExportNotificationAnalyticsQuery,
    useLazyExportNotificationAnalyticsQuery,
    useFetchNotificationAuditQuery,
    useVerifyNotificationAuditQuery,
    usePreviewNotificationBulkMutation,
    useCreateNotificationBulkMutation,
    useExecuteNotificationBulkMutation,
    useFetchEcosystemSummaryQuery,
    useListAgreementsQuery,
    useListMarketersQuery,
    useListAffiliatesQuery,
    useFetchEcosystemSettingsQuery,
    useListPrincipalAdminsQuery,
    useGrantPrincipalAdminMutation,
    useRevokePrincipalAdminMutation,
    useRevalidatePrincipalMutation,
    useListLegacyMappingsQuery,
    useRunLegacyScanMutation,
    useListCommissionObligationsQuery,
    useRegisterCommissionObligationMutation,
    useProcessCommissionRefundMutation,
    useListAdjustmentsQuery,
    useCreateAdjustmentMutation,
    useListSettlementBatchesQuery,
    useFetchSettlementBatchQuery,
    useRunSettlementActionMutation,
    useFetchSettlementEligibilityQuery,
    useSetSettlementHoldMutation,
    useReleaseSettlementHoldMutation,
    useFetchModulesQuery,
    useUpdateModulesMutation,
    useSaveRepresentativeDefaultsMutation,
    useSavePaymentGatewaySettingsMutation,
    useListAuditTrailQuery,
    useLazyFetchSettlementEligibilityQuery,
    useFetchHelpGuideQuery,
    useListCustomersQuery,
    useCreateCustomerMutation,
    useUpdateCustomerMutation,
    useCreateRepresentativeMutation,
    useUpdateRepresentativeMutation,
    useUpdateMarketerStatusMutation,
    useUpdateAffiliateStatusMutation,
    useListAgreementTemplatesQuery,
    useSaveAgreementTemplateMutation,
    useCreateAgreementMutation,
    useChangeAgreementStatusMutation,
    useListPrincipalManagersQuery,
    useAssignPrincipalManagerMutation,
    useRevokePrincipalManagerMutation,
    useListPrincipalEscalationsQuery,
    useResolvePrincipalEscalationMutation,
    useCreateSettlementBatchMutation,
} = smaAdminApi;
