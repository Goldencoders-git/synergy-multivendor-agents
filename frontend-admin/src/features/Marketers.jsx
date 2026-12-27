/**
 * Marketers — read-only Marketer administration (BIZ-D002/BIZ-D006…D015).
 *
 * Marketers are children of a Representative. Their enrollment, transfer and
 * level changes are three-party business operations owned by the
 * participant-facing services (BIZ-D006), so this screen lists the existing
 * records and performs no write. It never invents a Marketer and never
 * changes a parent relationship.
 */

import React, { useEffect, useMemo, useState } from 'react';
import { useTranslation } from 'react-i18next';
import Box from '@mui/material/Box';
import TextField from '@mui/material/TextField';
import Alert from '@mui/material/Alert';
import MenuItem from '@mui/material/MenuItem';
import { useSnackbar } from 'notistack';
import { useListMarketersQuery, useUpdateMarketerStatusMutation } from '@api/rtk/smaAdminApi';
import { extractErrorMessage } from '@api/errorMessage';
import { PageHeader } from '@components/PageHeader';
import { DataTable } from '@components/DataTable';
import { StatusChip } from '@components/Atom';

export function Marketers() {
    const { t } = useTranslation();
    const { enqueueSnackbar } = useSnackbar();
    const [search, setSearch] = useState('');
    const [debounced, setDebounced] = useState('');
    const [changeStatus] = useUpdateMarketerStatusMutation();

    useEffect(() => {
        const timer = setTimeout(() => setDebounced(search.trim()), 300);
        return () => clearTimeout(timer);
    }, [search]);

    const query = useListMarketersQuery({ search: debounced });
    const rows = query.data?.items ?? [];

    async function onStatus(row, next) {
        try {
            await changeStatus({ id: row.user_id, status: next }).unwrap();
            enqueueSnackbar(t('app.marketers.statusChanged'), { variant: 'success' });
        } catch (error) {
            enqueueSnackbar(extractErrorMessage(error, t('app.common.error')), { variant: 'error' });
        }
    }

    const columns = useMemo(
        () => [
            { field: 'user_id', headerName: t('app.principals.userId'), width: 90 },
            { field: 'display_name', headerName: t('app.representatives.displayName'), flex: 1, minWidth: 150 },
            { field: 'user_login', headerName: t('app.representatives.userLogin'), flex: 1, minWidth: 130 },
            {
                field: 'parent_name',
                headerName: t('app.marketers.parent'),
                flex: 1.2,
                minWidth: 150,
                valueGetter: (value, row) => (row.parent_name || (row.parent ? '#' + row.parent : '—')),
            },
            { field: 'level', headerName: t('app.marketers.level'), width: 110 },
            {
                field: 'status',
                headerName: t('app.withdraws.status'),
                width: 140,
                renderCell: (params) => (
                    <StatusChip
                        tone={params.row.status === 'active' ? 'success' : 'neutral'}
                        label={params.row.status || '—'}
                    />
                ),
            },
            {
                field: 'status_actions',
                headerName: t('app.common.actions'),
                width: 160,
                sortable: false,
                renderCell: (params) => (
                    <TextField
                        select
                        size="small"
                        value={params.row.status || 'pending'}
                        onChange={(event) => onStatus(params.row, event.target.value)}
                        inputProps={{ 'data-testid': 'marketers-status-' + params.row.user_id }}
                        sx={{ minWidth: 130 }}
                    >
                        {['pending', 'active', 'suspended', 'terminated'].map((key) => (
                            <MenuItem key={key} value={key}>
                                {t('app.agreements.status_' + key, { defaultValue: key })}
                            </MenuItem>
                        ))}
                    </TextField>
                ),
            },
        ],
        // eslint-disable-next-line react-hooks/exhaustive-deps
        [t]
    );

    return (
        <Box>
            <PageHeader
                title={t('app.marketers.title')}
                subtitle={t('app.marketers.subtitle')}
                actions={
                    <TextField
                        size="small"
                        label={t('app.common.search')}
                        value={search}
                        onChange={(event) => setSearch(event.target.value)}
                        sx={{ minWidth: 220 }}
                    />
                }
            />
            <Alert severity="info" sx={{ mb: 2 }}>
                {t('app.marketers.readOnly')}
            </Alert>
            <DataTable
                rows={rows.map((row) => ({ ...row, id: row.user_id }))}
                columns={columns}
                page={0}
                pageSize={Math.max(1, rows.length)}
                total={query.data?.total ?? 0}
                loading={query.isFetching}
                error={query.error ? { status: query.error.status, message: query.error.message } : null}
                onRetry={query.refetch}
                height={620}
                emptyHint={t('app.marketers.empty')}
            />
        </Box>
    );
}

export default Marketers;
