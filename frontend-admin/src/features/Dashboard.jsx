/**
 * Dashboard — every figure is a server aggregation from /stats/dashboard
 * (PHP helpers are the authority). No metric is invented client-side.
 */

import React from 'react';
import { useTranslation } from 'react-i18next';
import { Link } from 'react-router-dom';
import Box from '@mui/material/Box';
import Grid from '@mui/material/Grid';
import Card from '@mui/material/Card';
import CardContent from '@mui/material/CardContent';
import Typography from '@mui/material/Typography';
import Button from '@mui/material/Button';
import GroupsRoundedIcon from '@mui/icons-material/GroupsRounded';
import PersonSearchRoundedIcon from '@mui/icons-material/PersonSearchRounded';
import PaidRoundedIcon from '@mui/icons-material/PaidRounded';
import AccountBalanceWalletRoundedIcon from '@mui/icons-material/AccountBalanceWalletRounded';
import PercentRoundedIcon from '@mui/icons-material/PercentRounded';
import HubRoundedIcon from '@mui/icons-material/HubRounded';
import HandshakeRoundedIcon from '@mui/icons-material/HandshakeRounded';
import TuneRoundedIcon from '@mui/icons-material/TuneRounded';
import {
    useFetchDashboardStatsQuery,
    useListWithdrawsQuery,
    useListRepresentativesQuery,
    useFetchEcosystemSummaryQuery,
} from '@api/rtk/smaAdminApi';
import { PageHeader } from '@components/PageHeader';
import { DataTable } from '@components/DataTable';
import { Money, JalaliDate, WithdrawStatusChip, EmptyState, ErrorState } from '@components/Atom';
import { formatNumber } from '@utils/format';

import DashboardEcharts from './DashboardEcharts';

export function Dashboard() {
    const { t } = useTranslation();
    const stats = useFetchDashboardStatsQuery();
    const withdraws = useListWithdrawsQuery({ page: 1, per_page: 5 });
    const representatives = useListRepresentativesQuery({ page: 1, per_page: 12 });
    // Ecosystem-wide reference counts (admin-only, read-only projection).
    const ecosystem = useFetchEcosystemSummaryQuery();

    if (stats.error) {
        return <ErrorState error={normalise(stats.error)} onRetry={stats.refetch} />;
    }

    const data = stats.data || {};

    return (
        <Box>
            <PageHeader
                title={t('app.dashboard.title')}
                subtitle={t('app.dashboard.subtitle')}
            />

            <Grid container spacing={2}>
                <KpiCard
                    icon={<GroupsRoundedIcon color="primary" />}
                    value={formatNumber(data?.representatives?.total ?? 0)}
                    label={t('app.dashboard.repsTotal')}
                    to="/representatives"
                    linkLabel={t('app.dashboard.openReps')}
                />
                <KpiCard
                    icon={<PersonSearchRoundedIcon color="warning" />}
                    value={formatNumber(data?.representatives?.pending_verify ?? 0)}
                    label={t('app.dashboard.repsPending')}
                    to="/verifications"
                    linkLabel={t('app.dashboard.pendingVerifyQueue')}
                />
                <KpiCard
                    icon={<PaidRoundedIcon color="success" />}
                    value={<Money value={data?.representatives?.commissions ?? 0} />}
                    label={t('app.dashboard.commissionsTotal')}
                />
                <KpiCard
                    icon={<AccountBalanceWalletRoundedIcon color="info" />}
                    value={<Money value={data?.withdraws?.processing ?? 0} />}
                    label={t('app.dashboard.withdrawPending')}
                    to="/withdraws"
                    linkLabel={t('app.dashboard.openWithdraws')}
                />
            </Grid>

            <EcosystemOverview
                data={ecosystem.data}
                loading={ecosystem.isLoading}
                error={ecosystem.error ? normalise(ecosystem.error) : null}
                onRetry={ecosystem.refetch}
            />

            <Grid container spacing={2} sx={{ mt: 1 }}>
                <Grid item xs={12} md={7}>
                    <Card variant="outlined" sx={{ height: '100%' }}>
                        <CardContent>
                            <Typography variant="h6" sx={{ mb: 2 }}>
                                {t('app.dashboard.withdrawAmounts')}
                            </Typography>
                            <DashboardEcharts
                                withdrawAmounts={data?.withdraws?.amounts ?? {}}
                                withdrawCounts={data?.withdraws?.counts ?? {}}
                            />
                        </CardContent>
                    </Card>
                </Grid>
                <Grid item xs={12} md={5}>
                    <Card variant="outlined" sx={{ height: '100%' }}>
                        <CardContent>
                            <Box sx={{ display: 'flex', justifyContent: 'space-between', mb: 2 }}>
                                <Typography variant="h6">{t('app.dashboard.recentWithdraws')}</Typography>
                            </Box>
                            <RecentWithdraws
                                items={withdraws.data?.items ?? []}
                                loading={withdraws.isLoading}
                                error={withdraws.error ? normalise(withdraws.error) : null}
                                onRetry={withdraws.refetch}
                            />
                        </CardContent>
                    </Card>
                </Grid>
                <Grid item xs={12}>
                    <TopRepresentatives rows={representatives.data?.items ?? []} loading={representatives.isLoading} />
                </Grid>
            </Grid>
        </Box>
    );
}

