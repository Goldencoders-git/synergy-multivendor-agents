/**
 * Principals — the businesses the signed-in Administrator is explicitly
 * authorized to administer (P-04…P-08).
 *
 * The list is the SERVER's answer (`GET /principals`); this screen never
 * infers a Principal from a WordPress role. Grant, revoke, revalidate and
 * the legacy mapping report all re-authorize server-side, and a grant or
 * revoke always carries a reason.
 */

import React, { useMemo, useState } from 'react';
import { useTranslation } from 'react-i18next';
import { useSnackbar } from 'notistack';
import Box from '@mui/material/Box';
import Button from '@mui/material/Button';
import Card from '@mui/material/Card';
import CardContent from '@mui/material/CardContent';
import Chip from '@mui/material/Chip';
import TextField from '@mui/material/TextField';
import MenuItem from '@mui/material/MenuItem';
import Typography from '@mui/material/Typography';
import Dialog from '@mui/material/Dialog';
import DialogTitle from '@mui/material/DialogTitle';
import DialogContent from '@mui/material/DialogContent';
import DialogActions from '@mui/material/DialogActions';
import Alert from '@mui/material/Alert';
import {
    useListPrincipalsQuery,
    useListPrincipalAdminsQuery,
    useGrantPrincipalAdminMutation,
    useRevokePrincipalAdminMutation,
    useRevalidatePrincipalMutation,
    useListLegacyMappingsQuery,
    useRunLegacyScanMutation,
    useListPrincipalManagersQuery,
    useAssignPrincipalManagerMutation,
    useRevokePrincipalManagerMutation,
    useListPrincipalEscalationsQuery,
    useResolvePrincipalEscalationMutation,
} from '@api/rtk/smaAdminApi';
import { extractErrorMessage } from '@api/errorMessage';
import { PageHeader } from '@components/PageHeader';
import { DataTable } from '@components/DataTable';
import { ConfirmDialog } from '@components/ConfirmDialog';
import { EmptyState, ErrorState, StatusChip } from '@components/Atom';

