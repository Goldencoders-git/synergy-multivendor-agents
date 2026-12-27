/**
 * Help Center — Site Administrator User Guide (in-product documentation).
 *
 * The guide comes from `GET /sma-admin/v1/help` (admin-gated, localized on
 * the server). This screen renders the chapters, a searchable table of
 * contents and the step-by-step procedure for every topic. It performs no
 * authorization of its own: a caller without `manage_options` is refused by
 * the server and sees the error state.
 */

import React, { useEffect, useMemo, useState } from 'react';
import { Link as RouterLink } from 'react-router-dom';
import { useTranslation } from 'react-i18next';
import Box from '@mui/material/Box';
import Card from '@mui/material/Card';
import CardContent from '@mui/material/CardContent';
import TextField from '@mui/material/TextField';
import Typography from '@mui/material/Typography';
import Alert from '@mui/material/Alert';
import Button from '@mui/material/Button';
import List from '@mui/material/List';
import ListItemButton from '@mui/material/ListItemButton';
import ListItemText from '@mui/material/ListItemText';
import Divider from '@mui/material/Divider';
import Chip from '@mui/material/Chip';
import MenuBookRoundedIcon from '@mui/icons-material/MenuBookRounded';
import { useFetchHelpGuideQuery } from '@api/rtk/smaAdminApi';
import { PageHeader } from '@components/PageHeader';
import { ErrorState, TableSkeleton } from '@components/Atom';

function topicSearchText(topic) {
    return [
        topic.title,
        topic.purpose,
        topic.when,
        topic.permissions,
        topic.prerequisites,
        topic.expected,
        ...(Array.isArray(topic.steps) ? topic.steps : []),
        ...(Array.isArray(topic.warnings) ? topic.warnings : []),
        ...(Array.isArray(topic.troubleshooting)
            ? topic.troubleshooting.flatMap((row) => [row.problem, row.fix])
            : []),
    ]
        .filter((value) => typeof value === 'string')
        .join(' ')
        .toLowerCase();
}

