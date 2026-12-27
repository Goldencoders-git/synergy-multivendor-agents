/**
 * Notification analytics and audit (Phase 9; P9-ANL / P9-AUD; §17.1).
 *
 * Aggregates, CSV export and the tamper-evident audit chain are all produced
 * server-side. The client renders the returned totals verbatim and verifies
 * nothing locally.
 */

import React, { useMemo, useState } from 'react';
import { useTranslation } from 'react-i18next';
import { useSnackbar } from 'notistack';
import Box from '@mui/material/Box';
import Button from '@mui/material/Button';
import Card from '@mui/material/Card';
import CardContent from '@mui/material/CardContent';
import CircularProgress from '@mui/material/CircularProgress';
import Typography from '@mui/material/Typography';
import DownloadIcon from '@mui/icons-material/Download';
import VerifiedUserIcon from '@mui/icons-material/VerifiedUser';

import {
    useFetchNotificationAnalyticsQuery,
    useLazyExportNotificationAnalyticsQuery,
    useFetchNotificationAuditQuery,
    useVerifyNotificationAuditQuery,
} from '@api/rtk/smaAdminApi';
import { extractErrorMessage } from '@api/errorMessage';
import { PageHeader } from '@components/PageHeader';
import { EmptyState, StatusChip } from '@components/Atom';
import { formatJalaliDate } from '@utils/format';
import { useNotificationPrincipal } from './notificationShared';

function SummaryCard({ label, value }) {
    return (
        <Card variant="outlined" sx={{ flex: '1 1 160px', minWidth: 160 }}>
            <CardContent>
                <Typography variant="body2" color="text.secondary">
                    {label}
                </Typography>
                <Typography variant="h5" sx={{ mt: 0.5 }}>
                    {Number(value) || 0}
                </Typography>
            </CardContent>
        </Card>
    );
}

function Breakdown({ title, rows }) {
    const entries = Object.entries(rows || {});
    return (
        <Box sx={{ mb: 2 }}>
            <Typography variant="subtitle2" sx={{ mb: 0.5 }}>
                {title}
            </Typography>
            {entries.length === 0 ? (
                <Typography variant="body2" color="text.secondary">
                    —
                </Typography>
            ) : (
                <Box component="table" sx={{ width: '100%', borderCollapse: 'collapse' }}>
                    <Box component="tbody">
                        {entries.map(([key, value]) => (
                            <Box component="tr" key={key}>
                                <Box component="td" sx={{ py: 0.5 }}>{key}</Box>
                                <Box component="td" sx={{ py: 0.5, textAlign: 'end' }}>{Number(value) || 0}</Box>
                            </Box>
                        ))}
                    </Box>
                </Box>
            )}
        </Box>
    );
}

