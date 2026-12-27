/**
 * Withdraws — server-paged list using the REAL meta key contract (the new
 * /withdraws endpoint; the legacy screen filter bug documented as C7 is not
 * replicated). Status writes go through POST /withdraws/{id}/status with the
 * strictly whitelisted 1..4 vocabulary + a confirmation dialog (financial).
 *
 * PO-WITHDRAWAL-01: the administrator DECIDES a request (approve / reject).
 * The amount, the owner, the submission time and the submitted text are
 * immutable — in this screen and on the server. There is no edit control,
 * because hiding one is not enough: the REST contract refuses any payload
 * that carries one of those fields. A user who wants a different amount
 * submits a new request.
 */

import React, { useMemo, useState } from 'react';
import { useTranslation } from 'react-i18next';
import Box from '@mui/material/Box';
import Button from '@mui/material/Button';
import TextField from '@mui/material/TextField';
import Typography from '@mui/material/Typography';
import MenuItem from '@mui/material/MenuItem';
import Dialog from '@mui/material/Dialog';
import DialogTitle from '@mui/material/DialogTitle';
import DialogContent from '@mui/material/DialogContent';
import DialogActions from '@mui/material/DialogActions';
import EditIcon from '@mui/icons-material/Edit';
import HistoryIcon from '@mui/icons-material/History';
import {
    useListWithdrawsQuery,
    useSetWithdrawStatusMutation,
} from '@api/rtk/smaAdminApi';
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
    /* Decision reason: controlled state, never the cached row. */
    const [decisionReason, setDecisionReason] = useState('');
    /* AUD-07: the decision and status history of one request. */
    const [historyRow, setHistoryRow] = useState(null);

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
                field: 'decision_reason',
                headerName: t('app.withdraws.decisionReason'),
                flex: 1,
                minWidth: 160,
                valueGetter: (value, row) =>
                    row && row.decision && row.decision.reason ? row.decision.reason : '',
                renderCell: (params) =>
                    params.row && params.row.decision && params.row.decision.reason
                        ? params.row.decision.reason
                        : '—',
            },
            {
                field: 'actions',
                headerName: t('app.common.actions'),
                sortable: false,
                width: 380,
                renderCell: (params) => (
                    <Box sx={{ display: 'flex', gap: 0.5 }}>
                        <Button
                            size="small"
                            variant="outlined"
                            startIcon={<EditIcon />}
                            data-testid={'withdraw-change-' + params.row.id}
                            onClick={() => {
                                setPendingChange(params.row);
                                setNextStatus(params.row.status);
                                setDecisionReason('');
                            }}
                        >
                            {t('app.withdraws.changeStatus')}
                        </Button>
                        <Button
                            size="small"
                            variant="text"
                            startIcon={<HistoryIcon />}
                            data-testid={'withdraw-history-' + params.row.id}
                            onClick={() => setHistoryRow(params.row)}
                        >
                            {t('app.withdraws.history')}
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
                title={t('app.withdraws.decisionTitle')}
                busy={saving && pendingChange}
                confirmTestId="withdraw-decision-confirm"
                onClose={() => setPendingChange(null)}
                onConfirm={async () => {
                    const row = pendingChange;
                    setPendingChange(null);
                    try {
                        await setStatus({
                            id: Number(row.id),
                            status: Number(nextStatus !== null ? nextStatus : row.status),
                            reason: decisionReason,
                        }).unwrap();
                        enqueueSnackbar(t('app.common.savedSuccessfully'), { variant: 'success' });
                    } catch (error) {
                        // normalized server message wins (see @api/errorMessage)
                        enqueueSnackbar(extractErrorMessage(error, t('app.common.error')), { variant: 'error' });
                    }
                }}
            >
                {pendingChange ? (
                    <Box sx={{ display: 'flex', flexDirection: 'column', gap: 2, mt: 1 }}>
                        <Box sx={{ display: 'flex', gap: 2, alignItems: 'center' }}>
                        <WithdrawStatusChip status={pendingChange.status} />
                        <TextField
                            select
                            size="small"
                            fullWidth
                            label={t('app.withdraws.status')}
                            defaultValue={pendingChange.status}
                            inputProps={{ 'data-testid': 'withdraw-decision-status' }}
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
                        <TextField
                            size="small"
                            fullWidth
                            multiline
                            minRows={2}
                            label={t('app.withdraws.decisionReason')}
                            helperText={t('app.withdraws.decisionReasonHint')}
                            inputProps={{ 'data-testid': 'withdraw-decision-reason' }}
                            value={decisionReason}
                            onChange={(event) => setDecisionReason(event.target.value)}
                        />
                        <Typography variant="caption" color="text.secondary">
                            {t('app.withdraws.immutableNote')}
                        </Typography>
                    </Box>
                ) : null}
            </ConfirmDialog>

            <Dialog
                open={Boolean(historyRow)}
                onClose={() => setHistoryRow(null)}
                maxWidth="sm"
                fullWidth
            >
                <DialogTitle>
                    {t('app.withdraws.historyTitle')} #{historyRow ? historyRow.id : ''}
                </DialogTitle>
                <DialogContent dividers>
                    {historyRow ? (
                        <Box sx={{ display: 'flex', flexDirection: 'column', gap: 2 }}>
                            <Box>
                                <Typography variant="subtitle2">{t('app.withdraws.decisionTitle')}</Typography>
                                <Typography variant="body2">
                                    {t('app.withdraws.decisionReason')}:{' '}
                                    {historyRow.decision && historyRow.decision.reason
                                        ? historyRow.decision.reason
                                        : t('app.withdraws.noReason')}
                                </Typography>
                                {historyRow.decision && historyRow.decision.decided_at ? (
                                    <Typography variant="body2">
                                        {t('app.withdraws.decidedBy')}:{' '}
                                        {historyRow.decision.decided_by_name || '#' + historyRow.decision.decided_by}
                                        {' · '}
                                        <JalaliDate date={historyRow.decision.decided_at} />
                                    </Typography>
                                ) : null}
                            </Box>
                            <Box>
                                <Typography variant="subtitle2" sx={{ mb: 1 }}>
                                    {t('app.withdraws.history')}
                                </Typography>
                                {historyRow.history && historyRow.history.length > 0 ? (
                                    historyRow.history.map((entry, index) => (
                                        <Box
                                            key={index}
                                            sx={{
                                                display: 'flex',
                                                gap: 1,
                                                flexWrap: 'wrap',
                                                py: 0.5,
                                                borderBottom: '1px solid',
                                                borderColor: 'divider',
                                            }}
                                        >
                                            <Typography variant="body2">
                                                {(entry.previous_label || '#' + entry.previous_status) +
                                                    ' → ' +
                                                    (entry.status_label || '#' + entry.status)}
                                            </Typography>
                                            {entry.actor_name ? (
                                                <Typography variant="body2" color="text.secondary">
                                                    {entry.actor_name}
                                                </Typography>
                                            ) : null}
                                            <Typography variant="body2" color="text.secondary">
                                                <JalaliDate date={entry.at} />
                                            </Typography>
                                        </Box>
                                    ))
                                ) : (
                                    <Typography variant="body2" color="text.secondary">
                                        {t('app.withdraws.historyEmpty')}
                                    </Typography>
                                )}
                            </Box>
                        </Box>
                    ) : null}
                </DialogContent>
                <DialogActions>
                    <Button size="small" onClick={() => setHistoryRow(null)}>
                        {t('app.common.close')}
                    </Button>
                </DialogActions>
            </Dialog>

        </Box>
    );
}

export default Withdraws;
