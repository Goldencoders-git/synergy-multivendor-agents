/**
 * Notification configuration (Phase 9; P9-CFG / P9-PREF; §17.1).
 *
 * Reads the approved configuration snapshot and writes only through the
 * guarded config endpoint. Classification, categories, templates, retention,
 * channels and effective preferences are server-owned; this screen never
 * computes policy or widens access.
 */

import React, { useEffect, useMemo, useState } from 'react';
import { useTranslation } from 'react-i18next';
import { useSnackbar } from 'notistack';
import Box from '@mui/material/Box';
import Button from '@mui/material/Button';
import Card from '@mui/material/Card';
import CardContent from '@mui/material/CardContent';
import CircularProgress from '@mui/material/CircularProgress';
import FormControlLabel from '@mui/material/FormControlLabel';
import MenuItem from '@mui/material/MenuItem';
import Switch from '@mui/material/Switch';
import TextField from '@mui/material/TextField';
import Typography from '@mui/material/Typography';

import {
    useFetchNotificationConfigQuery,
    useSaveNotificationConfigMutation,
} from '@api/rtk/smaAdminApi';
import { extractErrorMessage } from '@api/errorMessage';
import { PageHeader } from '@components/PageHeader';
import { EmptyState, ErrorState } from '@components/Atom';
import { categoryLabel, configLabel, useNotificationPrincipal } from './notificationShared';

function SimpleTable({ columns, rows, empty }) {
    if (!rows || rows.length === 0) {
        return (
            <Typography variant="body2" color="text.secondary" sx={{ py: 2 }}>
                {empty}
            </Typography>
        );
    }
    return (
        <Box component="table" sx={{ width: '100%', borderCollapse: 'collapse' }}>
            <Box component="thead">
                <Box component="tr">
                    {columns.map((column) => (
                        <Box component="th" key={column.key} sx={{ textAlign: 'start', py: 0.75, borderBottom: '1px solid', borderColor: 'divider' }}>
                            {column.label}
                        </Box>
                    ))}
                </Box>
            </Box>
            <Box component="tbody">
                {rows.map((row, index) => (
                    <Box component="tr" key={row.id || row.key || index}>
                        {columns.map((column) => (
                            <Box component="td" key={column.key} sx={{ py: 0.75, borderBottom: '1px solid', borderColor: 'divider' }}>
                                {column.render ? column.render(row) : row[column.key]}
                            </Box>
                        ))}
                    </Box>
                ))}
            </Box>
        </Box>
    );
}

