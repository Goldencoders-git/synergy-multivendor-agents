/**
 * Representatives — list, financial metrics (PHP-computed), sell toggle and
 * docs-approve through the Phase 1 admin-ajax gates; drill-down adds the
 * verification badges and financial card.
 */

import React, { useMemo, useState } from 'react';
import { useTranslation } from 'react-i18next';
import { Link, useNavigate, useParams } from 'react-router-dom';
import Box from '@mui/material/Box';
import Button from '@mui/material/Button';
import Card from '@mui/material/Card';
import CardContent from '@mui/material/CardContent';
import Grid from '@mui/material/Grid';
import Typography from '@mui/material/Typography';
import ToggleOnIcon from '@mui/icons-material/ToggleOn';
import DoneAllIcon from '@mui/icons-material/DoneAll';
import {
    useListRepresentativesQuery,
    useFetchRepresentativeQuery,
} from '@api/rtk/smaAdminApi';
import { useRepresentativeActions } from '@hooks/useRepresentativeActions';
import { PageHeader } from '@components/PageHeader';
import { DataTable } from '@components/DataTable';
import { ConfirmDialog } from '@components/ConfirmDialog';
import {
    Money,
    JalaliDate,
    VerificationStatusChip,
    SellingChip,
    ErrorState,
} from '@components/Atom';

export function Representatives({ detailMode = false }) {
    const params = useParams();
    const userId = Number(params.userId || 0);
    if (detailMode && userId > 0) {
        return <RepresentativeDetail userId={userId} />;
    }
    return <RepresentativeList />;
}

export function RepresentativeList() {
    const { t } = useTranslation();
    const navigate = useNavigate();
    const [page, setPage] = useState(0);
    const [pageSize, setPageSize] = useState(10);
    const [search, setSearch] = useState('');
    const [pendingToggle, setPendingToggle] = useState(null);

    const { data, error, refetch, isFetching } = useListRepresentativesQuery({
        page: page + 1,
        per_page: pageSize,
        ...(search ? { search } : {}),
    });

    const { busy, toggleSelling, toggleDocsApprove } = useRepresentativeActions();

    const columns = useMemo(
        () => [
            { field: 'id', headerName: t('app.representatives.id'), width: 80 },
            {
                field: 'display_name',
                headerName: t('app.representatives.displayName'),
                flex: 1,
                minWidth: 160,
                renderCell: (params) => (
                    <Link
                        to={'/representatives/' + params.row.id}
                        style={{ color: 'inherit' }}
                    >
                        <strong>{params.row.display_name}</strong>
                    </Link>
                ),
            },
            { field: 'user_login', headerName: t('app.representatives.userLogin'), width: 140 },
            {
                field: 'selling',
                headerName: t('app.representatives.selling'),
                width: 120,
                renderCell: (params) => <SellingChip selling={Boolean(params.row.selling)} />,
            },
            {
                field: 'fully_verified',
                headerName: t('app.representatives.docs'),
                width: 140,
                renderCell: (params) => <VerificationStatusChip verifiedAll={Boolean(params.row.fully_verified)} />,
            },
            {
                field: 'commissions_total',
                headerName: t('app.representatives.commissions'),
                width: 130,
                renderCell: (params) => <Money value={params.row?.metrics?.commissions_total ?? 0} />,
            },
            {
                field: 'remain',
                headerName: t('app.representatives.remain'),
                width: 130,
                renderCell: (params) => <Money value={params.row?.metrics?.remain ?? 0} />,
            },
            {
                field: 'actions',
                headerName: t('app.common.actions'),
                sortable: false,
                width: 220,
                renderCell: (params) => (
                    <Box sx={{ display: 'flex', gap: 0.5 }}>
                        <Button
                            size="small"
                            variant="outlined"
                            startIcon={<ToggleOnIcon />}
                            onClick={() => setPendingToggle({ kind: 'selling', row: params.row })}
                        >
                            {t('app.representatives.toggleSelling')}
                        </Button>
                        <Button
                            size="small"
                            variant="text"
                            startIcon={<DoneAllIcon />}
                            onClick={() => setPendingToggle({ kind: 'docs', row: params.row })}
                        >
                            {t('app.representatives.toggleDocs')}
                        </Button>
                    </Box>
                ),
            },
        ],
        [t]
    );

    return (
        <Box>
            <PageHeader title={t('app.representatives.title')} subtitle={t('app.representatives.subtitle')} />

            <DataTable
                rows={data?.items ?? []}
                columns={columns}
                page={page}
                pageSize={pageSize}
                total={data?.total ?? 0}
                loading={isFetching}
                error={error ? { status: error.status, message: error.message } : null}
                onRetry={refetch}
                onPageChange={(next) => setPage(next)}
                onPageSizeChange={(next) => {
                    setPageSize(next);
                    setPage(0);
                }}
                height={620}
                emptyHint={t('app.representatives.subtitle')}
            />

            <ConfirmDialog
                open={Boolean(pendingToggle)}
                title={t('app.representatives.title')}
                message={
                    pendingToggle?.kind === 'docs'
                        ? t('app.representatives.confirmToggleDocs')
                        : t('app.representatives.confirmToggleSelling')
                }
                busy={busy}
                onClose={() => setPendingToggle(null)}
                onConfirm={async () => {
                    if (!pendingToggle) {
                        return;
                    }
                    const row = pendingToggle.row;
                    setPendingToggle(null);
                    if (pendingToggle.kind === 'docs') {
                        await toggleDocsApprove(row.id);
                    } else {
                        await toggleSelling(row.id);
                    }
                }}
            />
        </Box>
    );
}