export function Principals() {
    const { t } = useTranslation();
    const { enqueueSnackbar } = useSnackbar();
    const principalsQuery = useListPrincipalsQuery();
    const [selected, setSelected] = useState(null);
    const [legacyOpen, setLegacyOpen] = useState(false);
    const [revokeTarget, setRevokeTarget] = useState(null);
    const [reason, setReason] = useState('');
    const [grantUser, setGrantUser] = useState('');
    const [grantReason, setGrantReason] = useState('');

    const [grantAdmin, grantState] = useGrantPrincipalAdminMutation();
    const [revokeAdmin, revokeState] = useRevokePrincipalAdminMutation();
    const [revalidate, revalidateState] = useRevalidatePrincipalMutation();

    const items = principalsQuery.data?.items ?? [];
    const claimable = principalsQuery.data?.claimable ?? [];

    const columns = useMemo(
        () => [
            { field: 'label', headerName: t('app.principals.label'), flex: 1.2, minWidth: 180 },
            { field: 'key', headerName: t('app.principals.key'), flex: 1.6, minWidth: 220 },
            {
                field: 'mode',
                headerName: t('app.principals.mode'),
                width: 140,
                renderCell: (params) => (
                    <span>{t(params.row.mode === 'single' ? 'app.principal.single' : 'app.principal.multivendor')}</span>
                ),
            },
            {
                field: 'provider_state',
                headerName: t('app.principals.providerState'),
                width: 150,
                renderCell: (params) => (
                    <StatusChip
                        tone={params.row.available ? 'success' : 'warning'}
                        label={params.row.available ? t('app.principal.available') : t('app.principal.unavailable')}
                    />
                ),
            },
            {
                field: 'status',
                headerName: t('app.common.active'),
                width: 120,
                renderCell: (params) => <span>{params.row.status || '—'}</span>,
            },
            {
                field: 'actions',
                headerName: t('app.common.actions'),
                sortable: false,
                width: 150,
                renderCell: (params) => (
                    <Button size="small" variant="outlined" onClick={() => setSelected(params.row)}>
                        {t('app.principals.manageAccess')}
                    </Button>
                ),
            },
        ],
        [t]
    );

    if (principalsQuery.error) {
        return (
            <ErrorState
                error={{ status: principalsQuery.error.status, message: principalsQuery.error.message }}
                onRetry={principalsQuery.refetch}
            />
        );
    }

    return (
        <Box>
            <PageHeader title={t('app.principals.title')} subtitle={t('app.principals.subtitle')} />

            <Alert severity="info" sx={{ mb: 2 }}>
                {t('app.principals.scopeNote')}
            </Alert>

            {items.length === 0 && !principalsQuery.isLoading ? (
                <Card variant="outlined">
                    <CardContent>
                        <EmptyState
                            message={t('app.principals.empty')}
                            hint={t('app.principals.emptyHint')}
                        />
                        {claimable.length > 0 ? (
                            <Box sx={{ display: 'flex', gap: 1, flexWrap: 'wrap', justifyContent: 'center' }}>
                                {claimable.map((entry) => (
                                    <Chip key={entry.key} label={entry.label} variant="outlined" />
                                ))}
                            </Box>
                        ) : null}
                    </CardContent>
                </Card>
            ) : (
                <DataTable
                    rows={items.map((row) => ({ ...row, id: row.key }))}
                    columns={columns}
                    page={0}
                    pageSize={Math.max(1, items.length)}
                    total={items.length}
                    loading={principalsQuery.isFetching}
                    height={Math.max(280, Math.min(640, 120 + items.length * 52))}
                />
            )}

            <PrincipalManagersCard principals={items} />

            <PrincipalAccessDialog
                principal={selected}
                onClose={() => setSelected(null)}
                grantUser={grantUser}
                setGrantUser={setGrantUser}
                grantReason={grantReason}
                setGrantReason={setGrantReason}
                onGrant={async () => {
                    try {
                        await grantAdmin({
                            principal: selected.key,
                            targetUser: Number(grantUser),
                            reason: grantReason,
                        }).unwrap();
                        enqueueSnackbar(t('app.principals.granted'), { variant: 'success' });
                        setGrantUser('');
                        setGrantReason('');
                    } catch (error) {
                        enqueueSnackbar(extractErrorMessage(error, t('app.common.error')), { variant: 'error' });
                    }
                }}
                grantBusy={grantState.isLoading}
                onRevoke={(row) => {
                    setRevokeTarget(row);
                    setReason('');
                }}
                onRevalidate={async () => {
                    try {
                        const result = await revalidate({ principal: selected.key }).unwrap();
                        enqueueSnackbar(
                            t('app.principals.revalidated', { state: result?.state || '' }),
                            { variant: 'success' }
                        );
                    } catch (error) {
                        enqueueSnackbar(extractErrorMessage(error, t('app.common.error')), { variant: 'error' });
                    }
                }}
                revalidateBusy={revalidateState.isLoading}
                onOpenLegacy={() => setLegacyOpen(true)}
            />

            <ConfirmDialog
                open={Boolean(revokeTarget)}
                title={t('app.principals.revokeTitle')}
                message={t('app.principals.revokeMessage', {
                    user: revokeTarget ? revokeTarget.user_login || revokeTarget.user_id : '',
                })}
                busy={revokeState.isLoading}
                confirmLabel={t('app.principals.revoke')}
                onClose={() => setRevokeTarget(null)}
                onConfirm={async () => {
                    try {
                        await revokeAdmin({
                            principal: selected?.key,
                            targetUser: Number(revokeTarget.user_id),
                            reason,
                        }).unwrap();
                        enqueueSnackbar(t('app.principals.revoked'), { variant: 'success' });
                        setRevokeTarget(null);
                    } catch (error) {
                        enqueueSnackbar(extractErrorMessage(error, t('app.common.error')), { variant: 'error' });
                    }
                }}
            >
                <TextField
                    fullWidth
                    sx={{ mt: 2 }}
                    label={t('app.principals.reason')}
                    value={reason}
                    onChange={(event) => setReason(event.target.value)}
                    helperText={t('app.principals.reasonHint')}
                />
            </ConfirmDialog>

            <LegacyMappingsDialog open={legacyOpen} onClose={() => setLegacyOpen(false)} />
        </Box>
    );
}

