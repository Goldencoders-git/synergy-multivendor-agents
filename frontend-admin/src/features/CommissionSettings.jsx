/**
 * Commission settings — read/write of the `representative-product-settings`
 * option through /commissions/settings. The type vocabulary is EXACTLY the
 * backend's fixed/percent (the legacy flat/percentage UI strings are not
 * written here — documented owner-decision); every entry validates with yup
 * before submit and the whole write is confirmed (financial).
 */

import React, { useEffect, useMemo, useState } from 'react';
import { useTranslation } from 'react-i18next';
import { useFormik, FormikProvider, Form } from 'formik';
import * as Yup from 'yup';
import Box from '@mui/material/Box';
import Typography from '@mui/material/Typography';
import Card from '@mui/material/Card';
import CardContent from '@mui/material/CardContent';
import Grid from '@mui/material/Grid';
import MenuItem from '@mui/material/MenuItem';
import TextField from '@mui/material/TextField';
import Button from '@mui/material/Button';
import SaveIcon from '@mui/icons-material/Save';
import { useSnackbar } from 'notistack';
import { extractErrorMessage } from '@api/errorMessage';
import {
    useFetchCommissionSettingsQuery,
    useSaveCommissionSettingsMutation,
} from '@api/rtk/smaAdminApi';
import { PageHeader } from '@components/PageHeader';
import { ConfirmDialog } from '@components/ConfirmDialog';
import { COMMISSION_TYPES } from '@utils/format';

const buildSchema = (t) =>
    Yup.object().shape({
        settings: Yup.object().test(
            'settings-valid',
            t('app.commissions.invalidSave'),
            (value) => {
                if (!value || typeof value !== 'object') {
                    return false;
                }
                return Object.values(value).every(
                    (entry) =>
                        ['fixed', 'percent'].includes(entry.type) &&
                        Number.isFinite(Number(entry.amount)) &&
                        Number(entry.amount) >= 0 &&
                        Number.isFinite(Number(entry.min)) &&
                        Number(entry.min) >= 0
                );
            }
        ),
    });

export function CommissionSettings() {
    const { t } = useTranslation();
    const { enqueueSnackbar } = useSnackbar();
    const query = useFetchCommissionSettingsQuery();
    const [saveSettings, { isLoading: saving }] = useSaveCommissionSettingsMutation();
    const [confirmOpen, setConfirmOpen] = useState(false);

    const initial = useMemo(
        () => ({
            settings: Object.fromEntries(
                (query.data?.settings ?? []).map((row) => [
                    String(row.term_id),
                    {
                        type: row.type || 'percent',
                        amount: row.amount ?? 0,
                        min: row.min ?? 0,
                    },
                ])
            ),
        }),
        [query.data]
    );

    const formik = useFormik({
        enableReinitialize: true,
        initialValues: initial,
        validationSchema: buildSchema(t),
        onSubmit: () => setConfirmOpen(true),
    });

    useEffect(() => {
        if (formik.errors.settings && formik.submitCount > 0) {
            enqueueSnackbar(t('app.commissions.invalidSave'), { variant: 'error' });
        }
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [formik.errors.settings, formik.submitCount]);

    if (query.error) {
        return (
            <Box>
                <PageHeader title={t('app.commissions.settingsTitle')} />
                <Box color="error.main">{query.error.message}</Box>
            </Box>
        );
    }

    const rows = query.data?.settings ?? [];

    return (
        <Box>
            <PageHeader
                title={t('app.commissions.settingsTitle')}
                subtitle={t('app.commissions.settingsIntro')}
                actions={
                    <Button
                        variant="contained"
                        startIcon={<SaveIcon />}
                        disabled={saving || query.isFetching}
                        onClick={formik.handleSubmit}
                    >
                        {t('app.common.save')}
                    </Button>
                }
            />

            <Card variant="outlined">
                <CardContent>
                    <FormikProvider value={formik}>
                        <Form>
                            <Grid container spacing={2} sx={{ mb: 1 }}>
                                <Grid item xs={4}>
                                    <Typography variant="subtitle2">{t('app.commissions.category')}</Typography>
                                </Grid>
                                <Grid item xs={2}>
                                    <Typography variant="subtitle2">{t('app.commissions.type')}</Typography>
                                </Grid>
                                <Grid item xs={3}>
                                    <Typography variant="subtitle2">{t('app.commissions.amount')}</Typography>
                                </Grid>
                                <Grid item xs={3}>
                                    <Typography variant="subtitle2">{t('app.commissions.min')}</Typography>
                                </Grid>
                            </Grid>

                            {rows.map((row) => {
                                const key = String(row.term_id);
                                const entry = formik.values.settings?.[key] ?? { type: 'percent', amount: 0, min: 0 };
                                return (
                                    <Grid container spacing={2} key={key} sx={{ alignItems: 'center', py: 0.5 }}>
                                        <Grid item xs={4}>
                                            <Typography variant="body2">{row.name || '#' + row.term_id}</Typography>
                                        </Grid>
                                        <Grid item xs={2}>
                                            <TextField
                                                select
                                                fullWidth
                                                size="small"
                                                name={'settings.' + key + '.type'}
                                                value={entry.type}
                                                onChange={formik.handleChange}
                                            >
                                                {COMMISSION_TYPES.map((type) => (
                                                    <MenuItem key={type.value} value={type.value}>
                                                        {t(type.label)}
                                                    </MenuItem>
                                                ))}
                                            </TextField>
                                        </Grid>
                                        <Grid item xs={3}>
                                            <TextField
                                                fullWidth
                                                size="small"
                                                type="number"
                                                inputProps={{ min: 0, step: '0.01' }}
                                                name={'settings.' + key + '.amount'}
                                                value={entry.amount}
                                                onChange={formik.handleChange}
                                            />
                                        </Grid>
                                        <Grid item xs={3}>
                                            <TextField
                                                fullWidth
                                                size="small"
                                                type="number"
                                                inputProps={{ min: 0, step: '1' }}
                                                name={'settings.' + key + '.min'}
                                                value={entry.min}
                                                onChange={formik.handleChange}
                                            />
                                        </Grid>
                                    </Grid>
                                );
                            })}

                            <button type="submit" style={{ display: 'none' }} aria-hidden="true" />
                        </Form>
                    </FormikProvider>
                </CardContent>
            </Card>

            <ConfirmDialog
                open={confirmOpen}
                title={t('app.commissions.settingsTitle')}
                message={t('app.commissions.confirmSave')}
                busy={saving}
                onClose={() => setConfirmOpen(false)}
                onConfirm={async () => {
                    setConfirmOpen(false);
                    try {
                        await saveSettings(formik.values.settings).unwrap();
                        enqueueSnackbar(t('app.common.savedSuccessfully'), { variant: 'success' });
                    } catch (error) {
                        // D-5 fix (phase-3.1): read the normalized server
                        // message (error.message), keep the RTK-standard
                        // error.data.message compatible, then the localized
                        // copy as the last resort.
                        enqueueSnackbar(extractErrorMessage(error, t('app.commissions.invalidSave')), { variant: 'error' });
                    }
                }}
            />
        </Box>
    );
}

export default CommissionSettings;
