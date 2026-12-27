/**
 * Notifications administration (Phase 9; P9-ADM-01…04; §17.1).
 *
 * Principal-scoped, server-paged durable notification list with a detail
 * view exposing recipients, channel deliveries and safe retry. Every request
 * carries the validated Principal selection; the server re-resolves it and
 * enforces the explicit association + category restriction on every call.
 */

import React, { useMemo, useState } from 'react';
import { useTranslation } from 'react-i18next';
import { useSnackbar } from 'notistack';
import Box from '@mui/material/Box';
import Button from '@mui/material/Button';
import Dialog from '@mui/material/Dialog';
import DialogActions from '@mui/material/DialogActions';
import DialogContent from '@mui/material/DialogContent';
import DialogTitle from '@mui/material/DialogTitle';
import MenuItem from '@mui/material/MenuItem';
import TextField from '@mui/material/TextField';
import Typography from '@mui/material/Typography';
import CircularProgress from '@mui/material/CircularProgress';
import ReplayIcon from '@mui/icons-material/Replay';
import VisibilityIcon from '@mui/icons-material/Visibility';

import {
    useListNotificationsQuery,
    useFetchNotificationQuery,
    useFetchNotificationConfigQuery,
    useRetryNotificationDeliveryMutation,
} from '@api/rtk/smaAdminApi';
import { extractErrorMessage } from '@api/errorMessage';
import { PageHeader } from '@components/PageHeader';
import { DataTable } from '@components/DataTable';
import { EmptyState, StatusChip } from '@components/Atom';
import { formatJalaliDate } from '@utils/format';
import { categoryLabel, configLabel, localizedText, useNotificationPrincipal } from './notificationShared';

const STATUS_TONES = {
    active: 'success',
    archived: 'neutral',
    deleted: 'error',
};