function PrincipalAccessDialog({
    principal,
    onClose,
    grantUser,
    setGrantUser,
    grantReason,
    setGrantReason,
    onGrant,
    grantBusy,
    onRevoke,
    onRevalidate,
    revalidateBusy,
    onOpenLegacy,
}) {
    const { t } = useTranslation();
    const admins = useListPrincipalAdminsQuery(
        { principal: principal ? principal.key : '' },
        { skip: !principal }
    );

    return (
        <Dialog open={Boolean(principal)} onClose={onClose} maxWidth="md" fullWidth>
            <DialogTitle>
                {principal ? principal.label : ''}
                <Typography variant="caption" color="text.secondary" sx={{ display: 'block', mt: 0.5 }}>
                    {principal ? principal.key : ''}
                </Typography>
            </DialogTitle>
            <DialogContent dividers>
                <Typography variant="h6" sx={{ mb: 1 }}>
                    {t('app.principals.admins')}
                </Typography>
                {admins.error ? (
                    <ErrorState
                        error={{ status: admins.error.status, message: admins.error.message }}
                        onRetry={admins.refetch}
                    />
                ) : (
                    <DataTable
                        rows={(admins.data?.items ?? []).map((row) => ({ ...row, id: row.user_id }))}
                        columns={[
                            { field: 'user_id', headerName: t('app.principals.userId'), width: 100 },
                            { field: 'user_login', headerName: t('app.principals.userLogin'), flex: 1, minWidth: 140 },
                            { field: 'granted_at', headerName: t('app.principals.grantedAt'), width: 190 },
                            {
                                field: 'actions',
                                headerName: t('app.common.actions'),
                                sortable: false,
                                width: 130,
                                renderCell: (params) => (
                                    <Button size="small" color="error" onClick={() => onRevoke(params.row)}>
                                        {t('app.principals.revoke')}
                                    </Button>
                                ),
                            },
                        ]}
                        page={0}
                        pageSize={Math.max(1, admins.data?.items?.length ?? 1)}
                        total={admins.data?.total ?? 0}
                        loading={admins.isFetching}
                        height={240}
                        emptyHint={t('app.principals.noAdmins')}
                    />
                )}

                <Box sx={{ display: 'flex', gap: 2, flexWrap: 'wrap', mt: 3, alignItems: 'flex-start' }}>
                    <TextField
                        label={t('app.principals.targetUser')}
                        value={grantUser}
                        onChange={(event) => setGrantUser(event.target.value)}
                        helperText={t('app.principals.targetUserHint')}
                        sx={{ minWidth: 180 }}
                        inputProps={{ inputMode: 'numeric' }}
                    />
                    <TextField
                        label={t('app.principals.reason')}
                        value={grantReason}
                        onChange={(event) => setGrantReason(event.target.value)}
                        sx={{ minWidth: 240, flex: 1 }}
                    />
                    <Button
                        variant="contained"
                        onClick={onGrant}
                        disabled={grantBusy || !String(grantUser).trim()}
                    >
                        {t('app.principals.grant')}
                    </Button>
                </Box>

                <Box sx={{ display: 'flex', gap: 1, flexWrap: 'wrap', mt: 3 }}>
                    <Button variant="outlined" onClick={onRevalidate} disabled={revalidateBusy}>
                        {t('app.principals.revalidate')}
                    </Button>
                    <Button variant="outlined" onClick={onOpenLegacy}>
                        {t('app.principals.legacy')}
                    </Button>
                </Box>
            </DialogContent>
            <DialogActions>
                <Button onClick={onClose}>{t('app.common.close')}</Button>
            </DialogActions>
        </Dialog>
    );
}

