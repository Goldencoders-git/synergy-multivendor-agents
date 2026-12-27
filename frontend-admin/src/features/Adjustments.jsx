/**
 * Financial adjustments (P7.2) — admin listing + engine-mediated creation.
 *
 * The engine owns the rules: exact decimal-string amounts, deterministic
 * idempotency and the durable posting. This screen collects the inputs and
 * shows the server's typed outcome; it never posts a financial record
 * itself and never invents a balance.
 */

import React, { useMemo, useState } from 'react';
import { useTranslation } from 'react-i18next';
import { useSnackbar } from 'notistack';
import Box from '@mui/material/Box';
import Button from '@mui/material/Button';
import TextField from '@mui/material/TextField';
import MenuItem from '@mui/material/MenuItem';
import Typography from '@mui/material/Typography';
import Alert from '@mui/material/Alert';
import { useListAdjustmentsQuery, useCreateAdjustmentMutation } from '@api/rtk/smaAdminApi';
import { extractErrorMessage } from '@api/errorMessage';
import { PageHeader } from '@components/PageHeader';
import { DataTable } from '@components/DataTable';
import { ConfirmDialog } from '@components/ConfirmDialog';
import { formatJalaliDate } from '@utils/format';

const EMPTY = {
    beneficiary_type: 'representative',
    beneficiary: '',
    direction: 'credit',
    amount: '',
    currency: '',
    reason: '',
    source_kind: '',
    source_ref: '',
};

export function Adjustments() {
    const { t } = useTranslation();
    const { enqueueSnackbar } = useSnackbar();
    const [beneficiaryType, setBeneficiaryType] = useState('');
    const [page, setPage] = useState(0);
    const [pageSize, setPageSize] = useState(10);
    const [form, setForm] = useState(EMPTY);
    const [createOpen, setCreateOpen] = useState(false);
    const [confirmOpen, setConfirmOpen] = useState(false);

    const query = useListAdjustmentsQuery({
        ...(beneficiaryType ? { beneficiary_type: beneficiaryType } : {}),
    });
    const [create, createState] = useCreateAdjustmentMutation();
    const rows = query.data?.items ?? [];

    const update = (key) => (event) => setForm({ ...form, [key]: event.target.value });

    const columns = useMemo(
        () => [
            { field: 'id', headerName: t('app.common.id'), width: 90 },
            { field: 'beneficiaryType', headerName: t('app.adjustments.beneficiaryType'), width: 150 },
            { field: 'beneficiary', headerName: t('app.adjustments.beneficiary'), width: 110 },
            { field: 'direction', headerName: t('app.adjustments.direction'), width: 130 },
            { field: 'amount', headerName: t('app.withdraws.amount'), width: 130 },
            { field: 'currency', headerName: t('app.adjustments.currency'), width: 100 },
            { field: 'reason', headerName: t('app.adjustments.reason'), flex: 1, minWidth: 160 },
            {
                field: 'createdAt',
                headerName: t('app.adjustments.created'),
                width: 180,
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
                title={t('app.adjustments.title')}
                subtitle={t('app.adjustments.subtitle')}
                actions={
                    <Box sx={{ display: 'flex', gap: 1 }}>
                        <TextField
                            select
                            label={t('app.adjustments.beneficiaryType')}
                            value={beneficiaryType}
                            onChange={(event) => {
                                setBeneficiaryType(event.target.value);
                                setPage(0);
                            }}
                            sx={{ minWidth: 170 }}
                        >
                            <MenuItem value="">{t('app.common.all')}</MenuItem>
                            <MenuItem value="representative">{t('app.menu.representatives')}</MenuItem>
                            <MenuItem value="affiliate">{t('app.menu.affiliates')}</MenuItem>
                            <MenuItem value="marketer">{t('app.menu.marketers')}</MenuItem>
                        </TextField>
                        <Button variant="contained" onClick={() => setCreateOpen(true)}>
                            {t('app.adjustments.create')}
                        </Button>
                    </Box>
                }
            />

            <Alert severity="warning" sx={{ mb: 2 }}>
                {t('app.adjustments.warning')}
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
                height={560}
                emptyHint={t('app.adjustments.empty')}
            />

            <ConfirmDialog
                open={createOpen}
                title={t('app.adjustments.create')}
                message={t('app.adjustments.createMessage')}
                busy={createState.isLoading}
                confirmLabel={t('app.adjustments.review')}
                onClose={() => setCreateOpen(false)}
                onConfirm={() => {
                    setCreateOpen(false);
                    setConfirmOpen(true);
                }}
            >
                <Box sx={{ display: 'grid', gap: 2, mt: 1 }}>
                    <TextField select label={t('app.adjustments.beneficiaryType')} value={form.beneficiary_type} onChange={update('beneficiary_type')}>
                        <MenuItem value="representative">{t('app.menu.representatives')}</MenuItem>
                        <MenuItem value="affiliate">{t('app.menu.affiliates')}</MenuItem>
                        <MenuItem value="marketer">{t('app.menu.marketers')}</MenuItem>
                    </TextField>
                    <TextField label={t('app.adjustments.beneficiary')} value={form.beneficiary} onChange={update('beneficiary')} inputProps={{ inputMode: 'numeric' }} />
                    <TextField select label={t('app.adjustments.direction')} value={form.direction} onChange={update('direction')}>
                        <MenuItem value="credit">{t('app.adjustments.credit')}</MenuItem>
                        <MenuItem value="debit">{t('app.adjustments.debit')}</MenuItem>
                    </TextField>
                    <TextField label={t('app.withdraws.amount')} value={form.amount} onChange={update('amount')} helperText={t('app.adjustments.amountHint')} inputProps={{ inputMode: 'decimal' }} />
                    <TextField label={t('app.adjustments.currency')} value={form.currency} onChange={update('currency')} />
                    <TextField label={t('app.adjustments.reason')} value={form.reason} onChange={update('reason')} />
                    <TextField label={t('app.adjustments.sourceKind')} value={form.source_kind} onChange={update('source_kind')} />
                    <TextField label={t('app.adjustments.sourceRef')} value={form.source_ref} onChange={update('source_ref')} />
                </Box>
            </ConfirmDialog>

            <ConfirmDialog
                open={confirmOpen}
                title={t('app.adjustments.confirmTitle')}
                message={t('app.adjustments.confirmMessage', {
                    amount: form.amount,
                    currency: form.currency,
                    beneficiary: form.beneficiary,
                })}
                busy={createState.isLoading}
                confirmLabel={t('app.adjustments.post')}
                onClose={() => setConfirmOpen(false)}
                onConfirm={async () => {
                    try {
                        await create({
                            beneficiary_type: form.beneficiary_type,
                            beneficiary: Number(form.beneficiary),
                            direction: form.direction,
                            amount: form.amount,
                            currency: form.currency,
                            reason: form.reason,
                            source_kind: form.source_kind,
                            source_ref: form.source_ref,
                        }).unwrap();
                        enqueueSnackbar(t('app.adjustments.created'), { variant: 'success' });
                        setConfirmOpen(false);
                        setForm(EMPTY);
                    } catch (error) {
                        enqueueSnackbar(extractErrorMessage(error, t('app.common.error')), { variant: 'error' });
                    }
                }}
            >
                <Typography variant="body2" color="text.secondary" sx={{ mt: 1 }}>
                    {t('app.adjustments.financial')}
                </Typography>
            </ConfirmDialog>
        </Box>
    );
}

export default Adjustments;
