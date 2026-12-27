/**
 * Settlement and payment lifecycle (P7.3/P7.4).
 *
 * The screen surfaces the EXISTING lifecycle and nothing more. Each step is
 * a separate confirmed action, the terminal states offered by the server are
 * respected (paid/cancelled have no actions; retries are bounded by the
 * backend), and approval is never merged with execution: "approve" and
 * "payment/dispatch" are distinct steps.
 *
 * No transfer is initiated by this application: dispatching calls the
 * approved payment adapter, and when no adapter is configured the server
 * refuses and the UI reports the refusal.
 */

import React, { useMemo, useState } from 'react';
import { useTranslation } from 'react-i18next';
import { Link as RouterLink, useParams } from 'react-router-dom';
import { useSnackbar } from 'notistack';
import Box from '@mui/material/Box';
import Button from '@mui/material/Button';
import TextField from '@mui/material/TextField';
import MenuItem from '@mui/material/MenuItem';
import Card from '@mui/material/Card';
import CardContent from '@mui/material/CardContent';
import Typography from '@mui/material/Typography';
import Alert from '@mui/material/Alert';
import Dialog from '@mui/material/Dialog';
import DialogTitle from '@mui/material/DialogTitle';
import DialogContent from '@mui/material/DialogContent';
import DialogActions from '@mui/material/DialogActions';
import Table from '@mui/material/Table';
import TableBody from '@mui/material/TableBody';
import TableCell from '@mui/material/TableCell';
import TableHead from '@mui/material/TableHead';
import TableRow from '@mui/material/TableRow';
import ArrowBackIcon from '@mui/icons-material/ArrowBack';
import {
    useListSettlementBatchesQuery,
    useFetchSettlementBatchQuery,
	useRunSettlementActionMutation,
    useSetSettlementHoldMutation,
    useReleaseSettlementHoldMutation,
    useLazyFetchSettlementEligibilityQuery,
    useCreateSettlementBatchMutation,
} from '@api/rtk/smaAdminApi';
import { extractErrorMessage } from '@api/errorMessage';
import { PageHeader } from '@components/PageHeader';
import { DataTable } from '@components/DataTable';
import { ConfirmDialog } from '@components/ConfirmDialog';
import { ErrorState, StatusChip, TableSkeleton } from '@components/Atom';
import { formatJalaliDate } from '@utils/format';

/** Every status the settlement vocabulary defines. */
export const BATCH_STATUSES = [
    'draft',
    'calculated',
    'reserved',
    'ready_for_approval',
    'approved',
    'payment_dispatch_in_progress',
    'payment_pending',
    'paid',
    'payment_failed',
    'reconciliation_required',
    'cancelled',
    'failed',
];

/**
 * Allowed next actions per status. This mirrors the server's state machine so
 * the UI does not offer a step the backend will refuse. When the backend
 * refuses anyway, its message is shown (no optimistic state).
 */
export const ALLOWED_ACTIONS = {
    draft: ['calculate', 'cancel'],
    calculated: ['reserve', 'cancel'],
    reserved: ['finalize', 'cancel'],
    // A ready_for_approval batch is rejected (with a durable reason) or
    // approved. Cancel is refused by the server in this state (terminal_state),
    // so the UI no longer offers it (WP10-2-D01 / R-23).
    ready_for_approval: ['approve', 'reject'],
    approved: ['payment/dispatch'],
    payment_dispatch_in_progress: ['payment/inquire'],
    payment_pending: ['payment/inquire', 'payment/reconcile'],
    payment_failed: ['payment/retry', 'payment/reconcile'],
    reconciliation_required: ['payment/reconcile'],
    paid: [],
    cancelled: [],
    failed: ['retry', 'cancel'],
};

const TERMINAL = ['paid', 'cancelled'];

export function Settlement({ detailMode = false }) {
    const params = useParams();
    if (detailMode) {
        return <BatchDetail batchId={Number(params.batchId)} />;
    }
    return <BatchList />;
}

const EMPTY_BATCH = {
    beneficiary_type: 'representative',
    beneficiary: '',
    currency: '',
    period_from: '',
    period_to: '',
    obligations: '',
    key: '',
};

