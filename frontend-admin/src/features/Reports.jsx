/**
 * Reports — charts built exclusively from the dashboard aggregates plus a
 * CSV export of the active table rows. No client-side financial math. No
 * fabricated series: if a metric lacks a backend definition it is omitted.
 */

import React, { useState } from 'react';
import { useTranslation } from 'react-i18next';
import Box from '@mui/material/Box';
import Card from '@mui/material/Card';
import CardContent from '@mui/material/CardContent';
import Typography from '@mui/material/Typography';
import Button from '@mui/material/Button';
import DownloadIcon from '@mui/icons-material/Download';
import { useFetchDashboardStatsQuery, useListRepresentativesQuery } from '@api/rtk/smaAdminApi';
import { PageHeader } from '@components/PageHeader';
import { ErrorState } from '@components/Atom';
import { exportCsv, WITHDRAW_STATUS } from '@utils/format';
import ReportsECharts from './ReportsECharts';

export function Reports() {
    const { t } = useTranslation();
    const stats = useFetchDashboardStatsQuery();
    const representatives = useListRepresentativesQuery({ page: 1, per_page: 100 });
    const [exported, setExported] = useState('');

    if (stats.error) {
        return <ErrorState error={{ status: stats.error.status, message: stats.error.message }} onRetry={stats.refetch} />;
    }

    const amounts = stats.data?.withdraws?.amounts ?? {};
    const counts = stats.data?.withdraws?.counts ?? {};
    const repRows = representatives.data?.items ?? [];

    const handleExport = () => {
        const rows = repRows.map((row) => ({
            id: row.id,
            display_name: row.display_name,
            user_login: row.user_login,
            selling: row.selling ? 'yes' : 'no',
            commissions_total: row.metrics?.commissions_total ?? 0,
            remain: row.metrics?.remain ?? 0,
        }));
        const ok = exportCsv(
            rows,
            [
                { key: 'id', label: t('app.representatives.id') },
                { key: 'display_name', label: t('app.representatives.displayName') },
                { key: 'user_login', label: t('app.representatives.userLogin') },
                { key: 'selling', label: t('app.representatives.selling') },
                { key: 'commissions_total', label: t('app.representatives.commissions') },
                { key: 'remain', label: t('app.representatives.remain') },
            ],
            'sma-representatives-report.csv'
        );
        setExported(ok ? t('app.common.savedSuccessfully') : t('app.common.noItems'));
    };

    return (
        <Box>
            <PageHeader
                title={t('app.reports.title')}
                subtitle={t('app.reports.subtitle')}
                actions={
                    <Button variant="outlined" startIcon={<DownloadIcon />} onClick={handleExport}>
                        {t('app.reports.downloadCsv')}
                    </Button>
                }
            />

            <Box sx={{ mb: 2 }}>
                <Typography variant="body2" color="text.secondary">
                    {t('app.reports.exportNote')}
                    {exported ? ' — ' + exported : ''}
                </Typography>
            </Box>

            <Box sx={{ display: 'flex', flexDirection: { xs: 'column', md: 'row' }, gap: 2 }}>
                <Card variant="outlined" sx={{ flexBasis: '50%' }}>
                    <CardContent>
                        <Typography variant="h6" sx={{ mb: 2 }}>
                            {t('app.reports.withdrawDistribution')}
                        </Typography>
                        <ReportsECharts
                            type="pie"
                            data={[1, 2, 3, 4].map((key) => ({
                                name: t(WITHDRAW_STATUS[key].label),
                                value: Number(amounts[key] ?? 0),
                                count: Number(counts[key] ?? 0),
                            }))}
                        />
                    </CardContent>
                </Card>
                <Card variant="outlined" sx={{ flexBasis: '50%' }}>
                    <CardContent>
                        <Typography variant="h6" sx={{ mb: 2 }}>
                            {t('app.reports.commissionByRepresentative')}
                        </Typography>
                        <ReportsECharts
                            type="bar"
                            data={repRows.map((row) => ({
                                name: row.display_name || row.user_login,
                                value: Number(row.metrics?.commissions_total ?? 0),
                            }))}
                        />
                    </CardContent>
                </Card>
            </Box>
        </Box>
    );
}

export default Reports;
