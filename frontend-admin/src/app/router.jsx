/**
 * Hash router. WordPress hosts the app on a single admin page, so
 * path-based routing is impossible inside the admin screen; the hash router
 * keeps URLs shareable (#/representatives …) without server rewrites.
 */

import React, { Suspense, lazy } from 'react';
import { createHashRouter, Navigate } from 'react-router-dom';
import { AppShell } from '@app/AppShell';
import { TableSkeleton } from '@components/Atom';
import { appConfig } from '@utils/config-runtime';

const Dashboard = lazy(() => import('@features/Dashboard'));
const Principals = lazy(() => import('@features/Principals'));
const Representatives = lazy(() => import('@features/Representatives'));
const Customers = lazy(() => import('@features/Customers'));
const Marketers = lazy(() => import('@features/Marketers'));
const Affiliates = lazy(() => import('@features/Affiliates'));
const Agreements = lazy(() => import('@features/Agreements'));
const Verifications = lazy(() => import('@features/Verifications'));
const Withdraws = lazy(() => import('@features/Withdraws'));
const CommissionOrders = lazy(() => import('@features/CommissionOrders'));
const CommissionObligations = lazy(() => import('@features/CommissionObligations'));
const CommissionSettings = lazy(() => import('@features/CommissionSettings'));
const Settlement = lazy(() => import('@features/Settlement'));
const Adjustments = lazy(() => import('@features/Adjustments'));
const ProductsPage = lazy(() => import('@features/ProductsPage'));
const Reports = lazy(() => import('@features/Reports'));
const Notifications = lazy(() => import('@features/Notifications'));
const NotificationSettings = lazy(() => import('@features/NotificationSettings'));
const NotificationBulk = lazy(() => import('@features/NotificationBulk'));
const NotificationAnalytics = lazy(() => import('@features/NotificationAnalytics'));
const Modules = lazy(() => import('@features/Modules'));
const Settings = lazy(() => import('@features/Settings'));
const Audit = lazy(() => import('@features/Audit'));
const HelpCenter = lazy(() => import('@features/HelpCenter'));

function PageFallback() {
    return <TableSkeleton rows={6} />;
}

export function createAppRouter() {
    const legacyLinks = appConfig.get().legacyLinks || {};
    return createHashRouter([
        {
            path: '/',
            element: <AppShell legacyLinks={legacyLinks} />,
            children: [
                { index: true, element: <PageWrapper component={<Dashboard />} /> },
                { path: 'dashboard', element: <PageWrapper component={<Dashboard />} /> },

                { path: 'principals', element: <PageWrapper component={<Principals />} /> },
                { path: 'representatives', element: <PageWrapper component={<Representatives />} /> },
                { path: 'representatives/:userId', element: <PageWrapper component={<Representatives detailMode />} /> },
                { path: 'marketers', element: <PageWrapper component={<Marketers />} /> },
                { path: 'affiliates', element: <PageWrapper component={<Affiliates />} /> },
                { path: 'customers', element: <PageWrapper component={<Customers />} /> },

                { path: 'agreements', element: <PageWrapper component={<Agreements />} /> },
                { path: 'commissions/orders', element: <PageWrapper component={<CommissionOrders />} /> },
                { path: 'commissions/obligations', element: <PageWrapper component={<CommissionObligations />} /> },
                { path: 'commissions/settings', element: <PageWrapper component={<CommissionSettings />} /> },
                { path: 'settlement', element: <PageWrapper component={<Settlement />} /> },
                { path: 'settlement/:batchId', element: <PageWrapper component={<Settlement detailMode />} /> },
                { path: 'adjustments', element: <PageWrapper component={<Adjustments />} /> },
                { path: 'withdraws', element: <PageWrapper component={<Withdraws />} /> },
                { path: 'products', element: <PageWrapper component={<ProductsPage />} /> },

                { path: 'verifications', element: <PageWrapper component={<Verifications />} /> },
                { path: 'notifications', element: <PageWrapper component={<Notifications />} /> },
                { path: 'notifications/settings', element: <PageWrapper component={<NotificationSettings />} /> },
                { path: 'notifications/bulk', element: <PageWrapper component={<NotificationBulk />} /> },
                { path: 'notifications/analytics', element: <PageWrapper component={<NotificationAnalytics />} /> },
                { path: 'reports', element: <PageWrapper component={<Reports />} /> },

                { path: 'modules', element: <PageWrapper component={<Modules />} /> },
                { path: 'settings', element: <PageWrapper component={<Settings />} /> },
                { path: 'audit', element: <PageWrapper component={<Audit />} /> },
                { path: 'help', element: <PageWrapper component={<HelpCenter />} /> },

                // PD-06: an unknown hash route resolves to the established
                // Dashboard (canonical URL, replace history — no dead hash
                // remains addressable), never a silent content-only swap.
                { path: '*', element: <Navigate to="/dashboard" replace /> },
            ],
        },
    ]);
}

function PageWrapper({ component }) {
    return (
        <Suspense fallback={<PageFallback />}>
            {component}
        </Suspense>
    );
}