function BatchList() {
    const { t } = useTranslation();
    const { enqueueSnackbar } = useSnackbar();
    const [status, setStatus] = useState('');
    const [page, setPage] = useState(0);
    const [pageSize, setPageSize] = useState(10);
    const [createOpen, setCreateOpen] = useState(false);
    const [values, setValues] = useState(EMPTY_BATCH);
    const [createBatch, createState] = useCreateSettlementBatchMutation();

    const query = useListSettlementBatchesQuery(status ? { status } : {});
    const rows = query.data?.items ?? [];

    function openCreate() {
        setValues({ ...EMPTY_BATCH, key: 'admin-batch-' + Date.now() });
        setCreateOpen(true);
    }

    async function submitCreate() {
        const payload = {
            beneficiary_type: values.beneficiary_type,
            beneficiary: Number(values.beneficiary),
            currency: values.currency || null,
            period_from: values.period_from ? Number(values.period_from) : 0,
            period_to: values.period_to ? Number(values.period_to) : 0,
            key: values.key,
        };
        if (String(values.obligations).trim() !== '') {
            payload.obligations = String(values.obligations)
                .split(',')
                .map((part) => Number(part.trim()))
                .filter((part) => Number.isFinite(part) && part > 0);
        }
        try {
            await createBatch(payload).unwrap();
            enqueueSnackbar(t('app.settlement.batchCreated'), { variant: 'success' });
            setCreateOpen(false);
            query.refetch();
        } catch (error) {
            enqueueSnackbar(extractErrorMessage(error, t('app.common.error')), { variant: 'error' });
        }
    }

    const columns = useMemo(
        () => [
            {
                field: 'id',
                headerName: t('app.common.id'),
                width: 90,
                renderCell: (params) => (
                    <Button
                        component={RouterLink}
                        to={'/settlement/' + params.row.id}
                        size="small"
                    >
                        #{params.row.id}
                    </Button>
                ),
            },
            { field: 'beneficiaryType', headerName: t('app.adjustments.beneficiaryType'), width: 160 },
            { field: 'beneficiary', headerName: t('app.adjustments.beneficiary'), width: 120 },
            { field: 'currency', headerName: t('app.adjustments.currency'), width: 100 },
            {
                field: 'status',
                headerName: t('app.withdraws.status'),
                width: 200,
                renderCell: (params) => (
                    <StatusChip
                        tone={TERMINAL.includes(params.row.status) ? 'neutral' : 'warning'}
                        label={t('app.settlement.status_' + params.row.status)}
                    />
                ),
            },
            {
                field: 'createdAt',
                headerName: t('app.adjustments.created'),
                width: 190,
                renderCell: (params) => (
                    <span>
                        {params.row.createdAt
                            ? formatJalaliDate(new Date(params.row.createdAt * 1000).toISOString())
                            : '—'}
                    </span>
                ),
            },
        ],
        [t]
    );

    return (
        <Box>
            <PageHeader
                title={t('app.settlement.title')}
                subtitle={t('app.settlement.subtitle')}
                actions={
                    <Box sx={{ display: 'flex', gap: 1 }}>
                        <TextField
                            select
                            label={t('app.withdraws.status')}
                            value={status}
                            onChange={(event) => {
                                setStatus(event.target.value);
                                setPage(0);
                            }}
                            sx={{ minWidth: 220 }}
                        >
                            <MenuItem value="">{t('app.common.all')}</MenuItem>
                            {BATCH_STATUSES.map((key) => (
                                <MenuItem key={key} value={key}>
                                    {t('app.settlement.status_' + key)}
                                </MenuItem>
                            ))}
                        </TextField>
                        <Button variant="contained" onClick={openCreate} data-testid="settlement-create-batch">
                            {t('app.settlement.createBatch')}
                        </Button>
                    </Box>
                }
            />

            <Alert severity="warning" sx={{ mb: 2 }}>
                {t('app.settlement.safety')}
            </Alert>

            <DataTable
                rows={rows}
                columns={columns}
                page={page}
                pageSize={pageSize}
                total={rows.length}
                loading={query.isFetching}
                error={query.error ? { status: query.error.status, message: query.error.message } : null}
                onRetry={query.refetch}
                onPageSizeChange={(next) => {
                    setPageSize(next);
                    setPage(0);
                }}
                height={600}
                emptyHint={t('app.settlement.empty')}
            />

            <Dialog open={createOpen} onClose={() => setCreateOpen(false)} maxWidth="sm" fullWidth>
                <DialogTitle>{t('app.settlement.createBatchTitle')}</DialogTitle>
                <DialogContent dividers sx={{ display: 'grid', gap: 2 }}>
                    <Alert severity="info">{t('app.settlement.createBatchHint')}</Alert>
                    <TextField
                        select
                        label={t('app.settlement.beneficiaryType')}
                        value={values.beneficiary_type}
                        onChange={(event) => setValues((c) => ({ ...c, beneficiary_type: event.target.value }))}
                    >
                        {['representative', 'marketer', 'affiliate'].map((key) => (
                            <MenuItem key={key} value={key}>
                                {key}
                            </MenuItem>
                        ))}
                    </TextField>
                    <TextField
                        label={t('app.settlement.beneficiaryId')}
                        value={values.beneficiary}
                        onChange={(event) => setValues((c) => ({ ...c, beneficiary: event.target.value }))}
                        inputProps={{ inputMode: 'numeric', 'data-testid': 'batch-beneficiary' }}
                    />
                    <TextField
                        label={t('app.settlement.currency')}
                        value={values.currency}
                        onChange={(event) => setValues((c) => ({ ...c, currency: event.target.value }))}
                        inputProps={{ 'data-testid': 'batch-currency' }}
                    />
                    <TextField
                        label={t('app.settlement.periodFrom')}
                        value={values.period_from}
                        onChange={(event) => setValues((c) => ({ ...c, period_from: event.target.value }))}
                        inputProps={{ inputMode: 'numeric' }}
                    />
                    <TextField
                        label={t('app.settlement.periodTo')}
                        value={values.period_to}
                        onChange={(event) => setValues((c) => ({ ...c, period_to: event.target.value }))}
                        inputProps={{ inputMode: 'numeric' }}
                    />
                    <TextField
                        label={t('app.settlement.obligations')}
                        value={values.obligations}
                        onChange={(event) => setValues((c) => ({ ...c, obligations: event.target.value }))}
                        helperText={t('app.settlement.obligationsHint')}
                        inputProps={{ 'data-testid': 'batch-obligations' }}
                    />
                    <TextField
                        label={t('app.settlement.idempotencyKey')}
                        value={values.key}
                        onChange={(event) => setValues((c) => ({ ...c, key: event.target.value }))}
                        inputProps={{ 'data-testid': 'batch-key' }}
                    />
                </DialogContent>
                <DialogActions>
                    <Button onClick={() => setCreateOpen(false)}>{t('app.common.cancel')}</Button>
                    <Button
                        variant="contained"
                        disabled={createState.isLoading || !String(values.beneficiary).trim() || !values.key}
                        onClick={submitCreate}
                        data-testid="batch-submit"
                    >
                        {t('app.common.save')}
                    </Button>
                </DialogActions>
            </Dialog>
        </Box>
    );
}