export function NotificationSettings() {
    const { t, i18n } = useTranslation();
    const { enqueueSnackbar } = useSnackbar();
    const { principalKey, hasPrincipal } = useNotificationPrincipal();
    const [saveConfig, saveState] = useSaveNotificationConfigMutation();

    const query = useFetchNotificationConfigQuery(
        { principal: principalKey },
        { skip: !hasPrincipal }
    );

    const config = query.data;
    const language = i18n.language;

    const [channels, setChannels] = useState(null);
    const [template, setTemplate] = useState({ importance_key: '', locale: 'en', title_template: '', body_template: '', active: true });

    useEffect(() => {
        if (config && channels === null) {
            setChannels({
                in_app: { enabled: Boolean(config.channels?.in_app?.enabled) },
                email: {
                    enabled: Boolean(config.channels?.email?.enabled),
                    from_name: config.channels?.email?.from_name || '',
                    from_address: config.channels?.email?.from_address || '',
                },
                retry: {
                    max_attempts: Number(config.channels?.retry?.max_attempts ?? 3),
                    interval_seconds: Number(config.channels?.retry?.interval_seconds ?? 300),
                },
            });
        }
    }, [config, channels]);

    const importance = useMemo(() => config?.importance ?? [], [config]);
    const categories = useMemo(() => config?.categories ?? [], [config]);
    const templates = useMemo(() => config?.templates ?? [], [config]);

    useEffect(() => {
        if (!importance.length) {
            return;
        }
        if (!template.importance_key) {
            setTemplate((prev) => ({ ...prev, importance_key: String(importance[0].level_key) }));
        }
    }, [importance, template.importance_key]);

    useEffect(() => {
        const match = templates.find(
            (row) => String(row.importance_key) === String(template.importance_key) && String(row.locale) === String(template.locale)
        );
        if (match) {
            setTemplate((prev) => ({
                ...prev,
                title_template: match.title_template || '',
                body_template: match.body_template || '',
                active: Boolean(match.active),
            }));
        }
        // Only re-seed when the selector pair changes, not on every keystroke.
    }, [template.importance_key, template.locale, templates]);

    const categoryColumns = useMemo(
        () => [
            { key: 'key', label: t('app.notifications.categoryKey'), render: (row) => row.category_key },
            { key: 'label', label: t('app.notifications.label'), render: (row) => categoryLabel(categories, row.category_key, language) },
            { key: 'group', label: t('app.notifications.group'), render: (row) => String(row.group_availability || '—') },
            {
                key: 'fields',
                label: t('app.notifications.approvedFields'),
                render: (row) => (Array.isArray(row.fields) ? row.fields.filter((field) => field && field.approved).length : 0),
            },
        ],
        [t, categories, language]
    );

    const retentionColumns = useMemo(
        () => [
            { key: 'key', label: t('app.notifications.retentionKey'), render: (row) => row.policy_key },
            { key: 'label', label: t('app.notifications.label'), render: (row) => configLabel(config?.retention, row.policy_key, language, 'policy_key') },
            {
                key: 'days',
                label: t('app.notifications.durationDays'),
                render: (row) => (row.permanent ? t('app.notifications.permanent') : row.duration_days),
            },
            { key: 'action', label: t('app.notifications.expiryAction'), render: (row) => row.expiry_action || '—' },
        ],
        [t, config, language]
    );

    const preferenceRows = useMemo(() => {
        const admin = config?.preferences?.admin ?? [];
        const user = config?.preferences?.user ?? [];
        return [...admin.map((row) => ({ ...row, scope: 'admin' })), ...user.map((row) => ({ ...row, scope: 'user' }))];
    }, [config]);

    const preferenceColumns = useMemo(
        () => [
            { key: 'scope', label: t('app.notifications.scope'), render: (row) => row.scope },
            { key: 'category', label: t('app.notifications.category'), render: (row) => categoryLabel(categories, row.category_key, language) || '*' },
            { key: 'channel', label: t('app.notifications.channel'), render: (row) => row.channel },
            { key: 'enabled', label: t('app.notifications.enabled'), render: (row) => (row.enabled ? t('app.common.yes') : t('app.common.no')) },
            { key: 'mandatory', label: t('app.notifications.mandatory'), render: (row) => (row.mandatory ? t('app.common.yes') : t('app.common.no')) },
        ],
        [t, categories, language]
    );

    const saveChannels = async () => {
        try {
            await saveConfig({ principal: principalKey, type: 'channels', payload: channels }).unwrap();
            enqueueSnackbar(t('app.common.savedSuccessfully'), { variant: 'success' });
        } catch (error) {
            enqueueSnackbar(extractErrorMessage(error, t('app.common.error')), { variant: 'error' });
        }
    };

    const saveTemplate = async () => {
        try {
            await saveConfig({ principal: principalKey, type: 'template', payload: template }).unwrap();
            enqueueSnackbar(t('app.common.savedSuccessfully'), { variant: 'success' });
        } catch (error) {
            enqueueSnackbar(extractErrorMessage(error, t('app.common.error')), { variant: 'error' });
        }
    };

    if (!hasPrincipal) {
        return (
            <Box>
                <PageHeader title={t('app.notifications.settingsTitle')} subtitle={t('app.notifications.settingsSubtitle')} />
                <EmptyState message={t('app.notifications.selectPrincipal')} hint={t('app.notifications.selectPrincipalHint')} />
            </Box>
        );
    }

    if (query.isLoading) {
        return (
            <Box>
                <PageHeader title={t('app.notifications.settingsTitle')} subtitle={t('app.notifications.settingsSubtitle')} />
                <Box sx={{ py: 6, textAlign: 'center' }}>
                    <CircularProgress size={24} />
                </Box>
            </Box>
        );
    }

    // AUD-02: a failed read must never leave the screen spinning forever. The
    // guarded endpoint's own message is shown with a retry; the retry re-runs
    // the exact same Principal-scoped read.
    if (query.error) {
        return (
            <Box>
                <PageHeader title={t('app.notifications.settingsTitle')} subtitle={t('app.notifications.settingsSubtitle')} />
                <ErrorState
                    error={{ status: query.error.status, message: query.error.message }}
                    onRetry={() => query.refetch()}
                />
            </Box>
        );
    }

    // A successful read that returned no usable snapshot (empty or malformed)
    // is an empty state, not an error: the user can re-request it safely.
    if (!config) {
        return (
            <Box>
                <PageHeader title={t('app.notifications.settingsTitle')} subtitle={t('app.notifications.settingsSubtitle')} />
                <EmptyState message={t('app.notifications.selectPrincipal')} hint={t('app.notifications.selectPrincipalHint')} />
                <Box sx={{ textAlign: 'center' }}>
                    <Button variant="outlined" size="small" onClick={() => query.refetch()}>
                        {t('app.common.retry')}
                    </Button>
                </Box>
            </Box>
        );
    }

    return (
        <Box>
            <PageHeader title={t('app.notifications.settingsTitle')} subtitle={t('app.notifications.settingsSubtitle')} />

            <Box sx={{ display: 'flex', flexDirection: 'column', gap: 2 }}>
                <Card variant="outlined">
                    <CardContent>
                        <Typography variant="h6" sx={{ mb: 1 }}>{t('app.notifications.classification')}</Typography>
                        <Typography variant="body2" color="text.secondary" sx={{ mb: 1 }}>
                            {t('app.notifications.importance')}:{' '}
                            {importance.map((row) => configLabel(importance, row.level_key, language)).join(', ')}
                        </Typography>
                        <Typography variant="body2" color="text.secondary">
                            {t('app.notifications.impact')}:{' '}
                            {(config.impact ?? []).map((row) => configLabel(config.impact, row.level_key, language)).join(', ')}
                        </Typography>
                    </CardContent>
                </Card>

                <Card variant="outlined">
                    <CardContent>
                        <Typography variant="h6" sx={{ mb: 1 }}>{t('app.notifications.categories')}</Typography>
                        <SimpleTable columns={categoryColumns} rows={categories} empty={t('app.common.noItems')} />
                    </CardContent>
                </Card>

                <Card variant="outlined">
                    <CardContent>
                        <Typography variant="h6" sx={{ mb: 1 }}>{t('app.notifications.retention')}</Typography>
                        <SimpleTable columns={retentionColumns} rows={config.retention ?? []} empty={t('app.common.noItems')} />
                    </CardContent>
                </Card>

                <Card variant="outlined">
                    <CardContent>
                        <Typography variant="h6" sx={{ mb: 2 }}>{t('app.notifications.channels')}</Typography>
                        {channels ? (
                            <Box sx={{ display: 'flex', flexDirection: 'column', gap: 1.5 }}>
                                <FormControlLabel
                                    control={
                                        <Switch
                                            checked={Boolean(channels.in_app.enabled)}
                                            onChange={(event) =>
                                                setChannels((prev) => ({ ...prev, in_app: { ...prev.in_app, enabled: event.target.checked } }))
                                            }
                                        />
                                    }
                                    label={t('app.notifications.inApp')}
                                />
                                <FormControlLabel
                                    control={
                                        <Switch
                                            checked={Boolean(channels.email.enabled)}
                                            onChange={(event) =>
                                                setChannels((prev) => ({ ...prev, email: { ...prev.email, enabled: event.target.checked } }))
                                            }
                                        />
                                    }
                                    label={t('app.notifications.email')}
                                />
                                <TextField
                                    size="small"
                                    label={t('app.notifications.fromName')}
                                    value={channels.email.from_name}
                                    onChange={(event) =>
                                        setChannels((prev) => ({ ...prev, email: { ...prev.email, from_name: event.target.value } }))
                                    }
                                />
                                <TextField
                                    size="small"
                                    type="email"
                                    label={t('app.notifications.fromAddress')}
                                    value={channels.email.from_address}
                                    onChange={(event) =>
                                        setChannels((prev) => ({ ...prev, email: { ...prev.email, from_address: event.target.value } }))
                                    }
                                />
                                <TextField
                                    size="small"
                                    type="number"
                                    label={t('app.notifications.maxAttempts')}
                                    value={channels.retry.max_attempts}
                                    inputProps={{ min: 1, max: 10 }}
                                    onChange={(event) =>
                                        setChannels((prev) => ({ ...prev, retry: { ...prev.retry, max_attempts: Number(event.target.value) } }))
                                    }
                                />
                                <Box>
                                    <Button variant="contained" onClick={saveChannels} disabled={saveState.isLoading}>
                                        {t('app.common.save')}
                                    </Button>
                                </Box>
                            </Box>
                        ) : null}
                    </CardContent>
                </Card>

                <Card variant="outlined">
                    <CardContent>
                        <Typography variant="h6" sx={{ mb: 2 }}>{t('app.notifications.templates')}</Typography>
                        <Box sx={{ display: 'flex', flexWrap: 'wrap', gap: 1.5, mb: 2 }}>
                            <TextField
                                select
                                size="small"
                                label={t('app.notifications.importance')}
                                value={template.importance_key}
                                onChange={(event) => setTemplate((prev) => ({ ...prev, importance_key: event.target.value }))}
                                sx={{ minWidth: 170 }}
                            >
                                {importance.map((row) => (
                                    <MenuItem key={row.level_key} value={row.level_key}>
                                        {configLabel(importance, row.level_key, language)}
                                    </MenuItem>
                                ))}
                            </TextField>
                            <TextField
                                select
                                size="small"
                                label={t('app.notifications.locale')}
                                value={template.locale}
                                onChange={(event) => setTemplate((prev) => ({ ...prev, locale: event.target.value }))}
                                sx={{ minWidth: 140 }}
                            >
                                <MenuItem value="en">{t('app.notifications.localeEn')}</MenuItem>
                                <MenuItem value="fa">{t('app.notifications.localeFa')}</MenuItem>
                            </TextField>
                        </Box>
                        <Box sx={{ display: 'flex', flexDirection: 'column', gap: 1.5 }}>
                            <TextField
                                size="small"
                                label={t('app.notifications.titleTemplate')}
                                value={template.title_template}
                                onChange={(event) => setTemplate((prev) => ({ ...prev, title_template: event.target.value }))}
                            />
                            <TextField
                                size="small"
                                label={t('app.notifications.bodyTemplate')}
                                multiline
                                minRows={3}
                                value={template.body_template}
                                onChange={(event) => setTemplate((prev) => ({ ...prev, body_template: event.target.value }))}
                            />
                            <Box>
                                <Button variant="contained" onClick={saveTemplate} disabled={saveState.isLoading}>
                                    {t('app.common.save')}
                                </Button>
                            </Box>
                        </Box>
                    </CardContent>
                </Card>

                <Card variant="outlined">
                    <CardContent>
                        <Typography variant="h6" sx={{ mb: 1 }}>{t('app.notifications.preferencesTitle')}</Typography>
                        <Typography variant="body2" color="text.secondary" sx={{ mb: 1 }}>
                            {t('app.notifications.preferencesNote')}
                        </Typography>
                        <SimpleTable columns={preferenceColumns} rows={preferenceRows} empty={t('app.common.noItems')} />
                    </CardContent>
                </Card>
            </Box>
        </Box>
    );
}

export default NotificationSettings;