function LegacyMappingsDialog({ open, onClose }) {
    const { t } = useTranslation();
    const { enqueueSnackbar } = useSnackbar();
    const query = useListLegacyMappingsQuery({}, { skip: !open });
    const [scan, scanState] = useRunLegacyScanMutation();
    const rows = query.data?.items ?? [];

    return (
        <Dialog open={open} onClose={onClose} maxWidth="md" fullWidth>
            <DialogTitle>{t('app.principals.legacyTitle')}</DialogTitle>
            <DialogContent dividers>
                <Alert severity="info" sx={{ mb: 2 }}>
                    {t('app.principals.legacyNote')}
                </Alert>
                {query.error ? (
                    <ErrorState
                        error={{ status: query.error.status, message: query.error.message }}
                        onRetry={query.refetch}
                    />
                ) : (
                    <DataTable
                        rows={rows.map((row, index) => ({ ...row, id: index }))}
                        columns={[
                            { field: 'legacy_type', headerName: t('app.principals.legacyType'), width: 140 },
                            { field: 'legacy_ref', headerName: t('app.principals.legacyRef'), flex: 1, minWidth: 120 },
                            { field: 'status', headerName: t('app.withdraws.status'), width: 130 },
                            { field: 'detail', headerName: t('app.principals.legacyDetail'), flex: 1.4, minWidth: 140 },
                        ]}
                        page={0}
                        pageSize={Math.max(1, rows.length)}
                        total={rows.length}
                        loading={query.isFetching}
                        height={260}
                        emptyHint={t('app.principals.legacyEmpty')}
                    />
                )}
            </DialogContent>
            <DialogActions>
                <Button
                    variant="outlined"
                    disabled={scanState.isLoading}
                    onClick={async () => {
                        try {
                            await scan().unwrap();
                            enqueueSnackbar(t('app.principals.scanDone'), { variant: 'success' });
                            query.refetch();
                        } catch (error) {
                            enqueueSnackbar(extractErrorMessage(error, t('app.common.error')), { variant: 'error' });
                        }
                    }}
                >
                    {t('app.principals.runScan')}
                </Button>
                <Button onClick={onClose}>{t('app.common.close')}</Button>
            </DialogActions>
        </Dialog>
    );
}

