/**
 * Administration audit — READ ONLY.
 *
 * The screen projects the audit trail that the Principal services already
 * write (`{prefix}sma_principal_audit`). It never creates, edits or deletes a
 * record, and it never fills a gap with a synthesised event: when a family of
 * administrative actions has no durable audit model, the coverage notice says
 * so instead of showing an empty table as if nothing happened.
 */

import React, { useMemo, useState } from 'react';
import { useTranslation } from 'react-i18next';
import Box from '@mui/material/Box';
import TextField from '@mui/material/TextField';
import MenuItem from '@mui/material/MenuItem';
import Alert from '@mui/material/Alert';
import Typography from '@mui/material/Typography';
import { useListAuditTrailQuery } from '@api/rtk/smaAdminApi';
import { PageHeader } from '@components/PageHeader';
import { DataTable } from '@components/DataTable';
import { StatusChip } from '@components/Atom';
import { formatJalaliDate } from '@utils/format';

export function Audit() {
    const { t } = useTranslation();
    const [page, setPage] = useState(0);
    const [pageSize, setPageSize] = useState(25);
    const [action, setAction] = useState('');
    const [principal, setPrincipal] = useState('');

    const query = useListAuditTrailQuery({
        page: page + 1,
        per_page: pageSize,
        ...(action ? { action } : {}),
        ...(principal ? { principal: Number(principal) } : {}),
    });

    const rows = query.data?.items ?? [];
    const coverage = query.data?.coverage;
    const actions = query.data?.actions ?? [];

    const columns = useMemo(
        () => [
            { field: 'id', headerName: t('app.common.id'), width: 80 },
            {
                field: 'created_at',
                headerName: t('app.audit.timestamp'),
                width: 190,
                renderCell: (params) => (
                    <span>
                        {params.row.created_at
                            ? formatJalaliDate(params.row.created_at.replace(' ', 'T') + '+00:00')
                            : '—'}
                    </span>
                ),
            },
            {
                field: 'action',
                headerName: t('app.audit.action'),
                width: 220,
                renderCell: (params) => <StatusChip tone="info" label={params.row.action || '—'} />,
            },
            {
                field: 'actor_name',
                headerName: t('app.audit.actor'),
                flex: 1,
                minWidth: 160,
                valueGetter: (value, row) =>
                    row.actor_name || (row.actor_id ? '#' + row.actor_id : t('app.audit.system')),
            },
            {
                field: 'principal_id',
                headerName: t('app.audit.principal'),
                width: 130,
                renderCell: (params) => <span>#{params.row.principal_id || 0}</span>,
            },
            {
                field: 'target',
                headerName: t('app.audit.target'),
                flex: 1.2,
                minWidth: 200,
                sortable: false,
                valueGetter: (value, row) => {
                    const detail = row.detail || {};
                    return detail.key || detail.type || '—';
                },
            },
            {
                field: 'detail',
                headerName: t('app.audit.detail'),
                flex: 1.4,
                minWidth: 220,
                sortable: false,
                renderCell: (params) => (
                    <Typography variant="caption" color="text.secondary" noWrap sx={{ maxWidth: 340 }}>
                        {Object.keys(params.row.detail || {}).length > 0
                            ? JSON.stringify(params.row.detail)
                            : '—'}
                    </Typography>
                ),
            },
        ],
        [t]
    );

    return (
        <Box>
            <PageHeader
                title={t('app.audit.title')}
                subtitle={t('app.audit.subtitle')}
                actions={
                    <Box sx={{ display: 'flex', gap: 1, flexWrap: 'wrap' }}>
                        <TextField
                            select
                            size="small"
                            label={t('app.audit.action')}
                            value={action}
                            onChange={(event) => {
                                setAction(event.target.value);
                                setPage(0);
                            }}
                            sx={{ minWidth: 200 }}
                        >
                            <MenuItem value="">{t('app.common.all')}</MenuItem>
                            {actions.map((value) => (
                                <MenuItem key={value} value={value}>
                                    {value}
                                </MenuItem>
                            ))}
                        </TextField>
                        <TextField
                            size="small"
                            label={t('app.audit.principalId')}
                            value={principal}
                            onChange={(event) => {
                                setPrincipal(event.target.value.replace(/[^0-9]/g, ''));
                                setPage(0);
                            }}
                            inputProps={{ inputMode: 'numeric' }}
                            sx={{ width: 160 }}
                        />
                    </Box>
                }
            />

            <Alert severity="info" sx={{ mb: 2 }}>
                {t('app.audit.readOnly')}
            </Alert>

            {coverage ? (
                <Alert severity="warning" sx={{ mb: 2 }}>
                    {t('app.audit.coverage', {
                        covered: t('app.audit.coveragePrincipal'),
                        missing: t('app.audit.coverageMissing'),
                    })}
                </Alert>
            ) : null}

            <DataTable
                rows={rows}
                columns={columns}
                page={page}
                pageSize={pageSize}
                total={query.data?.total ?? 0}
                loading={query.isFetching}
                error={query.error ? { status: query.error.status, message: query.error.message } : null}
                onRetry={query.refetch}
                onPageChange={setPage}
                onPageSizeChange={(next) => {
                    setPageSize(next);
                    setPage(0);
                }}
                height={600}
                emptyHint={t('app.audit.empty')}
            />
        </Box>
    );
}

export default Audit;