export function Notifications() {
    const { t, i18n } = useTranslation();
    const { enqueueSnackbar } = useSnackbar();
    const { principalKey, hasPrincipal } = useNotificationPrincipal();

    const [page, setPage] = useState(0);
    const [pageSize, setPageSize] = useState(10);
    const [filters, setFilters] = useState({ category_key: '', importance_key: '', status: '', search: '' });
    const [detailId, setDetailId] = useState(0);

    const config = useFetchNotificationConfigQuery(
        { principal: principalKey },
        { skip: !hasPrincipal }
    );
    const list = useListNotificationsQuery(
        {
            principal: principalKey,
            page: page + 1,
            per_page: pageSize,
            ...(filters.category_key ? { category_key: filters.category_key } : {}),
            ...(filters.importance_key ? { importance_key: filters.importance_key } : {}),
            ...(filters.status ? { status: filters.status } : {}),
            ...(filters.search ? { search: filters.search } : {}),
        },
        { skip: !hasPrincipal }
    );
    const detail = useFetchNotificationQuery(
        { principal: principalKey, id: detailId },
        { skip: !hasPrincipal || detailId < 1 }
    );
    const [retryDelivery, retryState] = useRetryNotificationDeliveryMutation();

    const categories = useMemo(() => config.data?.categories ?? [], [config.data]);
    const importance = useMemo(() => config.data?.importance ?? [], [config.data]);

    const language = i18n.language;

    const columns = useMemo(
        () => [
            { field: 'id', headerName: t('app.notifications.id'), width: 80 },
            {
                field: 'title',
                headerName: t('app.notifications.titleColumn'),
                flex: 1,
                minWidth: 220,
                valueGetter: (value, row) => localizedText(row, language).title,
            },
            {
                field: 'category_key',
                headerName: t('app.notifications.category'),
                width: 150,
                valueGetter: (value, row) => categoryLabel(categories, row.category_key, language),
            },
            {
                field: 'importance_key',
                headerName: t('app.notifications.importance'),
                width: 130,
                valueGetter: (value, row) => configLabel(importance, row.importance_key, language),
            },
            {
                field: 'status',
                headerName: t('app.notifications.status'),
                width: 120,
                renderCell: (params) => (
                    <StatusChip
                        tone={STATUS_TONES[params.row.status] || 'neutral'}
                        label={t('app.notifications.status_' + params.row.status, { defaultValue: params.row.status })}
                    />
                ),
            },
            {
                field: 'recipient_count',
                headerName: t('app.notifications.recipients'),
                width: 110,
                type: 'number',
            },
            {
                field: 'delivery_count',
                headerName: t('app.notifications.deliveries'),
                width: 110,
                type: 'number',
            },
            {
                field: 'created_at',
                headerName: t('app.notifications.created'),
                width: 190,
                valueGetter: (value, row) => formatJalaliDate(row.created_at),
            },
            {
                field: 'actions',
                headerName: t('app.common.actions'),
                sortable: false,
                width: 120,
                renderCell: (params) => (
                    <Button
                        size="small"
                        variant="outlined"
                        startIcon={<VisibilityIcon />}
                        onClick={() => setDetailId(Number(params.row.id))}
                    >
                        {t('app.common.view')}
                    </Button>
                ),
            },
        ],
        [t, language, categories, importance]
    );

    const handleRetry = async (deliveryId) => {
        try {
            await retryDelivery({ principal: principalKey, id: deliveryId }).unwrap();
            enqueueSnackbar(t('app.notifications.retryQueued'), { variant: 'success' });
            detail.refetch();
        } catch (error) {
            enqueueSnackbar(extractErrorMessage(error, t('app.common.error')), { variant: 'error' });
        }
    };

    if (!hasPrincipal) {
        return (
            <Box>
                <PageHeader title={t('app.notifications.title')} subtitle={t('app.notifications.subtitle')} />
                <EmptyState
                    message={t('app.notifications.selectPrincipal')}
                    hint={t('app.notifications.selectPrincipalHint')}
                />
            </Box>
        );
    }

    const detailData = detail.data;
    const notification = detailData?.notification;

    return (
        <Box>
            <PageHeader title={t('app.notifications.title')} subtitle={t('app.notifications.subtitle')} />

            <Box sx={{ display: 'flex', flexWrap: 'wrap', gap: 1.5, mb: 2 }}>
                <TextField
                    select
                    size="small"
                    label={t('app.notifications.category')}
                    value={filters.category_key}
                    onChange={(event) => {
                        setFilters((prev) => ({ ...prev, category_key: event.target.value }));
                        setPage(0);
                    }}
                    sx={{ minWidth: 170 }}
                >
                    <MenuItem value="">{t('app.common.all')}</MenuItem>
                    {categories.map((row) => (
                        <MenuItem key={row.category_key} value={row.category_key}>
                            {categoryLabel(categories, row.category_key, language)}
                        </MenuItem>
                    ))}
                </TextField>
                <TextField
                    select
                    size="small"
                    label={t('app.notifications.importance')}
                    value={filters.importance_key}
                    onChange={(event) => {
                        setFilters((prev) => ({ ...prev, importance_key: event.target.value }));
                        setPage(0);
                    }}
                    sx={{ minWidth: 160 }}
                >
                    <MenuItem value="">{t('app.common.all')}</MenuItem>
                    {importance.map((row) => (
                        <MenuItem key={row.level_key} value={row.level_key}>
                            {configLabel(importance, row.level_key, language)}
                        </MenuItem>
                    ))}
                </TextField>
                <TextField
                    select
                    size="small"
                    label={t('app.notifications.status')}
                    value={filters.status}
                    onChange={(event) => {
                        setFilters((prev) => ({ ...prev, status: event.target.value }));
                        setPage(0);
                    }}
                    sx={{ minWidth: 150 }}
                >
                    <MenuItem value="">{t('app.common.all')}</MenuItem>
                    <MenuItem value="active">{t('app.notifications.status_active')}</MenuItem>
                    <MenuItem value="archived">{t('app.notifications.status_archived')}</MenuItem>
                    <MenuItem value="deleted">{t('app.notifications.status_deleted')}</MenuItem>
                </TextField>
                <TextField
                    size="small"
                    label={t('app.common.search')}
                    value={filters.search}
                    onChange={(event) => {
                        setFilters((prev) => ({ ...prev, search: event.target.value }));
                        setPage(0);
                    }}
                    sx={{ minWidth: 220 }}
                />
            </Box>

            <DataTable
                rows={list.data?.items ?? []}
                columns={columns}
                page={page}
                pageSize={pageSize}
                total={list.data?.total ?? 0}
                loading={list.isFetching}
                error={list.error ? { status: list.error.status, message: list.error.message } : null}
                onRetry={list.refetch}
                onPageChange={setPage}
                onPageSizeChange={(next) => {
                    setPageSize(next);
                    setPage(0);
                }}
                emptyHint={t('app.notifications.empty')}
                height={600}
            />

            <Dialog open={Boolean(detailId)} onClose={() => setDetailId(0)} maxWidth="md" fullWidth>
                <DialogTitle>{t('app.notifications.detail')}</DialogTitle>
                <DialogContent>
                    {detail.isLoading ? (
                        <Box sx={{ py: 4, textAlign: 'center' }}>
                            <CircularProgress size={24} />
                        </Box>
                    ) : null}

                    {detail.error ? (
                        <Typography color="error" sx={{ py: 2 }}>
                            {extractErrorMessage(detail.error, t('app.common.error'))}
                        </Typography>
                    ) : null}

                    {notification ? (
                        <Box sx={{ display: 'flex', flexDirection: 'column', gap: 2, pt: 1 }}>
                            <Box>
                                <Typography variant="h6">{localizedText(notification, language).title}</Typography>
                                <Typography variant="body2" color="text.secondary" sx={{ whiteSpace: 'pre-wrap', mt: 0.5 }}>
                                    {localizedText(notification, language).body}
                                </Typography>
                                <Typography variant="caption" color="text.disabled" sx={{ display: 'block', mt: 1 }}>
                                    {t('app.notifications.created')}: {formatJalaliDate(notification.created_at)}
                                </Typography>
                            </Box>

                            <Box>
                                <Typography variant="subtitle2" sx={{ mb: 0.5 }}>
                                    {t('app.notifications.recipients')}
                                </Typography>
                                {(detailData.recipients ?? []).length === 0 ? (
                                    <Typography variant="body2" color="text.secondary">
                                        {t('app.common.noItems')}
                                    </Typography>
                                ) : (
                                    <Box component="table" sx={{ width: '100%', borderCollapse: 'collapse' }}>
                                        <Box component="thead">
                                            <Box component="tr">
                                                <Box component="th" sx={{ textAlign: 'start', py: 0.5 }}>{t('app.notifications.userId')}</Box>
                                                <Box component="th" sx={{ textAlign: 'start', py: 0.5 }}>{t('app.notifications.audience')}</Box>
                                                <Box component="th" sx={{ textAlign: 'start', py: 0.5 }}>{t('app.notifications.readState')}</Box>
                                            </Box>
                                        </Box>
                                        <Box component="tbody">
                                            {detailData.recipients.map((row) => (
                                                <Box component="tr" key={row.id}>
                                                    <Box component="td" sx={{ py: 0.5 }}>{row.user_id}</Box>
                                                    <Box component="td" sx={{ py: 0.5 }}>{row.audience}</Box>
                                                    <Box component="td" sx={{ py: 0.5 }}>
                                                        {row.read ? t('app.notifications.read') : t('app.notifications.unread')}
                                                    </Box>
                                                </Box>
                                            ))}
                                        </Box>
                                    </Box>
                                )}
                            </Box>

                            <Box>
                                <Typography variant="subtitle2" sx={{ mb: 0.5 }}>
                                    {t('app.notifications.deliveries')}
                                </Typography>
                                {(detailData.deliveries ?? []).length === 0 ? (
                                    <Typography variant="body2" color="text.secondary">
                                        {t('app.common.noItems')}
                                    </Typography>
                                ) : (
                                    <Box sx={{ display: 'flex', flexDirection: 'column', gap: 1 }}>
                                        {detailData.deliveries.map((row) => (
                                            <Box
                                                key={row.id}
                                                sx={{
                                                    border: '1px solid',
                                                    borderColor: 'divider',
                                                    borderRadius: 1,
                                                    p: 1,
                                                    display: 'flex',
                                                    flexWrap: 'wrap',
                                                    gap: 1,
                                                    alignItems: 'center',
                                                }}
                                            >
                                                <Typography variant="body2" sx={{ minWidth: 90 }}>{row.channel}</Typography>
                                                <StatusChip
                                                    tone={row.status === 'delivered' ? 'success' : row.status === 'failed' ? 'error' : 'warning'}
                                                    label={t('app.notifications.delivery_' + row.status, { defaultValue: row.status })}
                                                />
                                                <Typography variant="caption" color="text.secondary">
                                                    {t('app.notifications.attempts', { used: row.attempt_count, max: row.max_attempts })}
                                                </Typography>
                                                {row.error_code ? (
                                                    <Typography variant="caption" color="error">
                                                        {row.error_code}
                                                    </Typography>
                                                ) : null}
                                                {row.status !== 'delivered' ? (
                                                    <Button
                                                        size="small"
                                                        variant="outlined"
                                                        startIcon={<ReplayIcon />}
                                                        disabled={retryState.isLoading}
                                                        onClick={() => handleRetry(row.id)}
                                                    >
                                                        {t('app.notifications.retry')}
                                                    </Button>
                                                ) : null}
                                            </Box>
                                        ))}
                                    </Box>
                                )}
                            </Box>
                        </Box>
                    ) : null}
                </DialogContent>
                <DialogActions>
                    <Button onClick={() => setDetailId(0)}>{t('app.common.close')}</Button>
                </DialogActions>
            </Dialog>
        </Box>
    );
}

export default Notifications;