export function HelpCenter() {
    const { t, i18n } = useTranslation();
    const lang = i18n.language === 'en' ? 'en' : 'fa';
    const query = useFetchHelpGuideQuery({ lang });
    const [search, setSearch] = useState('');
    const [activeChapter, setActiveChapter] = useState('');

    const filtered = useMemo(() => {
        const chapters = query.data && Array.isArray(query.data.chapters) ? query.data.chapters : [];
        const needle = search.trim().toLowerCase();
        if (!needle) {
            return chapters;
        }
        return chapters
            .map((chapter) => ({
                ...chapter,
                topics: (chapter.topics || []).filter((topic) => {
                    const haystack = (chapter.title + ' ' + topicSearchText(topic)).toLowerCase();
                    return haystack.includes(needle);
                }),
            }))
            .filter((chapter) => chapter.topics.length > 0);
    }, [query.data, search]);

    useEffect(() => {
        if (filtered.length === 0) {
            setActiveChapter('');
            return;
        }
        if (!filtered.some((chapter) => chapter.id === activeChapter)) {
            setActiveChapter(filtered[0].id);
        }
    }, [filtered, activeChapter]);

    if (query.error) {
        return (
            <ErrorState
                error={{ status: query.error.status, message: query.error.message }}
                onRetry={query.refetch}
            />
        );
    }
    if (!query.data) {
        return <TableSkeleton rows={8} />;
    }

    const current = filtered.find((chapter) => chapter.id === activeChapter) || filtered[0] || null;
    const guide = query.data;

    return (
        <Box data-testid="help-center">
            <PageHeader
                title={t('app.help.title')}
                subtitle={guide.title ? guide.title : t('app.help.subtitle')}
                actions={
                    <TextField
                        size="small"
                        label={t('app.help.searchPlaceholder')}
                        value={search}
                        onChange={(event) => setSearch(event.target.value)}
                        inputProps={{ 'data-testid': 'help-search' }}
                        sx={{ minWidth: 260 }}
                    />
                }
            />

            <Alert severity="info" icon={<MenuBookRoundedIcon />} sx={{ mb: 2 }} data-testid="help-intro">
                {guide.intro || t('app.help.subtitle')}
            </Alert>

            {filtered.length === 0 ? (
                <Alert severity="warning" data-testid="help-empty">
                    {t('app.help.noResults')}
                </Alert>
            ) : (
                <Box sx={{ display: 'flex', gap: 3, alignItems: 'flex-start', flexWrap: { xs: 'wrap', md: 'nowrap' } }}>
                    <Card variant="outlined" sx={{ width: { xs: '100%', md: 300 }, flexShrink: 0 }}>
                        <CardContent sx={{ p: 1 }}>
                            <Typography variant="overline" color="text.secondary" sx={{ px: 1.5 }}>
                                {t('app.help.chapters')}
                            </Typography>
                            <List dense data-testid="help-chapters">
                                {filtered.map((chapter) => (
                                    <ListItemButton
                                        key={chapter.id}
                                        selected={current && chapter.id === current.id}
                                        onClick={() => setActiveChapter(chapter.id)}
                                        data-testid={'help-chapter-' + chapter.id}
                                        sx={{ borderRadius: 1 }}
                                    >
                                        <ListItemText
                                            primary={chapter.title}
                                            secondary={(chapter.topics || []).length}
                                        />
                                    </ListItemButton>
                                ))}
                            </List>
                        </CardContent>
                    </Card>

                    <Box sx={{ flexGrow: 1, minWidth: 0 }} data-testid="help-content">
                        {current ? (
                            <>
                                <Typography variant="h5" sx={{ mb: 0.5 }}>
                                    {current.title}
                                </Typography>
                                <Typography variant="body2" color="text.secondary" sx={{ mb: 2 }}>
                                    {current.summary}
                                </Typography>

                                {(current.topics || []).map((topic) => (
                                    <Card
                                        key={topic.id}
                                        variant="outlined"
                                        sx={{ mb: 2 }}
                                        data-testid={'help-topic-' + topic.id}
                                    >
                                        <CardContent>
                                            <Typography variant="h6" sx={{ mb: 1.5 }}>
                                                {topic.title}
                                            </Typography>

                                            <Field label={t('app.help.purpose')} value={topic.purpose} />
                                            <Field label={t('app.help.when')} value={topic.when} />
                                            <Field label={t('app.help.permissions')} value={topic.permissions} />
                                            <Field label={t('app.help.prerequisites')} value={topic.prerequisites} />

                                            {Array.isArray(topic.steps) && topic.steps.length > 0 ? (
                                                <Box sx={{ mb: 1.5 }}>
                                                    <Typography variant="subtitle2" color="text.secondary">
                                                        {t('app.help.steps')}
                                                    </Typography>
                                                    <Box component="ol" sx={{ my: 0.5, ps: 3 }}>
                                                        {topic.steps.map((step, index) => (
                                                            <Typography component="li" variant="body2" key={index} sx={{ mb: 0.4 }}>
                                                                {step}
                                                            </Typography>
                                                        ))}
                                                    </Box>
                                                </Box>
                                            ) : null}

                                            <Field label={t('app.help.expected')} value={topic.expected} />

                                            {Array.isArray(topic.warnings) && topic.warnings.length > 0 ? (
                                                <Box sx={{ mb: 1.5 }}>
                                                    <Typography variant="subtitle2" color="text.secondary" sx={{ mb: 0.5 }}>
                                                        {t('app.help.warnings')}
                                                    </Typography>
                                                    {topic.warnings.map((warning, index) => (
                                                        <Alert severity="warning" key={index} sx={{ mb: 0.75 }}>
                                                            {warning}
                                                        </Alert>
                                                    ))}
                                                </Box>
                                            ) : null}

                                            {Array.isArray(topic.troubleshooting) && topic.troubleshooting.length > 0 ? (
                                                <Box sx={{ mb: 1.5 }}>
                                                    <Typography variant="subtitle2" color="text.secondary" sx={{ mb: 0.5 }}>
                                                        {t('app.help.troubleshooting')}
                                                    </Typography>
                                                    {topic.troubleshooting.map((row, index) => (
                                                        <Box
                                                            key={index}
                                                            sx={{
                                                                borderInlineStart: '3px solid',
                                                                borderColor: 'divider',
                                                                ps: 1.5,
                                                                mb: 1,
                                                            }}
                                                        >
                                                            <Typography variant="body2" fontWeight={600}>
                                                                {row.problem}
                                                            </Typography>
                                                            <Typography variant="body2" color="text.secondary">
                                                                {row.fix}
                                                            </Typography>
                                                        </Box>
                                                    ))}
                                                </Box>
                                            ) : null}

                                            {topic.link && topic.link.type === 'admin' && topic.link.route ? (
                                                <Button
                                                    component={RouterLink}
                                                    to={topic.link.route}
                                                    size="small"
                                                    variant="outlined"
                                                >
                                                    {topic.link.label || t('app.help.openScreen')}
                                                </Button>
                                            ) : null}
                                        </CardContent>
                                    </Card>
                                ))}
                            </>
                        ) : null}
                    </Box>
                </Box>
            )}

            <Divider sx={{ my: 3 }} />
            <Box sx={{ display: 'flex', gap: 1, flexWrap: 'wrap', alignItems: 'center' }}>
                <Chip size="small" label={guide.guide + ' · ' + guide.locale} />
                {guide.updated ? <Chip size="small" variant="outlined" label={guide.updated} /> : null}
                <Typography variant="caption" color="text.secondary">
                    {t('app.help.accuracyNote')}
                </Typography>
            </Box>
        </Box>
    );
}

function Field({ label, value }) {
    if (!value) {
        return null;
    }
    return (
        <Box sx={{ mb: 1.25 }}>
            <Typography variant="subtitle2" color="text.secondary">
                {label}
            </Typography>
            <Typography variant="body2">{value}</Typography>
        </Box>
    );
}

export default HelpCenter;