function EcosystemOverview({ data, loading, error, onRetry }) {
    const { t } = useTranslation();
    if (error) {
        return (
            <Card variant="outlined" sx={{ mt: 2 }}>
                <CardContent>
                    <Typography variant="body2" color="text.secondary" sx={{ mb: 1 }}>
                        {t('app.dashboard.ecosystemUnavailable')}
                    </Typography>
                    <ErrorState error={error} onRetry={onRetry} />
                </CardContent>
            </Card>
        );
    }
    if (loading || !data) {
        return null;
    }

    const agreements = data.agreements || {};
    const modules = data.modules || {};
    const enabledModules = Object.values(modules).filter(Boolean).length;
    const openWithdraws = Number(data.withdraws?.counts?.[1] ?? 0) + Number(data.withdraws?.counts?.[2] ?? 0);

    return (
        <Box sx={{ mt: 2 }}>
            <Typography variant="h6" sx={{ mb: 0.5 }}>
                {t('app.dashboard.ecosystemTitle')}
            </Typography>
            <Typography variant="caption" color="text.secondary">
                {t('app.dashboard.ecosystemSubtitle')}
            </Typography>
            <Grid container spacing={2} sx={{ mt: 0.5 }}>
                <KpiCard
                    icon={<PercentRoundedIcon color="primary" />}
                    value={formatNumber(agreements.by_status?.active ?? 0)}
                    label={t('app.dashboard.agreementsActive')}
                    to="/agreements"
                    linkLabel={t('app.dashboard.agreementsTotal')}
                />
                <KpiCard
                    icon={<HubRoundedIcon color="info" />}
                    value={formatNumber(data.marketers?.total ?? 0)}
                    label={t('app.dashboard.marketersTotal')}
                    to="/marketers"
                    linkLabel={t('app.menu.marketers')}
                />
                <KpiCard
                    icon={<HandshakeRoundedIcon color="secondary" />}
                    value={formatNumber(data.affiliates?.total ?? 0)}
                    label={t('app.dashboard.affiliatesTotal')}
                    to="/affiliates"
                    linkLabel={t('app.menu.affiliates')}
                />
                <KpiCard
                    icon={<AccountBalanceWalletRoundedIcon color="warning" />}
                    value={formatNumber(openWithdraws)}
                    label={t('app.dashboard.withdrawOpen')}
                    to="/withdraws"
                    linkLabel={t('app.dashboard.openWithdraws')}
                />
                <KpiCard
                    icon={<TuneRoundedIcon color="success" />}
                    value={formatNumber(enabledModules)}
                    label={t('app.dashboard.modulesOn')}
                    to="/modules"
                    linkLabel={t('app.menu.modules')}
                />
            </Grid>
        </Box>
    );
}

function KpiCard({ icon, value, label, to, linkLabel }) {
    return (
        <Grid item xs={12} sm={6} md={3}>
            <Card variant="outlined" sx={{ height: '100%' }}>
                <CardContent>
                    <Box sx={{ display: 'flex', gap: 1, alignItems: 'center', mb: 1 }}>
                        {icon}
                        <Typography variant="body2" color="text.secondary">
                            {label}
                        </Typography>
                    </Box>
                    <Typography variant="h5" sx={{ fontWeight: 700 }}>
                        {value}
                    </Typography>
                    {to ? (
                        <Button component={Link} to={to} size="small" sx={{ mt: 1 }}>
                            {linkLabel}
                        </Button>
                    ) : null}
                </CardContent>
            </Card>
        </Grid>
    );
}

function RecentWithdraws({ items, loading, error, onRetry }) {
    const { t } = useTranslation();
    if (error) {
        return <ErrorState error={error} onRetry={onRetry} />;
    }
    if (loading) {
        return <EmptyState message={t('app.common.loading')} />;
    }
    if (items.length === 0) {
        return <EmptyState />;
    }
    return (
        <Box data-testid="recent-withdraws">
            {items.map((row) => (
                <Box
                    key={row.id}
                    sx={{
                        display: 'flex',
                        alignItems: 'center',
                        justifyContent: 'space-between',
                        py: 1,
                        borderBottom: '1px solid',
                        borderColor: 'divider',
                    }}
                >
                    <Box>
                        <Typography variant="body2" sx={{ fontWeight: 600 }}>
                            {row.user?.display_name || '#' + row.id}
                        </Typography>
                        <Typography variant="caption" color="text.secondary">
                            <JalaliDate date={row.date} />
                        </Typography>
                    </Box>
                    <Box sx={{ textAlign: 'center' }}>
                        <Typography variant="body2">
                            <Money value={row.amount} />
                        </Typography>
                    </Box>
                    <WithdrawStatusChip status={row.status} />
                </Box>
            ))}
        </Box>
    );
}

function TopRepresentatives({ rows, loading }) {
    const { t } = useTranslation();
    const columns = React.useMemo(
        () => [
            { field: 'display_name', headerName: t('app.representatives.displayName'), flex: 1, minWidth: 140 },
            {
                field: 'commissions_total',
                headerName: t('app.representatives.commissions'),
                width: 140,
                renderCell: (params) => <Money value={params.row?.metrics?.commissions_total ?? 0} />,
            },
            {
                field: 'remain_total',
                headerName: t('app.representatives.remain'),
                width: 140,
                renderCell: (params) => <Money value={params.row?.metrics?.remain ?? 0} />,
            },
        ],
        [t]
    );
    if (loading) {
        return null;
    }
    return (
        <Card variant="outlined">
            <CardContent>
                <Typography variant="h6" sx={{ mb: 2 }}>
                    {t('app.representatives.title')}
                </Typography>
                <DataTable
                    rows={rows.map((row) => ({ ...row, id: row.id, metrics: row.metrics }))}
                    columns={columns}
                    page={0}
                    pageSize={Math.min(10, rows.length || 10)}
                    total={rows.length}
                    height={340}
                />
            </CardContent>
        </Card>
    );
}

function normalise(error) {
    return {
        status: error?.status,
        message: error?.message,
        shape: error?.shape,
    };
}

export default Dashboard;
