/**
 * Agreements — read-only administration of the agreement records that the
 * commercial modules already store (hidden post type `sma_agreement_type`).
 *
 * Status transitions remain owned by the agreement services, which narrow
 * the actor to the contracting party (vendor or participant). An
 * Administrator therefore gets visibility here, not an override: a
 * transition needs the participant authorization the server enforces.
 */

import React, { useMemo, useState } from 'react';
import { useTranslation } from 'react-i18next';
import Box from '@mui/material/Box';
import Button from '@mui/material/Button';
import TextField from '@mui/material/TextField';
import MenuItem from '@mui/material/MenuItem';
import Typography from '@mui/material/Typography';
import Dialog from '@mui/material/Dialog';
import DialogTitle from '@mui/material/DialogTitle';
import DialogContent from '@mui/material/DialogContent';
import DialogActions from '@mui/material/DialogActions';
import Alert from '@mui/material/Alert';
import { useSnackbar } from 'notistack';
import {
    useListAgreementsQuery,
    useCreateAgreementMutation,
    useChangeAgreementStatusMutation,
    useListAgreementTemplatesQuery,
    useSaveAgreementTemplateMutation,
} from '@api/rtk/smaAdminApi';
import { extractErrorMessage } from '@api/errorMessage';
import { PageHeader } from '@components/PageHeader';
import { DataTable } from '@components/DataTable';
import { StatusChip } from '@components/Atom';
import { formatJalaliDate } from '@utils/format';

const STATUS_TONE = { active: 'success', suspended: 'warning', expired: 'neutral', terminated: 'error' };

