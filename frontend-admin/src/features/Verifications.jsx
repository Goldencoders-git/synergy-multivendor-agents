/**
 * Verifications — the pending-review queue (submitted personal or address
 * documents), approve/reject through the hardened admin-ajax gate with an
 * explicit confirmation dialog (a deny/permission error surfaces as a
 * snackbar; nothing is retried silently).
 */

import React, { useMemo, useState } from 'react';
import { useTranslation } from 'react-i18next';
import { useNavigate } from 'react-router-dom';
import Box from '@mui/material/Box';
import Button from '@mui/material/Button';
import MenuItem from '@mui/material/MenuItem';
import TextField from '@mui/material/TextField';
import CheckIcon from '@mui/icons-material/Check';
import CloseIcon from '@mui/icons-material/Close';
import { useListRepresentativesQuery } from '@api/rtk/smaAdminApi';
import { useRepresentativeActions } from '@hooks/useRepresentativeActions';
import { PageHeader } from '@components/PageHeader';
import { DataTable } from '@components/DataTable';
import { ConfirmDialog } from '@components/ConfirmDialog';
import { VerificationStatusChip, ErrorState } from '@components/Atom';

const STATUS_FILTERS = [
    { value: 'submitted', labelKey: 'app.docsStatus.submitted' },
    { value: 'approved', labelKey: 'app.docsStatus.approved' },
    { value: 'rejected', labelKey: 'app.docsStatus.rejected' },
];

export function Verifications() {
    const { t } = useTranslation();
    const navigate = useNavigate();
    const [kind, setKind] = useState('personal'); // verification document type
    const [status, setStatus] = useState('submitted');
    const [page, setPage] = useState(0);
    const [pageSize, setPageSize] = useState(10);
    const [pendingAction, setPendingAction] = useState(null);

    const query = useListRepresentativesQuery({ page: page + 1, per_page: pageSize });
    const { busy, setVerificationStatus } = useRepresentativeActions();

    const metaKey = (row) =>
        kind === 'personal' ? row.personal_verify_status : row.address_verify_status;

    const rows = useMemo(() => {
        const items = query.data?.items ?? [];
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
                width: 240,
                renderCell: (params) => (
                    <Box sx={{ display: 'flex', gap: 0.5 }}>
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
                            startIcon={<CloseIcon />}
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
                    <Box sx={{ display: 'flex', gap: 1 }}>
                        <TextField
                            select
                            size="small"
                            label={t('app.representatives.docs')}
                            value={kind}
                            onChange={(event) => setKind(event.target.value)}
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
                            onChange={(event) => setStatus(event.target.value)}
                            sx={{ minWidth: 150 }}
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

            {query.error ? (
                <ErrorState error={{ status: query.error.status, message: query.error.message }} onRetry={query.refetch} />
            ) : (
                <DataTable
                    rows={rows}
                    columns={columns}
                    page={page}
                    pageSize={pageSize}
                    total={rows.length}
                    loading={query.isFetching}
                    onPageChange={setPage}
                    onPageSizeChange={(next) => {
                        setPageSize(next);
                        setPage(0);
                    }}
                    height={560}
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

            <Button size="small" onClick={() => navigate('/representatives')} sx={{ mt: 2 }}>
                {t('app.representatives.detail')}
            </Button>
        </Box>
    );
}

export default Verifications;
