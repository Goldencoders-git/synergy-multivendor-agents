/**
 * Verifications — the review queue for submitted personal or address
 * documents, with approve/reject through the hardened admin-ajax gate and an
 * explicit confirmation dialog.
 *
 * Parity items completed here (all read-only or existing write paths):
 *   - server-side search (user_login / user_email / display_name);
 *   - "not submitted" filter (server narrowing, mirrors the classic column);
 *   - per-document-kind filter (personal / address);
 *   - detail drawer with the identity block (national code, contact),
 *     the bank/shaba block and a SAFE document preview (the URL comes from
 *     the administrator-only representative detail route; a missing or
 *     unreadable document renders a message, never a broken frame);
 *   - related-orders action (the existing commission-orders screen).
 *
 * The classic PHP verification screen stays registered: this screen is not
 * yet a full replacement for every legacy action.
 */

import React, { useEffect, useMemo, useState } from 'react';
import { useTranslation } from 'react-i18next';
import { useNavigate } from 'react-router-dom';
import Box from '@mui/material/Box';
import Button from '@mui/material/Button';
import MenuItem from '@mui/material/MenuItem';
import TextField from '@mui/material/TextField';
import Drawer from '@mui/material/Drawer';
import Typography from '@mui/material/Typography';
import Divider from '@mui/material/Divider';
import Alert from '@mui/material/Alert';
import IconButton from '@mui/material/IconButton';
import Link from '@mui/material/Link';
import CloseIcon from '@mui/icons-material/Close';
import CheckIcon from '@mui/icons-material/Check';
import CloseRoundedIcon from '@mui/icons-material/Close';
import ReceiptLongRoundedIcon from '@mui/icons-material/ReceiptLongRounded';
import {
    useListRepresentativesQuery,
    useFetchRepresentativeQuery,
} from '@api/rtk/smaAdminApi';
import { useRepresentativeActions } from '@hooks/useRepresentativeActions';
import { PageHeader } from '@components/PageHeader';
import { DataTable } from '@components/DataTable';
import { ConfirmDialog } from '@components/ConfirmDialog';
import { VerificationStatusChip, ErrorState, StatusChip } from '@components/Atom';

const STATUS_FILTERS = [
    { value: 'submitted', labelKey: 'app.docsStatus.submitted' },
    { value: 'not_submitted', labelKey: 'app.verifications.notSubmitted' },
    { value: 'approved', labelKey: 'app.docsStatus.approved' },
    { value: 'rejected', labelKey: 'app.docsStatus.rejected' },
];