export function Agreements() {
    const { t } = useTranslation();
    const { enqueueSnackbar } = useSnackbar();
    const [page, setPage] = useState(0);
    const [pageSize, setPageSize] = useState(10);
    const [category, setCategory] = useState('');
    const [status, setStatus] = useState('');
    const [detail, setDetail] = useState(null);
    const [nextStatus, setNextStatus] = useState('');
    const [createOpen, setCreateOpen] = useState(false);
    const [templatesOpen, setTemplatesOpen] = useState(false);
    const [form, setForm] = useState({
        category: 'representatives',
        vendor: '',
        party: '',
        status: 'active',
        template_id: '',
        valid_from: '',
        valid_to: '',
        terms: '{}',
    });
    const [templateForm, setTemplateForm] = useState({ name: '', category: 'representatives', status: 'draft', terms: '{}' });
    const [createAgreement, createState] = useCreateAgreementMutation();
    const [changeStatus, statusState] = useChangeAgreementStatusMutation();
    const [saveTemplate, templateState] = useSaveAgreementTemplateMutation();
    const templatesQuery = useListAgreementTemplatesQuery(undefined, { skip: !templatesOpen });

    const STATUSES = ['draft', 'active', 'suspended', 'expired', 'terminated'];

    function openDetail(row) {
        setDetail(row);
        setNextStatus(row.status || 'active');
    }

    async function applyStatus() {
        if (!detail) {
            return;
        }
        try {
            await changeStatus({ id: detail.id, status: nextStatus }).unwrap();
            enqueueSnackbar(t('app.agreements.statusChanged'), { variant: 'success' });
            setDetail(null);
            query.refetch();
        } catch (error) {
            enqueueSnackbar(extractErrorMessage(error, t('app.common.error')), { variant: 'error' });
        }
    }

    function parseTerms(raw) {
        const parsed = JSON.parse(raw || '{}');
        if (!parsed || typeof parsed !== 'object' || Array.isArray(parsed)) {
            throw new Error('invalid terms');
        }
        return parsed;
    }

    async function submitCreate() {
        try {
            const payload = {
                category: form.category,
                vendor: Number(form.vendor),
                party: Number(form.party),
                status: form.status,
                terms: parseTerms(form.terms),
            };
            if (form.template_id) {
                payload.template_id = Number(form.template_id);
            }
            if (form.valid_from) {
                payload.valid_from = Number(form.valid_from);
            }
            if (form.valid_to) {
                payload.valid_to = Number(form.valid_to);
            }
            await createAgreement(payload).unwrap();
            enqueueSnackbar(t('app.agreements.createdOk'), { variant: 'success' });
            setCreateOpen(false);
            query.refetch();
        } catch (error) {
            enqueueSnackbar(extractErrorMessage(error, t('app.common.error')), { variant: 'error' });
        }
    }

    async function submitTemplate() {
        try {
            await saveTemplate({
                name: templateForm.name,
                category: templateForm.category,
                status: templateForm.status,
                terms: parseTerms(templateForm.terms),
            }).unwrap();
            enqueueSnackbar(t('app.agreements.templateSaved'), { variant: 'success' });
            setTemplateForm({ name: '', category: 'representatives', status: 'draft', terms: '{}' });
            templatesQuery.refetch();
        } catch (error) {
            enqueueSnackbar(extractErrorMessage(error, t('app.common.error')), { variant: 'error' });
        }
    }

    const query = useListAgreementsQuery({
        page: page + 1,
        per_page: pageSize,
        ...(category ? { category } : {}),
        ...(status ? { status } : {}),
    });
    const rows = query.data?.items ?? [];

    const columns = useMemo(
        () => [
            { field: 'id', headerName: t('app.common.id'), width: 90 },
            { field: 'category', headerName: t('app.agreements.category'), width: 150 },
            { field: 'party_name', headerName: t('app.agreements.party'), flex: 1, minWidth: 150 },
            {
                field: 'status',
                headerName: t('app.withdraws.status'),
                width: 140,
                renderCell: (params) => (
                    <StatusChip
                        tone={STATUS_TONE[params.row.status] || 'neutral'}
                        label={t('app.agreements.status_' + params.row.status)}
                    />
                ),
            },
            {
                field: 'created_at',
                headerName: t('app.agreements.created'),
                width: 180,
                renderCell: (params) => (
                    <span>{params.row.created_at ? formatJalaliDate(new Date(params.row.created_at * 1000).toISOString()) : '—'}</span>
                ),
            },
            {
                field: 'actions',
                headerName: t('app.common.actions'),
                sortable: false,
                width: 120,
                renderCell: (params) => (
                    <Button size="small" onClick={() => openDetail(params.row)}>
                        {t('app.common.view')}
                    </Button>
                ),
            },
        ],
        [t]
    );

    return (
        <Box>
            <PageHeader
                title={t('app.agreements.title')}
                subtitle={t('app.agreements.subtitle')}
                actions={
                    <Box sx={{ display: 'flex', gap: 1 }}>
                        <TextField
                            select
                            label={t('app.agreements.category')}
                            value={category}
                            onChange={(event) => {
                                setCategory(event.target.value);
                                setPage(0);
                            }}
                            sx={{ minWidth: 160 }}
                        >
                            <MenuItem value="">{t('app.common.all')}</MenuItem>
                            <MenuItem value="representatives">{t('app.menu.representatives')}</MenuItem>
                            <MenuItem value="affiliates">{t('app.menu.affiliates')}</MenuItem>
                            <MenuItem value="marketers">{t('app.menu.marketers')}</MenuItem>
                        </TextField>
                        <TextField
                            select
                            label={t('app.withdraws.status')}
                            value={status}
                            onChange={(event) => {
                                setStatus(event.target.value);
                                setPage(0);
                            }}
                            sx={{ minWidth: 160 }}
                        >
                            <MenuItem value="">{t('app.common.all')}</MenuItem>
                            {['active', 'suspended', 'expired', 'terminated'].map((key) => (
                                <MenuItem key={key} value={key}>
                                    {t('app.agreements.status_' + key)}
                                </MenuItem>
                            ))}
                        </TextField>
                        <Button variant="contained" onClick={() => setCreateOpen(true)} data-testid="agreement-create">
                            {t('app.agreements.create')}
                        </Button>
                        <Button variant="outlined" onClick={() => setTemplatesOpen(true)} data-testid="agreement-templates-open">
                            {t('app.agreements.templates')}
                        </Button>
                    </Box>
                }
            />

            <Alert severity="info" sx={{ mb: 2 }}>
                {t('app.agreements.scopeNote')}
            </Alert>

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
                emptyHint={t('app.agreements.empty')}
            />

            <Dialog open={Boolean(detail)} onClose={() => setDetail(null)} maxWidth="sm" fullWidth>
                <DialogTitle>{t('app.agreements.detail')}</DialogTitle>
                <DialogContent dividers>
                    {detail ? (
                        <Box sx={{ display: 'grid', gap: 1 }}>
                            <Row label={t('app.common.id')} value={'#' + detail.id} />
                            <Row label={t('app.agreements.category')} value={detail.category} />
                            <Row label={t('app.agreements.party')} value={detail.party_name || '#' + detail.party} />
                            <Row label={t('app.agreements.vendor')} value={'#' + detail.vendor} />
                            <Row label={t('app.agreements.sponsor')} value={'#' + detail.sponsor + ' / ' + (detail.sponsor_type || '—')} />
                            <Row label={t('app.withdraws.status')} value={t('app.agreements.status_' + detail.status)} />
                            <Row label={t('app.agreements.validFrom')} value={detail.valid_from ? String(detail.valid_from) : '—'} />
                            <Row label={t('app.agreements.validTo')} value={detail.valid_to ? String(detail.valid_to) : '—'} />
                            <Row label={t('app.agreements.history')} value={String(detail.history)} />
                            <Typography variant="subtitle2" sx={{ mt: 2 }}>
                                {t('app.agreements.terms')}
                            </Typography>
                            <Box
                                component="pre"
                                sx={{
                                    m: 0,
                                    p: 1.5,
                                    bgcolor: 'background.default',
                                    borderRadius: 1,
                                    fontSize: 12,
                                    overflow: 'auto',
                                    maxHeight: 220,
                                }}
                            >
                                {JSON.stringify(detail.terms || {}, null, 2)}
                            </Box>
                            <Box sx={{ display: 'flex', gap: 1, alignItems: 'center', mt: 2 }}>
                                <TextField
                                    select
                                    size="small"
                                    label={t('app.agreements.newStatus')}
                                    value={nextStatus}
                                    onChange={(event) => setNextStatus(event.target.value)}
                                    sx={{ minWidth: 160 }}
                                >
                                    {STATUSES.map((key) => (
                                        <MenuItem key={key} value={key}>
                                            {t('app.agreements.status_' + key, { defaultValue: key })}
                                        </MenuItem>
                                    ))}
                                </TextField>
                                <Button
                                    size="small"
                                    variant="contained"
                                    disabled={statusState.isLoading || nextStatus === detail.status}
                                    onClick={applyStatus}
                                    data-testid="agreement-status-apply"
                                >
                                    {t('app.agreements.changeStatus')}
                                </Button>
                            </Box>
                        </Box>
                    ) : null}
                </DialogContent>
                <DialogActions>
                    <Button onClick={() => setDetail(null)}>{t('app.common.close')}</Button>
                </DialogActions>
            </Dialog>

            <Dialog open={createOpen} onClose={() => setCreateOpen(false)} maxWidth="sm" fullWidth>
                <DialogTitle>{t('app.agreements.createTitle')}</DialogTitle>
                <DialogContent dividers sx={{ display: 'grid', gap: 2 }}>
                    <TextField
                        select
                        label={t('app.agreements.category')}
                        value={form.category}
                        onChange={(event) => setForm((c) => ({ ...c, category: event.target.value }))}
                    >
                        <MenuItem value="representatives">{t('app.menu.representatives')}</MenuItem>
                        <MenuItem value="affiliates">{t('app.menu.affiliates')}</MenuItem>
                        <MenuItem value="marketers">{t('app.menu.marketers')}</MenuItem>
                    </TextField>
                    <TextField
                        label={t('app.agreements.vendor')}
                        value={form.vendor}
                        onChange={(event) => setForm((c) => ({ ...c, vendor: event.target.value }))}
                        inputProps={{ inputMode: 'numeric', 'data-testid': 'agreement-vendor' }}
                    />
                    <TextField
                        label={t('app.agreements.party')}
                        value={form.party}
                        onChange={(event) => setForm((c) => ({ ...c, party: event.target.value }))}
                        inputProps={{ inputMode: 'numeric', 'data-testid': 'agreement-party' }}
                    />
                    <TextField
                        select
                        label={t('app.withdraws.status')}
                        value={form.status}
                        onChange={(event) => setForm((c) => ({ ...c, status: event.target.value }))}
                    >
                        {STATUSES.map((key) => (
                            <MenuItem key={key} value={key}>
                                {t('app.agreements.status_' + key, { defaultValue: key })}
                            </MenuItem>
                        ))}
                    </TextField>
                    <TextField
                        label={t('app.agreements.template')}
                        value={form.template_id}
                        onChange={(event) => setForm((c) => ({ ...c, template_id: event.target.value }))}
                        helperText={t('app.agreements.templateHint')}
                        inputProps={{ inputMode: 'numeric' }}
                    />
                    <TextField
                        label={t('app.agreements.terms')}
                        value={form.terms}
                        onChange={(event) => setForm((c) => ({ ...c, terms: event.target.value }))}
                        multiline
                        minRows={3}
                    />
                </DialogContent>
                <DialogActions>
                    <Button onClick={() => setCreateOpen(false)}>{t('app.common.cancel')}</Button>
                    <Button
                        variant="contained"
                        disabled={createState.isLoading || !String(form.vendor).trim() || !String(form.party).trim()}
                        onClick={submitCreate}
                        data-testid="agreement-create-submit"
                    >
                        {t('app.common.save')}
                    </Button>
                </DialogActions>
            </Dialog>

            <Dialog open={templatesOpen} onClose={() => setTemplatesOpen(false)} maxWidth="md" fullWidth>
                <DialogTitle>{t('app.agreements.templatesTitle')}</DialogTitle>
                <DialogContent dividers sx={{ display: 'grid', gap: 2 }}>
                    <Box sx={{ display: 'grid', gap: 1 }}>
                        {(templatesQuery.data?.items ?? []).length === 0 ? (
                            <Typography variant="body2" color="text.secondary">
                                {t('app.agreements.templatesEmpty')}
                            </Typography>
                        ) : (
                            (templatesQuery.data?.items ?? []).map((row) => (
                                <Typography key={row.id} variant="body2">
                                    #{row.id} — {row.name} ({row.category}, {row.status})
                                </Typography>
                            ))
                        )}
                    </Box>
                    <TextField
                        label={t('app.agreements.templateName')}
                        value={templateForm.name}
                        onChange={(event) => setTemplateForm((c) => ({ ...c, name: event.target.value }))}
                        inputProps={{ 'data-testid': 'template-name' }}
                    />
                    <TextField
                        select
                        label={t('app.agreements.category')}
                        value={templateForm.category}
                        onChange={(event) => setTemplateForm((c) => ({ ...c, category: event.target.value }))}
                    >
                        <MenuItem value="representatives">{t('app.menu.representatives')}</MenuItem>
                        <MenuItem value="affiliates">{t('app.menu.affiliates')}</MenuItem>
                        <MenuItem value="marketers">{t('app.menu.marketers')}</MenuItem>
                    </TextField>
                    <TextField
                        select
                        label={t('app.withdraws.status')}
                        value={templateForm.status}
                        onChange={(event) => setTemplateForm((c) => ({ ...c, status: event.target.value }))}
                    >
                        <MenuItem value="draft">{t('app.agreements.status_draft')}</MenuItem>
                        <MenuItem value="approved">{t('app.agreements.status_approved', { defaultValue: 'Approved' })}</MenuItem>
                    </TextField>
                    <TextField
                        label={t('app.agreements.templateTerms')}
                        value={templateForm.terms}
                        onChange={(event) => setTemplateForm((c) => ({ ...c, terms: event.target.value }))}
                        multiline
                        minRows={3}
                    />
                </DialogContent>
                <DialogActions>
                    <Button onClick={() => setTemplatesOpen(false)}>{t('app.common.close')}</Button>
                    <Button
                        variant="contained"
                        disabled={templateState.isLoading || !templateForm.name.trim()}
                        onClick={submitTemplate}
                        data-testid="template-save"
                    >
                        {t('app.agreements.saveTemplate')}
                    </Button>
                </DialogActions>
            </Dialog>
        </Box>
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

export default Agreements;