function PrincipalManagersCard({ principals }) {
    const { t } = useTranslation();
    const { enqueueSnackbar } = useSnackbar();
    const [principal, setPrincipal] = useState('');
    const [userId, setUserId] = useState('');
    const [reason, setReason] = useState('');
    const managersQuery = useListPrincipalManagersQuery({ principal }, { skip: !principal });
    const escalationsQuery = useListPrincipalEscalationsQuery({});
    const [assign, assignState] = useAssignPrincipalManagerMutation();
    const [revoke] = useRevokePrincipalManagerMutation();
    const [resolve] = useResolvePrincipalEscalationMutation();

    const managers = managersQuery.data?.items ?? managersQuery.data?.managers ?? [];
    const escalations = escalationsQuery.data?.items ?? [];

    async function onAssign() {
        try {
            await assign({ principal, userId: Number(userId), reason }).unwrap();
            enqueueSnackbar(t('app.principals.managerAssigned'), { variant: 'success' });
            setUserId('');
            setReason('');
            managersQuery.refetch();
        } catch (error) {
            enqueueSnackbar(extractErrorMessage(error, t('app.common.error')), { variant: 'error' });
        }
    }

    async function onRevoke(row) {
        try {
            await revoke({ principal: row.principal_key || row.principal || principal, userId: row.user_id || row.id }).unwrap();
            enqueueSnackbar(t('app.principals.managerRevoked'), { variant: 'success' });
            managersQuery.refetch();
        } catch (error) {
            enqueueSnackbar(extractErrorMessage(error, t('app.common.error')), { variant: 'error' });
        }
    }

    async function onResolve(row) {
        try {
            await resolve({ id: row.id, note: '' }).unwrap();
            enqueueSnackbar(t('app.principals.escalationResolved'), { variant: 'success' });
            escalationsQuery.refetch();
        } catch (error) {
            enqueueSnackbar(extractErrorMessage(error, t('app.common.error')), { variant: 'error' });
        }
    }

    return (
        <Box sx={{ mt: 4, display: 'grid', gap: 2 }}>
            <Typography variant="h6">{t('app.principals.managersTitle')}</Typography>
            <Alert severity="info">{t('app.principals.managersHint')}</Alert>
            <Box sx={{ display: 'flex', gap: 1, flexWrap: 'wrap', alignItems: 'flex-start' }}>
                <TextField
                    select
                    size="small"
                    label={t('app.principals.managerPrincipal')}
                    value={principal}
                    onChange={(event) => setPrincipal(event.target.value)}
                    sx={{ minWidth: 240 }}
                    inputProps={{ 'data-testid': 'manager-principal' }}
                >
                    {(principals ?? []).map((row) => (
                        <MenuItem key={row.key} value={row.key}>
                            {row.label || row.key}
                        </MenuItem>
                    ))}
                </TextField>
                <TextField
                    size="small"
                    label={t('app.principals.managerUserId')}
                    value={userId}
                    onChange={(event) => setUserId(event.target.value)}
                    inputProps={{ inputMode: 'numeric', 'data-testid': 'manager-user-id' }}
                    sx={{ width: 160 }}
                />
                <TextField
                    size="small"
                    label={t('app.principals.reason')}
                    value={reason}
                    onChange={(event) => setReason(event.target.value)}
                    sx={{ minWidth: 220 }}
                />
                <Button
                    variant="contained"
                    disabled={assignState.isLoading || !principal || !String(userId).trim()}
                    onClick={onAssign}
                    data-testid="manager-assign"
                >
                    {t('app.principals.assignManager')}
                </Button>
            </Box>
            {principal ? (
                managers.length === 0 ? (
                    <Typography variant="body2" color="text.secondary">
                        {t('app.principals.managersEmpty')}
                    </Typography>
                ) : (
                    <Box sx={{ display: 'grid', gap: 1 }}>
                        {managers.map((row, index) => (
                            <Box key={(row.user_id || row.id || index) + '-' + index} sx={{ display: 'flex', gap: 2, alignItems: 'center' }}>
                                <Typography variant="body2">
                                    #{row.user_id || row.id} — {row.display_name || row.user_login || ''} ({row.status || 'active'})
                                </Typography>
                                <Button size="small" color="error" onClick={() => onRevoke(row)}>
                                    {t('app.principals.revokeManager')}
                                </Button>
                            </Box>
                        ))}
                    </Box>
                )
            ) : null}

            <Typography variant="h6" sx={{ mt: 2 }}>
                {t('app.principals.escalationsTitle')}
            </Typography>
            {escalations.length === 0 ? (
                <Typography variant="body2" color="text.secondary">
                    {t('app.principals.escalationsEmpty')}
                </Typography>
            ) : (
                <Box sx={{ display: 'grid', gap: 1 }}>
                    {escalations.map((row) => (
                        <Box key={row.id} sx={{ display: 'flex', gap: 2, alignItems: 'center', flexWrap: 'wrap' }}>
                            <Typography variant="body2">
                                #{row.id} — {row.subject} ({row.status})
                            </Typography>
                            {row.status === 'open' || row.status === 'pending' ? (
                                <Button size="small" variant="outlined" onClick={() => onResolve(row)}>
                                    {t('app.principals.resolveEscalation')}
                                </Button>
                            ) : null}
                        </Box>
                    ))}
                </Box>
            )}
        </Box>
    );
}

export default Principals;