export function NotificationAnalytics() {
    const { t } = useTranslation();
    const { enqueueSnackbar } = useSnackbar();
    const { principalKey, hasPrincipal } = useNotificationPrincipal();

    const analytics = useFetchNotificationAnalyticsQuery({ principal: principalKey }, { skip: !hasPrincipal });
    const audit = useFetchNotificationAuditQuery(
        { principal: principalKey, page: 1, per_page: 25 },
        { skip: !hasPrincipal }
    );
    const verify = useVerifyNotificationAuditQuery(
        { principal: principalKey },
        { skip: !hasPrincipal }
    );
    // Export is a QUERY endpoint (`GET /notifications/analytics/export`). The
    // lazy trigger is what makes it truly on-demand: an eager useQuery
    // auto-fetches on mount (AUD-01), which issued the CSV twice before any
    // click. Nothing is requested until handleExport runs.
    const [triggerExport, exportState] = useLazyExportNotificationAnalyticsQuery();

    const [downloading, setDownloading] = useState(false);

    const data = analytics.data;

    const handleExport = async () => {
        setDownloading(true);
        try {
            const outcome = await triggerExport({ principal: principalKey });
            if (outcome && outcome.error) {
                throw outcome.error;
            }
            const result = outcome && outcome.data ? outcome.data : null;
            if (result && typeof result.content === 'string') {
                const blob = new Blob([result.content], { type: 'text/csv;charset=utf-8' });
                const url = URL.createObjectURL(blob);
                const link = document.createElement('a');
                link.href = url;
                link.download = result.filename || 'notifications.csv';
                document.body.appendChild(link);
                link.click();
                document.body.removeChild(link);
                URL.revokeObjectURL(url);
            }
        } catch (error) {
            enqueueSnackbar(extractErrorMessage(error, t('app.common.error')), { variant: 'error' });
        } finally {
            setDownloading(false);
        }
    };

    const channelRows = useMemo(() => {
        const channels = data?.channels ?? {};
        return Object.entries(channels).map(([channel, values]) => ({ channel, ...values }));
    }, [data]);

    if (!hasPrincipal) {
        return (
            <Box>
                <PageHeader title={t('app.notifications.analyticsTitle')} subtitle={t('app.notifications.analyticsSubtitle')} />
                <EmptyState message={t('app.notifications.selectPrincipal')} hint={t('app.notifications.selectPrincipalHint')} />
            </Box>
        );
    }

    const verifyResult = verify.data;
    const chainOk = verifyResult && (verifyResult.ok === true || verifyResult.valid === true);

    return (
        <Box>
            <PageHeader
                title={t('app.notifications.analyticsTitle')}
                subtitle={t('app.notifications.analyticsSubtitle')}
                actions={
                    <Button
                        variant="outlined"
                        startIcon={<DownloadIcon />}
                        onClick={handleExport}
                        disabled={downloading || exportState.isFetching}
                    >
                        {t('app.notifications.exportCsv')}
                    </Button>
                }
            />

            {analytics.isLoading ? (
                <Box sx={{ py: 6, textAlign: 'center' }}>
                    <CircularProgress size={24} />
                </Box>
            ) : null}

            {analytics.error ? (
                <Typography color="error" sx={{ py: 2 }}>
                    {extractErrorMessage(analytics.error, t('app.common.error'))}
                </Typography>
            ) : null}

            {data ? (
                <>
                    <Box sx={{ display: 'flex', flexWrap: 'wrap', gap: 2, mb: 3 }}>
                        <SummaryCard label={t('app.notifications.generated')} value={data.generated} />
                        <SummaryCard label={t('app.notifications.delivered')} value={data.delivered} />
                        <SummaryCard label={t('app.notifications.failed')} value={data.failed} />
                        <SummaryCard label={t('app.notifications.read')} value={data.read} />
                        <SummaryCard label={t('app.notifications.unread')} value={data.unread} />
                        <SummaryCard label={t('app.notifications.actionsCount')} value={data.actions} />
                    </Box>

                    <Box sx={{ display: 'flex', flexWrap: 'wrap', gap: 3 }}>
                        <Box sx={{ flex: '1 1 260px' }}>
                            <Breakdown title={t('app.notifications.byCategory')} rows={data.by_category} />
                            <Breakdown title={t('app.notifications.byImportance')} rows={data.by_importance} />
                            <Breakdown title={t('app.notifications.byImpact')} rows={data.by_impact} />
                        </Box>
                        <Box sx={{ flex: '1 1 260px' }}>
                            <Typography variant="subtitle2" sx={{ mb: 0.5 }}>{t('app.notifications.byChannel')}</Typography>
                            {channelRows.length === 0 ? (
                                <Typography variant="body2" color="text.secondary">—</Typography>
                            ) : (
                                <Box component="table" sx={{ width: '100%', borderCollapse: 'collapse' }}>
                                    <Box component="thead">
                                        <Box component="tr">
                                            <Box component="th" sx={{ textAlign: 'start', py: 0.5 }}>{t('app.notifications.channel')}</Box>
                                            <Box component="th" sx={{ textAlign: 'end', py: 0.5 }}>{t('app.notifications.delivered')}</Box>
                                            <Box component="th" sx={{ textAlign: 'end', py: 0.5 }}>{t('app.notifications.failed')}</Box>
                                            <Box component="th" sx={{ textAlign: 'end', py: 0.5 }}>{t('app.notifications.pending')}</Box>
                                        </Box>
                                    </Box>
                                    <Box component="tbody">
                                        {channelRows.map((row) => (
                                            <Box component="tr" key={row.channel}>
                                                <Box component="td" sx={{ py: 0.5 }}>{row.channel}</Box>
                                                <Box component="td" sx={{ py: 0.5, textAlign: 'end' }}>{Number(row.delivered) || 0}</Box>
                                                <Box component="td" sx={{ py: 0.5, textAlign: 'end' }}>{Number(row.failed) || 0}</Box>
                                                <Box component="td" sx={{ py: 0.5, textAlign: 'end' }}>{Number(row.pending) || 0}</Box>
                                            </Box>
                                        ))}
                                    </Box>
                                </Box>
                            )}
                            <Breakdown title={t('app.notifications.errors')} rows={data.errors} />
                        </Box>
                    </Box>
                </>
            ) : null}

            <Card variant="outlined" sx={{ mt: 3 }}>
                <CardContent>
                    <Box sx={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', flexWrap: 'wrap', gap: 1, mb: 1 }}>
                        <Typography variant="h6">{t('app.notifications.auditTitle')}</Typography>
                        <Box sx={{ display: 'flex', alignItems: 'center', gap: 1 }}>
                            {verifyResult ? (
                                <StatusChip
                                    tone={chainOk ? 'success' : 'error'}
                                    label={chainOk ? t('app.notifications.auditVerified') : t('app.notifications.auditBroken')}
                                />
                            ) : null}
                            <Button
                                size="small"
                                variant="outlined"
                                startIcon={<VerifiedUserIcon />}
                                onClick={() => verify.refetch()}
                                disabled={verify.isFetching}
                            >
                                {t('app.notifications.verifyAudit')}
                            </Button>
                        </Box>
                    </Box>

                    {(audit.data?.items ?? []).length === 0 ? (
                        <Typography variant="body2" color="text.secondary">
                            {t('app.common.noItems')}
                        </Typography>
                    ) : (
                        <Box sx={{ maxHeight: 320, overflow: 'auto' }}>
                            <Box component="table" sx={{ width: '100%', borderCollapse: 'collapse' }}>
                                <Box component="thead">
                                    <Box component="tr">
                                        <Box component="th" sx={{ textAlign: 'start', py: 0.5 }}>{t('app.notifications.auditEvent')}</Box>
                                        <Box component="th" sx={{ textAlign: 'start', py: 0.5 }}>{t('app.notifications.auditActor')}</Box>
                                        <Box component="th" sx={{ textAlign: 'start', py: 0.5 }}>{t('app.notifications.auditNotification')}</Box>
                                        <Box component="th" sx={{ textAlign: 'start', py: 0.5 }}>{t('app.notifications.created')}</Box>
                                    </Box>
                                </Box>
                                <Box component="tbody">
                                    {(audit.data?.items ?? []).map((row) => (
                                        <Box component="tr" key={row.id}>
                                            <Box component="td" sx={{ py: 0.5 }}>{row.event_type}</Box>
                                            <Box component="td" sx={{ py: 0.5 }}>{row.actor_id || '—'}</Box>
                                            <Box component="td" sx={{ py: 0.5 }}>{row.notification_id || '—'}</Box>
                                            <Box component="td" sx={{ py: 0.5 }}>{formatJalaliDate(row.created_at)}</Box>
                                        </Box>
                                    ))}
                                </Box>
                            </Box>
                        </Box>
                    )}
                </CardContent>
            </Card>
        </Box>
    );
}

export default NotificationAnalytics;
