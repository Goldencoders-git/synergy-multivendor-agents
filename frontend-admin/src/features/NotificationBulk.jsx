/**
 * Notification bulk campaigns (Phase 9; P9-BULK; §17.1).
 *
 * Preview → draft → execute runs entirely server-side. Targets are resolved
 * by the engine (never a free recipient list); the client only supplies the
 * approved definition fields. Cross-Principal expansion is refused server
 * side even if the request is tampered with.
 */

import React, { useEffect, useMemo, useState } from 'react';
import { useTranslation } from 'react-i18next';
import { useSnackbar } from 'notistack';
import Box from '@mui/material/Box';
import Button from '@mui/material/Button';
import Card from '@mui/material/Card';
import CardContent from '@mui/material/CardContent';
import FormControlLabel from '@mui/material/FormControlLabel';
import MenuItem from '@mui/material/MenuItem';
import TextField from '@mui/material/TextField';
import Checkbox from '@mui/material/Checkbox';
import Typography from '@mui/material/Typography';

import {
    useFetchNotificationConfigQuery,
    usePreviewNotificationBulkMutation,
    useCreateNotificationBulkMutation,
    useExecuteNotificationBulkMutation,
} from '@api/rtk/smaAdminApi';
import { extractErrorMessage } from '@api/errorMessage';
import { PageHeader } from '@components/PageHeader';
import { EmptyState, StatusChip } from '@components/Atom';
import { configLabel, useNotificationPrincipal } from './notificationShared';

const AUDIENCES = ['administrator', 'principal', 'vendor', 'representative', 'marketer'];

const emptyDefinition = {
    category_key: '',
    importance_key: '',
    impact_key: '',
    title_en: '',
    message_en: '',
    title_fa: '',
    message_fa: '',
    target_type: 'all',
    audiences: [],
    user_ids: '',
};