export function Verifications() {
    const { t } = useTranslation();
    const navigate = useNavigate();
    const [kind, setKind] = useState('personal'); // verification document type
    const [status, setStatus] = useState('submitted');
    const [search, setSearch] = useState('');
    const [debounced, setDebounced] = useState('');
    const [page, setPage] = useState(0);
    const [pageSize, setPageSize] = useState(10);
    const [pendingAction, setPendingAction] = useState(null);
    const [detailId, setDetailId] = useState(null);

    useEffect(() => {
        const timer = setTimeout(() => {
            setDebounced(search.trim());
            setPage(0);
        }, 300);
        return () => clearTimeout(timer);
    }, [search]);

    /* D-03: the pending queue is filtered SERVER-side, so it agrees with
     * the menu badge and no representative is hidden on a later page. The
     * "not submitted" view is also narrowed by the server. Approved/rejected
     * narrow the current page only — labelled in the UI. */
    const query = useListRepresentativesQuery({
        page: page + 1,
        per_page: pageSize,
        ...(debounced ? { search: debounced } : {}),
        ...(status === 'submitted' ? { verification: 'pending' } : {}),
        ...(status === 'not_submitted' ? { verification: 'unsubmitted' } : {}),
    });
    const { busy, setVerificationStatus } = useRepresentativeActions();

    const metaKey = (row) =>
        kind === 'personal' ? row.personal_verify_status : row.address_verify_status;

    const rows = useMemo(() => {
        const items = query.data?.items ?? [];
        if (status === 'not_submitted') {
            /* Server already narrowed to users with no document submitted;
             * the per-kind view keeps the "no document" meaning. */
            return items.filter((row) => !metaKey(row));
        }
        if (status === 'submitted') {
            return items.filter((row) => metaKey(row) === 'submitted');
        }
        return items.filter((row) => metaKey(row) === status);
    }, [query.data, status, kind]);

    const columns = useMemo(
        () => [
            { field: 'id', headerName: t('app.representatives.id'), width: 80 },
            {
                field: 'display_name',
                headerName: t('app.representatives.displayName'),
                flex: 1,
                minWidth: 160,
                renderCell: (params) => (
                    <Link
                        component="button"
                        type="button"
                        underline="hover"
                        onClick={() => setDetailId(params.row.id)}
                    >
                        {params.row.display_name || params.row.user_login || '#' + params.row.id}
                    </Link>
                ),
            },
            {
                field: 'doc_status',
                headerName: t('app.verifications.status'),
                width: 160,
                renderCell: (params) => <VerificationStatusChip status={metaKey(params.row)} />,
                /* MUI X v8 signature: (value, row, …) — the legacy
                 * valueGetter(params) crashed the whole queue (phase-3 D-2). */
                valueGetter: (value, row) => (row ? metaKey(row) : ''),
            },
            {
                field: 'actions',
                headerName: t('app.common.actions'),
                sortable: false,
                width: 320,
                renderCell: (params) => (
                    <Box sx={{ display: 'flex', gap: 0.5, flexWrap: 'wrap' }}>
                        <Button
                            size="small"
                            variant="outlined"
                            disabled={busy}
                            onClick={() => setDetailId(params.row.id)}
                        >
                            {t('app.verifications.details')}
                        </Button>
                        <Button
                            size="small"
                            variant="outlined"
                            color="success"
                            startIcon={<CheckIcon />}
                            disabled={busy}
                            onClick={() => setPendingAction({ id: params.row.id, next: 'approved' })}
                        >
                            {t('app.common.confirm')}
                        </Button>
                        <Button
                            size="small"
                            variant="outlined"
                            color="error"
                            startIcon={<CloseRoundedIcon />}
                            disabled={busy}
                            onClick={() => setPendingAction({ id: params.row.id, next: 'rejected' })}
                        >
                            {t('app.common.delete')}
                        </Button>
                    </Box>
                ),
            },
        ],
        [t, kind, busy]
    );

    return (
        <Box>
            <PageHeader
                title={t('app.menu.verifications')}
                subtitle={t('app.representatives.subtitle')}
                actions={
                    <Box sx={{ display: 'flex', gap: 1, flexWrap: 'wrap' }}>
                        <TextField
                            size="small"
                            label={t('app.common.search')}
                            value={search}
                            onChange={(event) => setSearch(event.target.value)}
                            sx={{ minWidth: 210 }}
                        />
                        <TextField
                            select
                            size="small"
                            label={t('app.representatives.docs')}
                            value={kind}
                            onChange={(event) => {
                                setKind(event.target.value);
                                setPage(0);
                            }}
                            sx={{ minWidth: 150 }}
                        >
                            <MenuItem value="personal">{t('app.representatives.personal')}</MenuItem>
                            <MenuItem value="address">{t('app.representatives.address')}</MenuItem>
                        </TextField>
                        <TextField
                            select
                            size="small"
                            label={t('app.withdraws.status')}
                            value={status}
                            onChange={(event) => {
                                setStatus(event.target.value);
                                setPage(0);
                            }}
                            sx={{ minWidth: 170 }}
                        >
                            {STATUS_FILTERS.map((filter) => (
                                <MenuItem key={filter.value} value={filter.value}>
                                    {t(filter.labelKey)}
                                </MenuItem>
                            ))}
                        </TextField>
                    </Box>
                }
            />

            {status === 'approved' || status === 'rejected' ? (
                <Alert severity="info" sx={{ mb: 2 }}>
                    {t('app.verifications.pageFilterNote')}
                </Alert>
            ) : null}

            {query.error ? (
                <ErrorState error={{ status: query.error.status, message: query.error.message }} onRetry={query.refetch} />
            ) : (
                <DataTable
                    rows={rows}
                    columns={columns}
                    page={page}
                    pageSize={pageSize}
                    total={status === 'approved' || status === 'rejected'
                        ? rows.length
                        : (query.data?.total ?? rows.length)}
                    loading={query.isFetching}
                    onPageChange={setPage}
                    onPageSizeChange={(next) => {
                        setPageSize(next);
                        setPage(0);
                    }}
                    height={560}
                    emptyHint={t('app.common.noItems')}
                />
            )}

            <ConfirmDialog
                open={Boolean(pendingAction)}
                title={t('app.menu.verifications')}
                message={
                    pendingAction
                        ? t('app.verifications.confirm', {
                              id: pendingAction.id,
                              status: t(pendingAction.next === 'approved' ? 'app.docsStatus.approved' : 'app.docsStatus.rejected'),
                          })
                        : ''
                }
                busy={busy}
                onClose={() => setPendingAction(null)}
                onConfirm={async () => {
                    const action = pendingAction;
                    setPendingAction(null);
                    await setVerificationStatus(action.id, action.next, kind);
                }}
            />

            <VerificationDetail
                userId={detailId}
                kind={kind}
                onClose={() => setDetailId(null)}
                onRelatedOrders={(id) => navigate('/commissions/orders?user_id=' + id)}
                onDecide={(id, next) => setPendingAction({ id, next })}
                busy={busy}
            />
        </Box>
    );
}

function InfoRow({ label, value }) {
    return (
        <Box sx={{ display: 'flex', justifyContent: 'space-between', gap: 2, py: 0.5 }}>
            <Typography variant="body2" color="text.secondary">
                {label}
            </Typography>
            <Typography variant="body2" sx={{ wordBreak: 'break-all', textAlign: 'end' }}>
                {value || '—'}
            </Typography>
        </Box>
    );
}

