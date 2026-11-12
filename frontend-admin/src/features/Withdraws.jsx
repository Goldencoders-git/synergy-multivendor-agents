/**
 * Withdraws — server-paged list using the REAL meta key contract (the new
 * /withdraws endpoint; the legacy screen filter bug documented as C7 is not
 * replicated). Status writes go through POST /withdraws/{id}/status with the
 * strictly whitelisted 1..4 vocabulary + a confirmation dialog (financial).
 */

import React, { useMemo, useState } from 'react';
import { useTranslation } from 'react-i18next';
import Box from '@mui/material/Box';
import Button from '@mui/material/Button';
import TextField from '@mui/material/TextField';
import MenuItem from '@mui/material/MenuItem';
import EditIcon from '@mui/icons-material/Edit';
import { useListWithdrawsQuery, useSetWithdrawStatusMutation } from '@api/rtk/smaAdminApi';
import { extractErrorMessage } from '@api/errorMessage';
import { useSnackbar } from 'notistack';
import { PageHeader } from '@components/PageHeader';
import { DataTable } from '@components/DataTable';
import { ConfirmDialog } from '@components/ConfirmDialog';
import { Money, JalaliDate, WithdrawStatusChip } from '@components/Atom';
import { WITHDRAW_STATUS } from '@utils/format';

const STATUS_OPTIONS = [1, 2, 3, 4];

export function Withdraws() {
    const { t } = useTranslation();
    const { enqueueSnackbar } = useSnackbar();
    const [page, setPage] = useState(0);
    const [pageSize, setPageSize] = useState(10);
    const [statusFilter, setStatusFilter] = useState(0);
    const [pendingChange, setPendingChange] = useState(null);
    /* nextStatus lives in component state — the dialog select never mutates
     * the RTK-cached row (the store object is frozen in dev; the old
     * `row.nextStatus = ...` write threw TypeErrors once the dialog became
     * reachable). Seeded with the current server status; the write stays
     * within the strict 1..4 vocabulary either way. */
    const [nextStatus, setNextStatus] = useState(null);

    const query = useListWithdrawsQuery({
        page: page + 1,
        per_page: pageSize,
        ...(statusFilter > 0 ? { status: statusFilter } : {}),
    });
    const [setStatus, { isLoading: saving }] = useSetWithdrawStatusMutation();

    const columns = useMemo(
        () => [
            { field: 'id', headerName: t('app.withdraws.id'), width: 90 },
            {
                field: 'date',
                headerName: t('app.withdraws.date'),
                width: 190,
                renderCell: (params) => <JalaliDate date={params.row.date} />,
            },
            {
                field: 'user',
                headerName: t('app.withdraws.user'),
                flex: 1,
                minWidth: 150,
                /* MUI X v8 signature: (value, row, column, apiRef) — the
                 * legacy single-object valueGetter(params) crashed the whole
                 * screen (phase-3 D-2). */
                valueGetter: (value, row) => (row && row.user ? row.user.display_name || '' : ''),
            },
            {
                field: 'amount',
                headerName: t('app.withdraws.amount'),
                width: 150,
                renderCell: (params) => <Money value={params.row.amount} />,
            },
            {
                field: 'status',
                headerName: t('app.withdraws.status'),
                width: 140,
                renderCell: (params) => <WithdrawStatusChip status={params.row.status} />,
            },
            {
                field: 'description',
                headerName: t('app.withdraws.description'),
                flex: 1,
                minWidth: 180,
            },
            {
                field: 'actions',
                headerName: t('app.common.actions'),
                sortable: false,
                width: 170,
                renderCell: (params) => (
                    <Box>
                        <Button
                            size="small"
                            variant="outlined"
                            startIcon={<EditIcon />}
                            onClick={() => {
                                setPendingChange(params.row);
                                setNextStatus(params.row.status);
                            }}
                        >
                            {t('app.withdraws.changeStatus')}
                        </Button>
                    </Box>
                ),
            },
        ],
        [t]
    );

    return (
        <Box>
            <PageHeader
                title={t('app.withdraws.title')}
                subtitle={t('app.withdraws.subtitle')}
                actions={
                    <TextField
                        select
                        size="small"
                        label={t('app.common.filter')}
                        value={statusFilter}
                        onChange={(event) => {
                            setStatusFilter(Number(event.target.value));
                            setPage(0);
                        }}
                        sx={{ minWidth: 160 }}
                    >
                        <MenuItem value={0}>{t('app.common.all')}</MenuItem>
                        {STATUS_OPTIONS.map((key) => (
                            <MenuItem key={key} value={key}>
                                {t(WITHDRAW_STATUS[key].label)}
                            </MenuItem>
                        ))}
                    </TextField>
                }
            />

            <DataTable
                rows={query.data?.items ?? []}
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
                height={620}
            />

            <ConfirmDialog
                open={Boolean(pendingChange)}
                title={t('app.withdraws.changeStatus')}
                busy={saving && pendingChange}
                onClose={() => setPendingChange(null)}
                onConfirm={async () => {
                    const row = pendingChange;
                    setPendingChange(null);
                    try {
                        await setStatus({ id: Number(row.id), status: Number(nextStatus !== null ? nextStatus : row.status) }).unwrap();
                        enqueueSnackbar(t('app.common.savedSuccessfully'), { variant: 'success' });
                    } catch (error) {
                        // normalized server message wins (see @api/errorMessage)
                        enqueueSnackbar(extractErrorMessage(error, t('app.common.error')), { variant: 'error' });
                    }
                }}
            >
                {pendingChange ? (
                    <Box sx={{ display: 'flex', gap: 2, mt: 1 }}>
                        <WithdrawStatusChip status={pendingChange.status} />
                        <TextField
                            select
                            size="small"
                            fullWidth
                            label={t('app.withdraws.status')}
                            defaultValue={pendingChange.status}
                            onChange={(event) => {
                                setNextStatus(Number(event.target.value));
                            }}
                        >
                            {STATUS_OPTIONS.map((key) => (
                                <MenuItem key={key} value={key}>
                                    {t(WITHDRAW_STATUS[key].label)}
                                </MenuItem>
                            ))}
                        </TextField>
                    </Box>
                ) : null}
            </ConfirmDialog>
        </Box>
    );
}

export default Withdraws;
