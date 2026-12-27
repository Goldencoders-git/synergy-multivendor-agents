/**
 * Commercial module switches (Workstream F).
 *
 * The write endpoint accepts exactly the five supported module keys:
 * representatives, affiliates, marketers, attribution and settlements
 * (PO-SETTLEMENT-01). Enabling Settlement is a configuration change only —
 * no real payment is dispatched by this screen.
 */

import React, { useEffect, useState } from 'react';
import { useTranslation } from 'react-i18next';
import { useSnackbar } from 'notistack';
import Box from '@mui/material/Box';
import Card from '@mui/material/Card';
import CardContent from '@mui/material/CardContent';
import Switch from '@mui/material/Switch';
import FormControlLabel from '@mui/material/FormControlLabel';
import Button from '@mui/material/Button';
import Typography from '@mui/material/Typography';
import Alert from '@mui/material/Alert';
import { useFetchModulesQuery, useUpdateModulesMutation } from '@api/rtk/smaAdminApi';
import { extractErrorMessage } from '@api/errorMessage';
import { PageHeader } from '@components/PageHeader';
import { ConfirmDialog } from '@components/ConfirmDialog';
import { ErrorState, TableSkeleton, StatusChip } from '@components/Atom';

const TOGGLEABLE = ['representatives', 'affiliates', 'marketers', 'attribution', 'settlements'];
/* No module is read-only any more. The list stays so a future module can be
 * shown without a switch. */
const READ_ONLY = [];

export function Modules() {
    const { t } = useTranslation();
    const { enqueueSnackbar } = useSnackbar();
    const query = useFetchModulesQuery();
    const [update, updateState] = useUpdateModulesMutation();
    const [draft, setDraft] = useState(null);
    const [confirmOpen, setConfirmOpen] = useState(false);

    const serverModules = query.data?.modules ?? null;

    useEffect(() => {
        if (serverModules) {
            setDraft({ ...serverModules });
        }
    }, [serverModules]);

    if (query.error) {
        return (
            <ErrorState
                error={{ status: query.error.status, message: query.error.message }}
                onRetry={query.refetch}
            />
        );
    }
    if (!draft) {
        return <TableSkeleton rows={5} />;
    }

    const changed = TOGGLEABLE.some((key) => Boolean(draft[key]) !== Boolean(serverModules?.[key]));

    return (
        <Box>
            <PageHeader
                title={t('app.modules.title')}
                subtitle={t('app.modules.subtitle')}
                actions={
                    <Button
                        variant="contained"
                        disabled={!changed || updateState.isLoading}
                        onClick={() => setConfirmOpen(true)}
                    >
                        {t('app.common.save')}
                    </Button>
                }
            />

            <Alert severity="warning" sx={{ mb: 2 }}>
                {t('app.modules.warning')}
            </Alert>

            <Card variant="outlined">
                <CardContent>
                    <Typography variant="h6" sx={{ mb: 2 }}>
                        {t('app.modules.commercial')}
                    </Typography>
                    <Box sx={{ display: 'flex', flexDirection: 'column', gap: 1 }}>
                        {TOGGLEABLE.map((key) => (
                            <Box
                                key={key}
                                sx={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', py: 0.5 }}
                            >
                                <Box>
                                    <Typography variant="body1">{t('app.modules.key_' + key)}</Typography>
                                    <Typography variant="caption" color="text.secondary">
                                        {t('app.modules.hint_' + key)}
                                    </Typography>
                                </Box>
                                <FormControlLabel
                                    control={
                                        <Switch
                                            checked={Boolean(draft[key])}
                                            onChange={(event) =>
                                                setDraft({ ...draft, [key]: event.target.checked })
                                            }
                                            inputProps={{ 'aria-label': t('app.modules.key_' + key) }}
                                        />
                                    }
                                    label={draft[key] ? t('app.common.active') : t('app.common.inactive')}
                                />
                            </Box>
                        ))}
                        {READ_ONLY.map((key) => (
                            <Box
                                key={key}
                                sx={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', py: 0.5 }}
                            >
                                <Box>
                                    <Typography variant="body1">{t('app.modules.key_' + key)}</Typography>
                                    <Typography variant="caption" color="text.secondary">
                                        {t('app.modules.readOnlyHint')}
                                    </Typography>
                                </Box>
                                <StatusChip
                                    tone={draft[key] ? 'success' : 'neutral'}
                                    label={draft[key] ? t('app.common.active') : t('app.common.inactive')}
                                />
                            </Box>
                        ))}
                    </Box>
                </CardContent>
            </Card>

            <ConfirmDialog
                open={confirmOpen}
                title={t('app.modules.confirmTitle')}
                message={t('app.modules.confirmMessage')}
                busy={updateState.isLoading}
                onClose={() => setConfirmOpen(false)}
                onConfirm={async () => {
                    const payload = {};
                    TOGGLEABLE.forEach((key) => {
                        payload[key] = Boolean(draft[key]);
                    });
                    try {
                        await update(payload).unwrap();
                        enqueueSnackbar(t('app.common.savedSuccessfully'), { variant: 'success' });
                        setConfirmOpen(false);
                    } catch (error) {
                        enqueueSnackbar(extractErrorMessage(error, t('app.common.error')), { variant: 'error' });
                    }
                }}
            />
        </Box>
    );
}

export default Modules;