export function RepresentativeDetail({ userId }) {
    const { t } = useTranslation();
    const navigate = useNavigate();
    const { data, error, refetch, isFetching } = useFetchRepresentativeQuery(userId);
    const { busy, toggleDocsApprove } = useRepresentativeActions();

    if (error) {
        return (
            <Box>
                <Button onClick={() => navigate('/representatives')} size="small">
                    {t('app.common.close')}
                </Button>
                <ErrorState error={{ status: error.status, message: error.message }} onRetry={refetch} />
            </Box>
        );
    }
    if (isFetching || !data) {
        return null;
    }

    return (
        <Box>
            <PageHeader
                title={t('app.representatives.detail') + ' — ' + (data.display_name || '#' + data.id)}
                actions={
                    <Button size="small" onClick={() => navigate('/representatives')}>
                        {t('app.common.close')}
                    </Button>
                }
            />

            <Grid container spacing={2}>
                <Grid item xs={12} md={6}>
                    <Card variant="outlined" sx={{ height: '100%' }}>
                        <CardContent>
                            <Typography variant="h6" sx={{ mb: 1 }}>
                                {t('app.representatives.personal')}
                            </Typography>
                            <InfoRow label={t('app.representatives.userLogin')} value={data.user_login} />
                            <InfoRow label={t('app.representatives.email')} value={data.user_email} />
                            <InfoRow
                                label={t('app.representatives.registered')}
                                value={<JalaliDate date={data.registered} />}
                            />
                            <InfoRow
                                label={t('app.representatives.selling')}
                                value={<SellingChip selling={Boolean(data.selling)} />}
                            />
                        </CardContent>
                    </Card>
                </Grid>
                <Grid item xs={12} md={6}>
                    <Card variant="outlined" sx={{ height: '100%' }}>
                        <CardContent>
                            <Typography variant="h6" sx={{ mb: 1 }}>
                                {t('app.representatives.docs')}
                            </Typography>
                            <InfoRow
                                label={t('app.representatives.personal')}
                                value={<VerificationStatusChip status={data.confirmations?.personal_verify_status} />}
                            />
                            <InfoRow
                                label={t('app.representatives.address')}
                                value={<VerificationStatusChip status={data.confirmations?.address_verify_status} />}
                            />
                            <InfoRow
                                label={t('app.representatives.company')}
                                value={<VerificationStatusChip status={data.confirmations?.company_verify_status} />}
                            />
                            <Button
                                size="small"
                                variant="outlined"
                                sx={{ mt: 2 }}
                                disabled={busy}
                                onClick={() => toggleDocsApprove(data.id)}
                            >
                                {t('app.representatives.toggleDocs')}
                            </Button>
                        </CardContent>
                    </Card>
                </Grid>
                <Grid item xs={12}>
                    <Card variant="outlined">
                        <CardContent>
                            <Typography variant="h6" sx={{ mb: 1 }}>
                                {t('reports.financial')}
                            </Typography>
                            <Grid container spacing={2}>
                                <InfoCell label={t('app.representatives.orders')} value={<Money value={data.metrics?.completed_orders ?? 0} />} />
                                <InfoCell label={t('app.representatives.commissions')} value={<Money value={data.metrics?.commissions_total ?? 0} />} />
                                <InfoCell label={t('app.representatives.withdraws')} value={<Money value={data.metrics?.withdraws_total ?? 0} />} />
                                <InfoCell label={t('app.representatives.remain')} value={<Money value={data.metrics?.remain ?? 0} />} />
                            </Grid>
                            <Button
                                component={Link}
                                to={'/commissions/orders?user_id=' + data.id}
                                size="small"
                                sx={{ mt: 2 }}
                            >
                                {t('app.representatives.ordersLink')}
                            </Button>
                        </CardContent>
                    </Card>
                </Grid>
            </Grid>
        </Box>
    );
}

function InfoRow({ label, value }) {
    return (
        <Box sx={{ display: 'flex', gap: 1, py: 0.5, borderBottom: '1px solid', borderColor: 'divider' }}>
            <Typography variant="body2" sx={{ minWidth: 110, color: 'text.secondary' }}>
                {label}:
            </Typography>
            <Typography variant="body2">{value}</Typography>
        </Box>
    );
}

function InfoCell({ label, value }) {
    return (
        <Grid item xs={12} sm={3}>
            <Typography variant="caption" color="text.secondary">
                {label}
            </Typography>
            <Typography variant="subtitle2" sx={{ fontWeight: 700 }}>
                {value}
            </Typography>
        </Grid>
    );
}

export default Representatives;