function VerificationDetail({ userId, kind, onClose, onRelatedOrders, onDecide, busy }) {
    const { t } = useTranslation();
    const detail = useFetchRepresentativeQuery(userId, { skip: !userId });
    const data = detail.data || {};
    const info = (kind === 'personal' ? data.personal_info : data.address_info) || {};
    const files = Array.isArray(info.files) ? info.files : [];
    const status = kind === 'personal' ? data.personal_verify_status : data.address_verify_status;

    return (
        <Drawer
            anchor="end"
            open={Boolean(userId)}
            onClose={onClose}
            PaperProps={{ sx: { width: { xs: '100%', sm: 480 }, p: 3 } }}
        >
            <Box sx={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', mb: 2 }}>
                <Typography variant="h6">
                    {t('app.verifications.details')} #{userId || ''}
                </Typography>
                <IconButton onClick={onClose} aria-label={t('app.common.close')}>
                    <CloseIcon />
                </IconButton>
            </Box>

            {detail.isFetching ? <Typography variant="body2">{t('app.common.loading')}</Typography> : null}
            {detail.error ? (
                <Alert severity="error">
                    {detail.error.status === 404
                        ? t('app.verifications.notFound')
                        : (detail.error.message || t('app.common.error'))}
                </Alert>
            ) : null}

            {detail.data ? (
                <>
                    <Box sx={{ display: 'flex', gap: 1, mb: 2 }}>
                        <VerificationStatusChip status={status} />
                        <StatusChip tone="info" label={data.user_login || '—'} />
                    </Box>

                    <Typography variant="subtitle2" sx={{ mt: 1 }}>
                        {t('app.verifications.identity')}
                    </Typography>
                    <Divider sx={{ mb: 1 }} />
                    <InfoRow label={t('app.representatives.displayName')} value={data.display_name} />
                    <InfoRow label={t('app.verifications.fullName')} value={[info.firstname, info.lastname].filter(Boolean).join(' ')} />
                    <InfoRow label={t('app.verifications.nationalCode')} value={info.nationalcode} />
                    <InfoRow label={t('app.verifications.mobile')} value={info.mobile} />
                    <InfoRow label={t('app.verifications.phone')} value={info.tel} />
                    <InfoRow label={t('app.verifications.email')} value={info.email || data.user_email} />

                    <Typography variant="subtitle2" sx={{ mt: 2 }}>
                        {t('app.verifications.bank')}
                    </Typography>
                    <Divider sx={{ mb: 1 }} />
                    <InfoRow label={t('app.verifications.bankName')} value={info.bank} />
                    <InfoRow label={t('app.verifications.shaba')} value={info.shaba} />

                    {info.description ? (
                        <Alert severity="info" sx={{ mt: 2 }}>
                            {info.description}
                        </Alert>
                    ) : null}

                    <Typography variant="subtitle2" sx={{ mt: 2 }}>
                        {t('app.verifications.documents')}
                    </Typography>
                    <Divider sx={{ mb: 1 }} />
                    {files.length === 0 ? (
                        <Alert severity="warning">{t('app.verifications.noDocuments')}</Alert>
                    ) : (
                        <Box sx={{ display: 'flex', flexDirection: 'column', gap: 1.5 }}>
                            {files.map((file, index) => {
                                const url = file && typeof file === 'object' ? file.url : '';
                                const type = file && typeof file === 'object' ? file.type : '';
                                if (!url) {
                                    return (
                                        <Alert key={index} severity="warning">
                                            {t('app.verifications.missingDocument')}
                                        </Alert>
                                    );
                                }
                                return (
                                    <Box key={index}>
                                        <Link href={url} target="_blank" rel="noopener noreferrer">
                                            {t('app.verifications.openDocument')} {type ? '(' + type + ')' : ''}
                                        </Link>
                                        <Box
                                            component="img"
                                            src={url}
                                            alt={t('app.verifications.documentAlt')}
                                            sx={{
                                                display: 'block',
                                                mt: 1,
                                                width: '100%',
                                                maxHeight: 260,
                                                objectFit: 'contain',
                                                border: '1px solid',
                                                borderColor: 'divider',
                                                borderRadius: 1,
                                                backgroundColor: 'grey.50',
                                            }}
                                        />
                                    </Box>
                                );
                            })}
                        </Box>
                    )}

                    <Box sx={{ display: 'flex', gap: 1, flexWrap: 'wrap', mt: 3 }}>
                        <Button
                            variant="outlined"
                            startIcon={<ReceiptLongRoundedIcon />}
                            onClick={() => onRelatedOrders(data.id)}
                        >
                            {t('app.verifications.relatedOrders')}
                        </Button>
                        <Button
                            variant="contained"
                            color="success"
                            disabled={busy}
                            onClick={() => onDecide(data.id, 'approved')}
                        >
                            {t('app.common.confirm')}
                        </Button>
                        <Button
                            variant="outlined"
                            color="error"
                            disabled={busy}
                            onClick={() => onDecide(data.id, 'rejected')}
                        >
                            {t('app.common.delete')}
                        </Button>
                    </Box>
                </>
            ) : null}
        </Drawer>
    );
}

export default Verifications;