function BatchDetail({ batchId }) {
    const { t } = useTranslation();
    const { enqueueSnackbar } = useSnackbar();
    const query = useFetchSettlementBatchQuery({ id: batchId });
    const [runAction, actionState] = useRunSettlementActionMutation();
    const [setHold, holdState] = useSetSettlementHoldMutation();
    const [releaseHold, releaseState] = useReleaseSettlementHoldMutation();
    const [pendingAction, setPendingAction] = useState(null);
    const [rejectReason, setRejectReason] = useState('');
    const [holdOpen, setHoldOpen] = useState(false);
    const [holdObligation, setHoldObligation] = useState('');
    const [holdReason, setHoldReason] = useState('');
    const [releaseOpen, setReleaseOpen] = useState(false);

    if (query.error) {
        return (
            <ErrorState
                error={{ status: query.error.status, message: query.error.message }}
                onRetry={query.refetch}
            />
        );
    }
    if (!query.data) {
        return <TableSkeleton rows={8} />;
    }

    const batch = query.data.batch || {};
    const allocations = query.data.allocations || [];
    const status = batch.status || '';
    const actions = ALLOWED_ACTIONS[status] || [];
    const totals = batch.totals || {};

    return (
        <Box>
            <PageHeader
                title={t('app.settlement.batchTitle', { id: batch.id })}
                subtitle={t('app.settlement.status_' + status)}
                actions={
                    <Button
                        component={RouterLink}
                        to="/settlement"
                        startIcon={<ArrowBackIcon />}
                        variant="outlined"
                    >
                        {t('app.settlement.backToList')}
                    </Button>
                }
            />

            <Card variant="outlined" sx={{ mb: 2 }}>
                <CardContent>
                    <Box sx={{ display: 'flex', gap: 1, flexWrap: 'wrap', mb: 2 }}>
                        {actions.length === 0 ? (
                            <Alert severity="info">{t('app.settlement.noActions')}</Alert>
                        ) : (
                            actions.map((action) => (
                                <Button
                                    key={action}
                                    variant={action === 'reject' || action === 'cancel' ? 'outlined' : 'contained'}
                                    color={action === 'reject' || action === 'cancel' ? 'error' : 'primary'}
                                    onClick={() => {
                                        setRejectReason('');
                                        setPendingAction(action);
                                    }}
                                >
                                    {t('app.settlement.action_' + action.replace(/\//g, '_'))}
                                </Button>
                            ))
                        )}
                    </Box>
                    <Box sx={{ display: 'grid', gap: 1, gridTemplateColumns: { md: '1fr 1fr' } }}>
                        <Row label={t('app.adjustments.beneficiaryType')} value={batch.beneficiaryType || '—'} />
                        <Row label={t('app.adjustments.beneficiary')} value={'#' + (batch.beneficiary ?? 0)} />
                        <Row label={t('app.adjustments.currency')} value={batch.currency || '—'} />
                        <Row label={t('app.settlement.created')} value={batch.createdAt ? formatJalaliDate(new Date(batch.createdAt * 1000).toISOString()) : '—'} />
                        <Row label={t('app.settlement.periodFrom')} value={batch.periodFrom ? formatJalaliDate(new Date(batch.periodFrom * 1000).toISOString(), { withTime: false }) : '—'} />
                        <Row label={t('app.settlement.periodTo')} value={batch.periodTo ? formatJalaliDate(new Date(batch.periodTo * 1000).toISOString(), { withTime: false }) : '—'} />
                        <Row label={t('app.settlement.members')} value={String((batch.members || []).length)} />
                        <Row label={t('app.settlement.history')} value={String((batch.history || []).length)} />
                    </Box>

                    {Object.keys(totals).length > 0 ? (
                        <>
                            <Typography variant="subtitle2" sx={{ mt: 2 }}>
                                {t('app.settlement.totals')}
                            </Typography>
                            <Box sx={{ display: 'flex', gap: 2, flexWrap: 'wrap', mt: 1 }}>
                                {Object.entries(totals).map(([key, value]) => (
                                    <StatusChip key={key} tone="info" label={key + ': ' + String(value)} />
                                ))}
                            </Box>
                        </>
                    ) : null}

                    {(batch.approval && Object.keys(batch.approval).length > 0) || (batch.rejection && Object.keys(batch.rejection).length > 0) ? (
                        <Box sx={{ display: 'flex', gap: 2, mt: 2, flexWrap: 'wrap' }}>
                            {batch.approval && Object.keys(batch.approval).length > 0 ? (
                                <StatusChip tone="success" label={t('app.settlement.approvedInfo')} />
                            ) : null}
                            {batch.rejection && Object.keys(batch.rejection).length > 0 ? (
                                <StatusChip tone="error" label={t('app.settlement.rejectedInfo')} />
                            ) : null}
                        </Box>
                    ) : null}
                </CardContent>
            </Card>

            <Card variant="outlined" sx={{ mb: 2 }}>
                <CardContent>
                    <Typography variant="h6" sx={{ mb: 1 }}>
                        {t('app.settlement.allocations')}
                    </Typography>
                    {allocations.length === 0 ? (
                        <Typography variant="body2" color="text.secondary">
                            {t('app.settlement.noAllocations')}
                        </Typography>
                    ) : (
                        <Table size="small">
                            <TableHead>
                                <TableRow>
                                    <TableCell>{t('app.common.id')}</TableCell>
                                    <TableCell>{t('app.obligations.obligationId')}</TableCell>
                                    <TableCell>{t('app.commissions.orderId')}</TableCell>
                                    <TableCell>{t('app.obligations.party')}</TableCell>
                                    <TableCell>{t('app.obligations.amount')}</TableCell>
                                    <TableCell>{t('app.withdraws.status')}</TableCell>
                                </TableRow>
                            </TableHead>
                            <TableBody>
                                {allocations.map((row) => (
                                    <TableRow key={row.id}>
                                        <TableCell>{row.id}</TableCell>
                                        <TableCell>{row.obligation}</TableCell>
                                        <TableCell>{row.order}</TableCell>
                                        <TableCell>{row.party}</TableCell>
                                        <TableCell>
                                            {row.amount} {row.currency}
                                        </TableCell>
                                        <TableCell>{row.state}</TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    )}
                </CardContent>
            </Card>

            <EligibilityCard />

            <Card variant="outlined">
                <CardContent>
                    <Typography variant="h6" sx={{ mb: 1 }}>
                        {t('app.settlement.holds')}
                    </Typography>
                    <Typography variant="body2" color="text.secondary" sx={{ mb: 2 }}>
                        {t('app.settlement.holdsNote')}
                    </Typography>
                    <Box sx={{ display: 'flex', gap: 1, flexWrap: 'wrap' }}>
                        <Button variant="outlined" onClick={() => setHoldOpen(true)}>
                            {t('app.settlement.setHold')}
                        </Button>
                        <Button variant="outlined" onClick={() => setReleaseOpen(true)}>
                            {t('app.settlement.releaseHold')}
                        </Button>
                    </Box>
                </CardContent>
            </Card>

            {/* Mounted only while an action is pending: during the Dialog close
             * transition the confirm button must not stay clickable with a
             * cleared label and a null action (it would POST .../null). */}
            {pendingAction ? (
            <ConfirmDialog
                open
                title={t('app.settlement.action_' + pendingAction.replace(/\//g, '_'))}
                message={t('app.settlement.confirmAction', {
                    action: pendingAction,
                    id: batch.id,
                })}
                busy={actionState.isLoading}
                confirmLabel={t('app.settlement.action_' + pendingAction.replace(/\//g, '_'))}
                confirmTestId="settlement-confirm"
                confirmDisabled={pendingAction === 'reject' && rejectReason.trim().length === 0}
                onClose={() => {
                    setRejectReason('');
                    setPendingAction(null);
                }}
                onConfirm={async () => {
                    const action = pendingAction;
                    const reason = rejectReason.trim();
                    if (action === 'reject' && reason.length === 0) {
                        return;
                    }
                    try {
                        await runAction({
                            id: batch.id,
                            action,
                            reason: action === 'reject' ? reason : undefined,
                        }).unwrap();
                        enqueueSnackbar(t('app.settlement.actionDone'), { variant: 'success' });
                        setRejectReason('');
                        setPendingAction(null);
                        query.refetch();
                    } catch (error) {
                        enqueueSnackbar(extractErrorMessage(error, t('app.common.error')), { variant: 'error' });
                        setRejectReason('');
                        setPendingAction(null);
                        // The server may have moved the batch (pending /
                        // reconciliation states); always show server truth.
                        query.refetch();
                    }
                }}
            >
                {pendingAction === 'reject' ? (
                    <TextField
                        autoFocus
                        required
                        fullWidth
                        sx={{ mt: 2 }}
                        label={t('app.settlement.rejectReasonLabel')}
                        helperText={t('app.settlement.rejectReasonHint')}
                        value={rejectReason}
                        onChange={(event) => setRejectReason(event.target.value)}
                        inputProps={{ 'data-testid': 'settlement-reject-reason', maxLength: 190 }}
                    />
                ) : null}
            </ConfirmDialog>
            ) : null}

            <ConfirmDialog
                open={holdOpen}
                title={t('app.settlement.setHold')}
                message={t('app.settlement.setHoldMessage')}
                busy={holdState.isLoading}
                onClose={() => setHoldOpen(false)}
                onConfirm={async () => {
                    try {
                        await setHold({ obligation: Number(holdObligation), reason: holdReason }).unwrap();
                        enqueueSnackbar(t('app.settlement.holdSet'), { variant: 'success' });
                        setHoldOpen(false);
                        setHoldObligation('');
                        setHoldReason('');
                    } catch (error) {
                        enqueueSnackbar(extractErrorMessage(error, t('app.common.error')), { variant: 'error' });
                    }
                }}
            >
                <Box sx={{ display: 'grid', gap: 2, mt: 1 }}>
                    <TextField
                        label={t('app.obligations.obligationId')}
                        value={holdObligation}
                        onChange={(event) => setHoldObligation(event.target.value)}
                        inputProps={{ inputMode: 'numeric' }}
                    />
                    <TextField
                        label={t('app.principals.reason')}
                        value={holdReason}
                        onChange={(event) => setHoldReason(event.target.value)}
                    />
                </Box>
            </ConfirmDialog>

            <ConfirmDialog
                open={releaseOpen}
                title={t('app.settlement.releaseHold')}
                message={t('app.settlement.releaseHoldMessage')}
                busy={releaseState.isLoading}
                onClose={() => setReleaseOpen(false)}
                onConfirm={async () => {
                    try {
                        await releaseHold({ obligation: Number(holdObligation), note: holdReason }).unwrap();
                        enqueueSnackbar(t('app.settlement.holdReleased'), { variant: 'success' });
                        setReleaseOpen(false);
                    } catch (error) {
                        enqueueSnackbar(extractErrorMessage(error, t('app.common.error')), { variant: 'error' });
                    }
                }}
            >
                <TextField
                    fullWidth
                    sx={{ mt: 2 }}
                    label={t('app.obligations.obligationId')}
                    value={holdObligation}
                    onChange={(event) => setHoldObligation(event.target.value)}
                    inputProps={{ inputMode: 'numeric' }}
                />
            </ConfirmDialog>
        </Box>
    );
}

/**
 * Read-only eligibility lookup. It answers "may this obligation settle?" and
 * nothing else: no reservation, approval or execution is triggered here.
 */
function EligibilityCard() {
    const { t } = useTranslation();
    const [obligation, setObligation] = useState('');
    const [currency, setCurrency] = useState('');
    const [check, result] = useLazyFetchSettlementEligibilityQuery();

    const data = result.data || null;
    const rows = data
        ? Object.entries(data).filter(([, value]) => value === null || typeof value !== 'object')
        : [];
    const nested = data
        ? Object.entries(data).filter(([, value]) => value !== null && typeof value === 'object')
        : [];

    return (
        <Card variant="outlined" sx={{ mb: 2 }}>
            <CardContent>
                <Typography variant="h6" sx={{ mb: 1 }}>
                    {t('app.settlement.eligibility')}
                </Typography>
                <Typography variant="body2" color="text.secondary" sx={{ mb: 2 }}>
                    {t('app.settlement.eligibilityNote')}
                </Typography>
                <Box sx={{ display: 'flex', gap: 1, flexWrap: 'wrap', alignItems: 'center' }}>
                    <TextField
                        size="small"
                        label={t('app.obligations.obligationId')}
                        value={obligation}
                        onChange={(event) => setObligation(event.target.value.replace(/[^0-9]/g, ''))}
                        inputProps={{ inputMode: 'numeric' }}
                        sx={{ width: 190 }}
                    />
                    <TextField
                        size="small"
                        label={t('app.adjustments.currency')}
                        value={currency}
                        onChange={(event) => setCurrency(event.target.value.toUpperCase().slice(0, 8))}
                        sx={{ width: 140 }}
                    />
                    <Button
                        variant="outlined"
                        disabled={!obligation || result.isFetching}
                        onClick={() => check({ obligation: Number(obligation), currency })}
                    >
                        {t('app.settlement.eligibilityCheck')}
                    </Button>
                </Box>

                {result.error ? (
                    <Alert severity="error" sx={{ mt: 2 }}>
                        {result.error.message || t('app.settlement.eligibilityError')}
                    </Alert>
                ) : null}

                {data ? (
                    <Box sx={{ mt: 2 }}>
                        <Alert
                            severity={data.eligible === true ? 'success' : data.eligible === false ? 'error' : 'info'}
                            sx={{ mb: 1 }}
                        >
                            {data.eligible === true
                                ? t('app.settlement.eligible')
                                : data.eligible === false
                                  ? t('app.settlement.notEligible')
                                  : t('app.settlement.eligibilityResult')}
                        </Alert>
                        <Box sx={{ display: 'grid', gap: 0.5, gridTemplateColumns: { md: '1fr 1fr' } }}>
                            {rows.map(([key, value]) => (
                                <Row key={key} label={key} value={String(value)} />
                            ))}
                        </Box>
                        {nested.map(([key, value]) => (
                            <Box key={key} sx={{ mt: 1 }}>
                                <Typography variant="caption" color="text.secondary">
                                    {key}
                                </Typography>
                                <Box component="pre" sx={{ m: 0, fontSize: 12, whiteSpace: 'pre-wrap' }}>
                                    {JSON.stringify(value, null, 2)}
                                </Box>
                            </Box>
                        ))}
                    </Box>
                ) : null}
            </CardContent>
        </Card>
    );
}

function Row({ label, value }) {
    return (
        <Box sx={{ display: 'flex', justifyContent: 'space-between', gap: 2 }}>
            <Typography variant="body2" color="text.secondary">
                {label}
            </Typography>
            <Typography variant="body2">{value}</Typography>
        </Box>
    );
}

export default Settlement;
