/**
 * Hash router. WP-admin hosts the app on a single page (page=sma-admin), so
 * path-based routing is impossible inside the admin screen; the hash router
 * keeps URLs shareable (#/representatives …) without server rewrites.
 */

import React, { Suspense, lazy } from 'react';
import { createHashRouter } from 'react-router-dom';
import { AppShell } from '@app/AppShell';
import { TableSkeleton } from '@components/Atom';
import { appConfig } from '@utils/config-runtime';

const Dashboard = lazy(() => import('@features/Dashboard'));
const Representatives = lazy(() => import('@features/Representatives'));
const Verifications = lazy(() => import('@features/Verifications'));
const Withdraws = lazy(() => import('@features/Withdraws'));
const CommissionOrders = lazy(() => import('@features/CommissionOrders'));
const CommissionSettings = lazy(() => import('@features/CommissionSettings'));
const ProductsPage = lazy(() => import('@features/ProductsPage'));
const Reports = lazy(() => import('@features/Reports'));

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
                { path: 'representatives', element: <PageWrapper component={<Representatives />} /> },
                { path: 'representatives/:userId', element: <PageWrapper component={<Representatives detailMode />} /> },
                { path: 'verifications', element: <PageWrapper component={<Verifications />} /> },
                { path: 'withdraws', element: <PageWrapper component={<Withdraws />} /> },
                { path: 'commissions/orders', element: <PageWrapper component={<CommissionOrders />} /> },
                { path: 'commissions/settings', element: <PageWrapper component={<CommissionSettings />} /> },
                { path: 'products', element: <PageWrapper component={<ProductsPage />} /> },
                { path: 'reports', element: <PageWrapper component={<Reports />} /> },
                { path: '*', element: <PageWrapper component={<Dashboard />} /> },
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
