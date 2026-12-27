/**
 * Settings — representative defaults (PO-ADMIN-02).
 *
 * Three explicit layers, highest precedence first:
 *   representative override → business (principal) default → system default.
 *
 * A default is used only when a NEW record is created. No save on this screen
 * rewrites an existing representative's settings, and the server has no code
 * path that does so. An empty field means "inherit the next layer".
 */

import React, { useEffect, useMemo, useState } from 'react';
import { useTranslation } from 'react-i18next';
import { Link } from 'react-router-dom';
import { useSnackbar } from 'notistack';
import Box from '@mui/material/Box';
import Button from '@mui/material/Button';
import Card from '@mui/material/Card';
import CardContent from '@mui/material/CardContent';
import TextField from '@mui/material/TextField';
import MenuItem from '@mui/material/MenuItem';
import Typography from '@mui/material/Typography';
import Alert from '@mui/material/Alert';
import Checkbox from '@mui/material/Checkbox';
import FormControlLabel from '@mui/material/FormControlLabel';
import {
    useFetchEcosystemSettingsQuery,
    useSaveRepresentativeDefaultsMutation,
    useSavePaymentGatewaySettingsMutation,
} from '@api/rtk/smaAdminApi';
import { extractErrorMessage } from '@api/errorMessage';
import { PageHeader } from '@components/PageHeader';
import { ErrorState, TableSkeleton, StatusChip } from '@components/Atom';

const EMPTY = { label: '', commission_type: '', commission: '' };

