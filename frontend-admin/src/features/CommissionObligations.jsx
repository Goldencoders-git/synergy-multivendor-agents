/**
 * Commission obligations (P6/P7.2) — the administrator ledger view plus the
 * two approved recovery operations: register a computed obligation and
 * process one WooCommerce refund.
 *
 * Both writes run through the existing commercial services. The screen adds
 * no rule: it names the record, asks for confirmation and reports the
 * server's typed result.
 */

import React, { useMemo, useState } from 'react';
import { useTranslation } from 'react-i18next';
import { useSnackbar } from 'notistack';
import Box from '@mui/material/Box';
import Button from '@mui/material/Button';
import TextField from '@mui/material/TextField';
import Typography from '@mui/material/Typography';
import Alert from '@mui/material/Alert';
import {
    useListCommissionObligationsQuery,
    useRegisterCommissionObligationMutation,
    useProcessCommissionRefundMutation,
} from '@api/rtk/smaAdminApi';
import { extractErrorMessage } from '@api/errorMessage';
import { PageHeader } from '@components/PageHeader';
import { DataTable } from '@components/DataTable';
import { ConfirmDialog } from '@components/ConfirmDialog';
import { StatusChip } from '@components/Atom';
import { formatNumber } from '@utils/format';

export function CommissionObligations() {
    const { t } = useTranslation();
    const { enqueueSnackbar } = useSnackbar();
    const [orderFilter, setOrderFilter] = useState('');
    const [registerOpen, setRegisterOpen] = useState(false);
    const [obligationId, setObligationId] = useState('');
    const [refundOpen, setRefundOpen] = useState(false);
    const [refundOrder, setRefundOrder] = useState('');
    const [refundId, setRefundId] = useState('');

    const query = useListCommissionObligationsQuery(
        orderFilter ? { order: Number(orderFilter) } : {}
    );
    const [register, registerState] = useRegisterCommissionObligationMutation();
    const [processRefund, refundState] = useProcessCommissionRefundMutation();

    const rows = query.data?.items ?? [];

    const columns = useMemo(
        () => [
            { field: 'id', headerName: t('app.common.id'), width: 90 },
            { field: 'order', headerName: t('app.commissions.orderId'), width: 100 },
            { field: 'party', headerName: t('app.obligations.party'), width: 100 },
            { field: 'level', headerName: t('app.obligations.level'), width: 90 },
            {
                field: 'amount',
                headerName: t('app.obligations.amount'),
                width: 140,
                renderCell: (params) => <span>{formatNumber(params.row.amount)}</span>,
            },
            { field: 'type', headerName: t('app.commissions.type'), width: 110 },
            { field: 'payer', headerName: t('app.obligations.payer'), width: 130 },
            {
                field: 'status',
                headerName: t('app.withdraws.status'),
                width: 140,
                renderCell: (params) => (
                    <StatusChip
                        tone={params.row.status === 'posted' || params.row.status === 'registered' ? 'success' : 'neutral'}
                        label={params.row.status || '—'}
                    />
                ),
            },
        ],
        [t]
    );

    return (
        <Box>
            <PageHeader
                title={t('app.obligations.title')}
                subtitle={t('app.obligations.subtitle')}
                actions={
                    <Box sx={{ display: 'flex', gap: 1, flexWrap: 'wrap' }}>
                        <TextField
                            label={t('app.commissions.orderId')}
                            value={orderFilter}
                            onChange={(event) => setOrderFilter(event.target.value)}
                            inputProps={{ inputMode: 'numeric' }}
                            sx={{ width: 140 }}
                        />
                        <Button variant="outlined" onClick={() => setRegisterOpen(true)}>
                            {t('app.obligations.register')}
                        </Button>
                        <Button variant="outlined" color="warning" onClick={() => setRefundOpen(true)}>
                            {t('app.obligations.refund')}
                        </Button>
                    </Box>
                }
            />

            <Alert severity="info" sx={{ mb: 2 }}>
                {t('app.obligations.scopeNote')}
            </Alert>

            <DataTable
                rows={rows}
                columns={columns}
                page={0}
                pageSize={Math.max(1, rows.length)}
                total={query.data?.total ?? 0}
                loading={query.isFetching}
                error={query.error ? { status: query.error.status, message: query.error.message } : null}
                onRetry={query.refetch}
                height={600}
                emptyHint={t('app.obligations.empty')}
            />

            <ConfirmDialog
                open={registerOpen}
                title={t('app.obligations.register')}
                message={t('app.obligations.registerMessage')}
                busy={registerState.isLoading}
                onClose={() => setRegisterOpen(false)}
                onConfirm={async () => {
                    try {
                        await register({ obligation: Number(obligationId) }).unwrap();
                        enqueueSnackbar(t('app.obligations.registered'), { variant: 'success' });
                        setRegisterOpen(false);
                        setObligationId('');
                        query.refetch();
                    } catch (error) {
                        enqueueSnackbar(extractErrorMessage(error, t('app.common.error')), { variant: 'error' });
                    }
                }}
            >
                <TextField
                    fullWidth
                    sx={{ mt: 2 }}
                    label={t('app.obligations.obligationId')}
                    value={obligationId}
                    onChange={(event) => setObligationId(event.target.value)}
                    inputProps={{ inputMode: 'numeric' }}
                />
            </ConfirmDialog>

            <ConfirmDialog
                open={refundOpen}
                title={t('app.obligations.refund')}
                message={t('app.obligations.refundMessage')}
                busy={refundState.isLoading}
                onClose={() => setRefundOpen(false)}
                onConfirm={async () => {
                    try {
                        await processRefund({ order: Number(refundOrder), refund: Number(refundId) }).unwrap();
                        enqueueSnackbar(t('app.obligations.refundProcessed'), { variant: 'success' });
                        setRefundOpen(false);
                        setRefundOrder('');
                        setRefundId('');
                        query.refetch();
                    } catch (error) {
                        enqueueSnackbar(extractErrorMessage(error, t('app.common.error')), { variant: 'error' });
                    }
                }}
            >
                <Box sx={{ display: 'grid', gap: 2, mt: 1 }}>
                    <TextField
                        label={t('app.commissions.orderId')}
                        value={refundOrder}
                        onChange={(event) => setRefundOrder(event.target.value)}
                        inputProps={{ inputMode: 'numeric' }}
                    />
                    <TextField
                        label={t('app.obligations.refundId')}
                        value={refundId}
                        onChange={(event) => setRefundId(event.target.value)}
                        inputProps={{ inputMode: 'numeric' }}
                    />
                    <Typography variant="caption" color="text.secondary">
                        {t('app.obligations.refundFinancial')}
                    </Typography>
                </Box>
            </ConfirmDialog>
        </Box>
    );
}

export default CommissionObligations;