export function NotificationBulk() {
    const { t, i18n } = useTranslation();
    const { enqueueSnackbar } = useSnackbar();
    const { principalKey, hasPrincipal } = useNotificationPrincipal();
    const language = i18n.language;

    const config = useFetchNotificationConfigQuery({ principal: principalKey }, { skip: !hasPrincipal });
    const [preview, previewState] = usePreviewNotificationBulkMutation();
    const [create, createState] = useCreateNotificationBulkMutation();
    const [execute, executeState] = useExecuteNotificationBulkMutation();

    const [definition, setDefinition] = useState(emptyDefinition);
    const [previewResult, setPreviewResult] = useState(null);
    const [campaignId, setCampaignId] = useState(0);
    const [executeResult, setExecuteResult] = useState(null);

    const categories = useMemo(() => config.data?.categories ?? [], [config.data]);
    const importance = useMemo(() => config.data?.importance ?? [], [config.data]);
    const impact = useMemo(() => config.data?.impact ?? [], [config.data]);

    useEffect(() => {
        if (!definition.category_key && categories.length) {
            setDefinition((prev) => ({ ...prev, category_key: String(categories[0].category_key) }));
        }
    }, [categories, definition.category_key]);

    useEffect(() => {
        if (!definition.importance_key && importance.length) {
            setDefinition((prev) => ({ ...prev, importance_key: String(importance[0].level_key) }));
        }
        if (!definition.impact_key && impact.length) {
            setDefinition((prev) => ({ ...prev, impact_key: String(impact[0].level_key) }));
        }
    }, [importance, impact, definition.importance_key, definition.impact_key]);

    const update = (field) => (event) => setDefinition((prev) => ({ ...prev, [field]: event.target.value }));

    const toggleAudience = (audience) => {
        setDefinition((prev) => {
            const has = prev.audiences.includes(audience);
            return {
                ...prev,
                audiences: has ? prev.audiences.filter((item) => item !== audience) : [...prev.audiences, audience],
            };
        });
    };

    const payload = () => {
        const base = {
            category_key: definition.category_key,
            importance_key: definition.importance_key,
            impact_key: definition.impact_key,
            title_en: definition.title_en,
            message_en: definition.message_en,
            title_fa: definition.title_fa,
            message_fa: definition.message_fa,
            target_type: definition.target_type,
        };
        if (definition.target_type === 'groups') {
            base.audiences = definition.audiences;
        }
        if (definition.target_type === 'users') {
            base.user_ids = definition.user_ids
                .split(',')
                .map((value) => Number(value.trim()))
                .filter((value) => Number.isInteger(value) && value > 0);
        }

        return base;
    };

    const handlePreview = async () => {
        setExecuteResult(null);
        try {
            const result = await preview({ principal: principalKey, definition: payload() }).unwrap();
            setPreviewResult(result);
            if (!result.ok) {
                enqueueSnackbar(t('app.notifications.bulkInvalid'), { variant: 'warning' });
            }
        } catch (error) {
            setPreviewResult(null);
            enqueueSnackbar(extractErrorMessage(error, t('app.common.error')), { variant: 'error' });
        }
    };

    const handleCreate = async () => {
        try {
            const result = await create({ principal: principalKey, definition: payload() }).unwrap();
            setCampaignId(Number(result.campaign_id));
            enqueueSnackbar(t('app.notifications.bulkDraftSaved'), { variant: 'success' });
        } catch (error) {
            enqueueSnackbar(extractErrorMessage(error, t('app.common.error')), { variant: 'error' });
        }
    };

    const handleExecute = async () => {
        if (campaignId < 1) {
            return;
        }
        try {
            const result = await execute({ principal: principalKey, id: campaignId }).unwrap();
            setExecuteResult(result);
            const ok = result && result.ok;
            enqueueSnackbar(
                ok ? t('app.notifications.bulkExecuted') : t('app.notifications.bulkPartial'),
                { variant: ok ? 'success' : 'warning' }
            );
        } catch (error) {
            enqueueSnackbar(extractErrorMessage(error, t('app.common.error')), { variant: 'error' });
        }
    };

    if (!hasPrincipal) {
        return (
            <Box>
                <PageHeader title={t('app.notifications.bulkTitle')} subtitle={t('app.notifications.bulkSubtitle')} />
                <EmptyState message={t('app.notifications.selectPrincipal')} hint={t('app.notifications.selectPrincipalHint')} />
            </Box>
        );
    }

    return (
        <Box>
            <PageHeader title={t('app.notifications.bulkTitle')} subtitle={t('app.notifications.bulkSubtitle')} />

            <Card variant="outlined">
                <CardContent>
                    <Box sx={{ display: 'flex', flexWrap: 'wrap', gap: 1.5, mb: 2 }}>
                        <TextField select size="small" label={t('app.notifications.category')} value={definition.category_key} onChange={update('category_key')} sx={{ minWidth: 180 }}>
                            {categories.map((row) => (
                                <MenuItem key={row.category_key} value={row.category_key}>
                                    {configLabel(categories, row.category_key, language)}
                                </MenuItem>
                            ))}
                        </TextField>
                        <TextField select size="small" label={t('app.notifications.importance')} value={definition.importance_key} onChange={update('importance_key')} sx={{ minWidth: 150 }}>
                            {importance.map((row) => (
                                <MenuItem key={row.level_key} value={row.level_key}>
                                    {configLabel(importance, row.level_key, language)}
                                </MenuItem>
                            ))}
                        </TextField>
                        <TextField select size="small" label={t('app.notifications.impact')} value={definition.impact_key} onChange={update('impact_key')} sx={{ minWidth: 150 }}>
                            {impact.map((row) => (
                                <MenuItem key={row.level_key} value={row.level_key}>
                                    {configLabel(impact, row.level_key, language)}
                                </MenuItem>
                            ))}
                        </TextField>
                    </Box>

                    <Box sx={{ display: 'flex', flexDirection: 'column', gap: 1.5, mb: 2 }}>
                        <TextField size="small" label={t('app.notifications.titleEn')} value={definition.title_en} onChange={update('title_en')} />
                        <TextField size="small" label={t('app.notifications.messageEn')} multiline minRows={2} value={definition.message_en} onChange={update('message_en')} />
                        <TextField size="small" label={t('app.notifications.titleFa')} value={definition.title_fa} onChange={update('title_fa')} />
                        <TextField size="small" label={t('app.notifications.messageFa')} multiline minRows={2} value={definition.message_fa} onChange={update('message_fa')} />
                    </Box>

                    <TextField select size="small" label={t('app.notifications.targetType')} value={definition.target_type} onChange={update('target_type')} sx={{ minWidth: 200, mb: 1.5 }}>
                        <MenuItem value="all">{t('app.notifications.targetAll')}</MenuItem>
                        <MenuItem value="groups">{t('app.notifications.targetGroups')}</MenuItem>
                        <MenuItem value="users">{t('app.notifications.targetUsers')}</MenuItem>
                    </TextField>

                    {definition.target_type === 'groups' ? (
                        <Box sx={{ display: 'flex', flexWrap: 'wrap', gap: 0.5, mb: 1.5 }}>
                            {AUDIENCES.map((audience) => (
                                <FormControlLabel
                                    key={audience}
                                    control={<Checkbox checked={definition.audiences.includes(audience)} onChange={() => toggleAudience(audience)} />}
                                    label={audience}
                                />
                            ))}
                        </Box>
                    ) : null}

                    {definition.target_type === 'users' ? (
                        <TextField
                            size="small"
                            fullWidth
                            label={t('app.notifications.userIds')}
                            helperText={t('app.notifications.userIdsHint')}
                            value={definition.user_ids}
                            onChange={update('user_ids')}
                            sx={{ mb: 1.5 }}
                        />
                    ) : null}

                    <Box sx={{ display: 'flex', flexWrap: 'wrap', gap: 1 }}>
                        <Button variant="outlined" onClick={handlePreview} disabled={previewState.isLoading}>
                            {t('app.notifications.preview')}
                        </Button>
                        <Button variant="contained" onClick={handleCreate} disabled={createState.isLoading}>
                            {t('app.notifications.createDraft')}
                        </Button>
                        <Button variant="contained" color="secondary" onClick={handleExecute} disabled={campaignId < 1 || executeState.isLoading}>
                            {t('app.notifications.execute')}
                        </Button>
                    </Box>

                    {previewResult ? (
                        <Box sx={{ mt: 2, p: 1.5, border: '1px solid', borderColor: 'divider', borderRadius: 1 }}>
                            <Typography variant="subtitle2">
                                {t('app.notifications.targetCount', { count: Number(previewResult.target_count || 0) })}
                            </Typography>
                            {previewResult.ok ? (
                                <Typography variant="body2" color="text.secondary" sx={{ mt: 0.5 }}>
                                    {localizedPreview(previewResult, language)}
                                </Typography>
                            ) : (
                                <Typography variant="body2" color="error" sx={{ mt: 0.5 }}>
                                    {t('app.notifications.bulkInvalid')}
                                </Typography>
                            )}
                        </Box>
                    ) : null}

                    {campaignId > 0 ? (
                        <Box sx={{ mt: 1.5 }}>
                            <Typography variant="body2" color="text.secondary">
                                {t('app.notifications.campaignId', { id: campaignId })}
                            </Typography>
                        </Box>
                    ) : null}

                    {executeResult ? (
                        <Box sx={{ mt: 1.5, display: 'flex', alignItems: 'center', gap: 1 }}>
                            <Typography variant="body2">{t('app.notifications.executionResult')}:</Typography>
                            <StatusChip tone={executeResult.ok ? 'success' : 'warning'} label={String(executeResult.status || '')} />
                        </Box>
                    ) : null}
                </CardContent>
            </Card>
        </Box>
    );
}

function localizedPreview(result, language) {
    const content = result && result.content;
    if (!content || typeof content !== 'object') {
        return '';
    }
    const entry = content[language] || content.en || content.fa || null;
    if (!entry || typeof entry !== 'object') {
        return '';
    }

    return [entry.title, entry.message].filter(Boolean).join(' — ');
}

export default NotificationBulk;