export function Settings() {
    const { t } = useTranslation();
    const { enqueueSnackbar } = useSnackbar();
    const query = useFetchEcosystemSettingsQuery();
    const [save, saveState] = useSaveRepresentativeDefaultsMutation();
    const [saveGateway, gatewayState] = useSavePaymentGatewaySettingsMutation();

    const [system, setSystem] = useState(EMPTY);
    const [scope, setScope] = useState('principals');
    const [targetId, setTargetId] = useState('');
    const [override, setOverride] = useState(EMPTY);
    const [gatewayAdapter, setGatewayAdapter] = useState('');
    const [gatewaySecret, setGatewaySecret] = useState('');
    const [gatewayClearSecret, setGatewayClearSecret] = useState(false);

    const defaults = query.data?.defaults;
    const commissionTypes = defaults?.commissionTypes ?? [];

    useEffect(() => {
        if (query.data?.representative) {
            setSystem({
                label: query.data.representative.label || '',
                commission_type: query.data.representative.commission_type || '',
                commission: query.data.representative.commission || '',
            });
        }
    }, [query.data]);

    /* The stored override for the selected layer + target, shown so the
     * operator edits the real value instead of a blank guess. */
    useEffect(() => {
        const layers = defaults?.layers;
        if (!layers) {
            return;
        }
        const key = String(targetId || '');
        const layer = key && layers[scope] ? layers[scope][key] : null;
        setOverride(layer ? { ...EMPTY, ...layer } : EMPTY);
    }, [defaults, scope, targetId]);

    const gateway = query.data?.payment_gateway;

    useEffect(() => {
        if (gateway && typeof gateway.adapter === 'string') {
            setGatewayAdapter(gateway.adapter);
        }
    }, [gateway]);

    const precedence = useMemo(
        () => (defaults?.precedence ?? []).map((layer) => t('app.settings.precedence_' + layer)),
        [defaults, t]
    );

    if (query.error) {
        return (
            <ErrorState
                error={{ status: query.error.status, message: query.error.message }}
                onRetry={query.refetch}
            />
        );
    }
    if (!query.data) {
        return <TableSkeleton rows={5} />;
    }

    const settings = query.data;

    const submit = async (payloadScope, id, values) => {
        try {
            await save({ scope: payloadScope, targetId: id, values }).unwrap();
            enqueueSnackbar(t('app.common.savedSuccessfully'), { variant: 'success' });
        } catch (error) {
            enqueueSnackbar(extractErrorMessage(error, t('app.common.error')), { variant: 'error' });
        }
    };

    const submitGateway = async () => {
        try {
            await saveGateway({
                adapter: gatewayAdapter,
                callback_secret: gatewaySecret,
                clear_secret: gatewayClearSecret,
            }).unwrap();
            setGatewaySecret('');
            setGatewayClearSecret(false);
            enqueueSnackbar(t('app.common.savedSuccessfully'), { variant: 'success' });
        } catch (error) {
            enqueueSnackbar(extractErrorMessage(error, t('app.common.error')), { variant: 'error' });
        }
    };

    const field = (values, setValues, key) => (
        <TextField
            key={key}
            size="small"
            fullWidth
            label={t('app.settings.field_' + key)}
            value={values[key] ?? ''}
            onChange={(event) => setValues({ ...values, [key]: event.target.value })}
            {...(key === 'commission_type' ? { select: true } : {})}
            {...(key === 'commission' ? { type: 'number', inputProps: { min: 0, step: '0.01' } } : {})}
        >
            {key === 'commission_type'
                ? [
                      <MenuItem key="" value="">
                          {t('app.settings.inherit')}
                      </MenuItem>,
                      ...commissionTypes.map((type) => (
                          <MenuItem key={type} value={type}>
                              {type}
                          </MenuItem>
                      )),
                  ]
                : null}
        </TextField>
    );

    return (
        <Box>
            <PageHeader
                title={t('app.settings.title')}
                subtitle={t('app.settings.subtitle')}
                actions={
                    <Button component={Link} to="/modules" variant="outlined">
                        {t('app.menu.modules')}
                    </Button>
                }
            />

            <Alert severity="info" sx={{ mb: 2 }}>
                {t('app.settings.precedenceNote')}
            </Alert>

            <Card variant="outlined" sx={{ mb: 2 }}>
                <CardContent>
                    <Typography variant="h6" sx={{ mb: 1 }}>
                        {t('app.settings.systemLayer')}
                    </Typography>
                    <Typography variant="caption" color="text.secondary">
                        {t('app.settings.layerNote')}
                    </Typography>
                    <Box sx={{ display: 'grid', gap: 2, mt: 2, maxWidth: 520 }}>
                        {['label', 'commission_type', 'commission'].map((key) => field(system, setSystem, key))}
                    </Box>
                    <Box sx={{ mt: 2 }}>
                        <Button
                            variant="contained"
                            disabled={saveState.isLoading}
                            onClick={() => submit('system', 0, system)}
                        >
                            {t('app.common.save')}
                        </Button>
                    </Box>
                </CardContent>
            </Card>

            <Card variant="outlined" sx={{ mb: 2 }}>
                <CardContent>
                    <Typography variant="h6" sx={{ mb: 1 }}>
                        {t('app.settings.overrideLayer')}
                    </Typography>
                    <Typography variant="caption" color="text.secondary">
                        {t('app.settings.overrideNote')}
                    </Typography>
                    <Box sx={{ display: 'grid', gap: 2, mt: 2, maxWidth: 520 }}>
                        <TextField
                            select
                            size="small"
                            fullWidth
                            label={t('app.settings.overrideScope')}
                            value={scope}
                            onChange={(event) => setScope(event.target.value)}
                        >
                            <MenuItem value="principals">{t('app.settings.precedence_principals')}</MenuItem>
                            <MenuItem value="representatives">
                                {t('app.settings.precedence_representatives')}
                            </MenuItem>
                        </TextField>
                        <TextField
                            size="small"
                            fullWidth
                            type="number"
                            label={
                                scope === 'principals'
                                    ? t('app.settings.principalTarget')
                                    : t('app.settings.representativeTarget')
                            }
                            value={targetId}
                            onChange={(event) => setTargetId(event.target.value)}
                            inputProps={{ min: 1 }}
                        />
                        {['label', 'commission_type', 'commission'].map((key) => field(override, setOverride, key))}
                    </Box>
                    <Box sx={{ mt: 2, display: 'flex', gap: 1 }}>
                        <Button
                            variant="contained"
                            disabled={saveState.isLoading || !targetId}
                            onClick={() => submit(scope, Number(targetId), override)}
                        >
                            {t('app.common.save')}
                        </Button>
                        <Button
                            variant="outlined"
                            disabled={saveState.isLoading || !targetId}
                            onClick={() => submit(scope, Number(targetId), EMPTY)}
                        >
                            {t('app.settings.resetOverride')}
                        </Button>
                    </Box>
                </CardContent>
            </Card>

            <Card variant="outlined" sx={{ mb: 2 }}>
                <CardContent>
                    <Typography variant="h6" sx={{ mb: 2 }}>
                        {t('app.settings.precedenceTitle')}
                    </Typography>
                    <Box sx={{ display: 'grid', gap: 1 }}>
                        {precedence.map((label, index) => (
                            <Row key={label} label={String(index + 1)} value={label} />
                        ))}
                        <Row
                            label={t('app.settings.appliesTo')}
                            value={t('app.settings.newRecordsOnly')}
                        />
                    </Box>
                </CardContent>
            </Card>

            {gateway ? (
                <Card variant="outlined" sx={{ mb: 2 }}>
                    <CardContent>
                        <Typography variant="h6" sx={{ mb: 1 }}>
                            {t('app.settings.payment.title')}
                        </Typography>
                        <Alert severity="warning" sx={{ mb: 2 }}>
                            {t('app.settings.payment.warning')}
                        </Alert>
                        <Typography variant="caption" color="text.secondary" display="block" sx={{ mb: 2 }}>
                            {t('app.settings.payment.connected')}
                        </Typography>
                        {gateway.adapter_available === false ? (
                            <Alert severity="error" sx={{ mb: 2 }}>
                                {t('app.settings.payment.adapterUnavailable')}
                            </Alert>
                        ) : null}
                        <Box sx={{ display: 'grid', gap: 2, maxWidth: 520 }}>
                            <TextField
                                select
                                size="small"
                                fullWidth
                                label={t('app.settings.payment.adapter')}
                                value={gatewayAdapter}
                                onChange={(event) => setGatewayAdapter(event.target.value)}
                            >
                                {(gateway.adapters || []).map((item) => (
                                    <MenuItem key={item.id} value={item.id}>
                                        {item.label}
                                    </MenuItem>
                                ))}
                            </TextField>
                            <TextField
                                size="small"
                                fullWidth
                                label={t('app.settings.payment.callbackUrl')}
                                helperText={t('app.settings.payment.callbackUrlHint')}
                                value={gateway.callback_url || ''}
                                InputProps={{ readOnly: true }}
                            />
                            <Typography variant="body2">
                                {t('app.settings.payment.secretStatus')}:{' '}
                                {gateway.callback_secret_configured
                                    ? t('app.settings.payment.secretConfigured')
                                    : t('app.settings.payment.secretNotConfigured')}
                            </Typography>
                            <TextField
                                size="small"
                                fullWidth
                                type="password"
                                autoComplete="new-password"
                                label={t('app.settings.payment.newSecret')}
                                helperText={t('app.settings.payment.newSecretHint')}
                                value={gatewaySecret}
                                onChange={(event) => setGatewaySecret(event.target.value)}
                            />
                            <FormControlLabel
                                control={
                                    <Checkbox
                                        checked={gatewayClearSecret}
                                        onChange={(event) => setGatewayClearSecret(event.target.checked)}
                                    />
                                }
                                label={t('app.settings.payment.clearSecret')}
                            />
                        </Box>
                        <Box sx={{ mt: 2 }}>
                            <Button
                                variant="contained"
                                disabled={gatewayState.isLoading || !gatewayAdapter}
                                onClick={submitGateway}
                            >
                                {t('app.settings.payment.save')}
                            </Button>
                        </Box>
                    </CardContent>
                </Card>
            ) : null}

            <Card variant="outlined">
                <CardContent>
                    <Typography variant="h6" sx={{ mb: 2 }}>
                        {t('app.modules.title')}
                    </Typography>
                    <Box sx={{ display: 'flex', gap: 1, flexWrap: 'wrap' }}>
                        {Object.entries(settings.modules || {}).map(([key, value]) => (
                            <StatusChip
                                key={key}
                                tone={value ? 'success' : 'neutral'}
                                label={key + ': ' + (value ? t('app.common.active') : t('app.common.inactive'))}
                            />
                        ))}
                    </Box>
                </CardContent>
            </Card>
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

export default Settings;
