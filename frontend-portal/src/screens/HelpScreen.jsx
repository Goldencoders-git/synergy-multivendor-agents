/**
 * Portal Help Center screen (User Guide addendum).
 *
 * Reads the role- and level-aware guide from `GET /portal/help` (or
 * `GET /portal/client-help` through the client API). The server decides the
 * guide and removes topics whose capability flag is not true for this
 * identity; this screen renders only what it receives and filters by text
 * for search. It performs no authorization of its own.
 */

import React, { useEffect, useMemo, useState } from 'react';
import { useTranslation } from 'react-i18next';
import { useResource } from '../hooks/useResource';
import { LoadingState, ErrorState } from '../components/StateBlocks';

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

function Field({ label, value }) {
    if (!value) {
        return null;
    }
    return (
        <div className="sma-portal-help__field">
            <dt>{label}</dt>
            <dd>{value}</dd>
        </div>
    );
}

export function HelpScreen({ api, language, onNavigate, testId = 'portal-help' }) {
    const { t } = useTranslation();
    const resource = useResource(() => api.getHelp(language), [api, language]);
    const [search, setSearch] = useState('');
    const [activeChapter, setActiveChapter] = useState('');

    const data = resource.status === 'ready' && resource.data ? resource.data : null;
    const chapters = useMemo(
        () => (data && Array.isArray(data.chapters) ? data.chapters : []),
        [data]
    );

    const filtered = useMemo(() => {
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
    }, [chapters, search]);

    useEffect(() => {
        if (filtered.length === 0) {
            setActiveChapter('');
            return;
        }
        if (!filtered.some((chapter) => chapter.id === activeChapter)) {
            setActiveChapter(filtered[0].id);
        }
    }, [filtered, activeChapter]);

    const current = filtered.find((chapter) => chapter.id === activeChapter) || filtered[0] || null;

    return (
        <section
            className="sma-portal-section sma-portal-help"
            aria-labelledby="sma-portal-help-title"
            data-testid={testId}
        >
            <header className="sma-portal-section__head">
                <h2 id="sma-portal-help-title">{t('help.title')}</h2>
                <p>{data && data.intro ? data.intro : t('help.description')}</p>
            </header>

            {resource.status === 'loading' && <LoadingState />}
            {resource.status === 'error' && <ErrorState error={resource.error} onRetry={resource.retry} />}

            {data && (
                <>
                    <div className="sma-portal-help__toolbar">
                        <label className="sma-portal-help__search-label" htmlFor="sma-portal-help-search">
                            {t('help.searchPlaceholder')}
                        </label>
                        <input
                            id="sma-portal-help-search"
                            className="sma-portal-help__search"
                            type="search"
                            value={search}
                            onChange={(event) => setSearch(event.target.value)}
                            data-testid="portal-help-search"
                        />
                        <span className="sma-portal-help__meta" data-testid="portal-help-guide">
                            {data.guide} · {data.locale}
                        </span>
                    </div>

                    {filtered.length === 0 ? (
                        <p className="sma-portal-state" data-testid="portal-help-empty">
                            {t('help.noResults')}
                        </p>
                    ) : (
                        <div className="sma-portal-help__layout">
                            <nav
                                className="sma-portal-help__toc"
                                aria-label={t('help.chapters')}
                                data-testid="portal-help-chapters"
                            >
                                <h3>{t('help.chapters')}</h3>
                                <ul>
                                    {filtered.map((chapter) => (
                                        <li key={chapter.id}>
                                            <button
                                                type="button"
                                                className={
                                                    'sma-portal-help__toc-item'
                                                    + (current && current.id === chapter.id ? ' is-active' : '')
                                                }
                                                aria-current={current && current.id === chapter.id ? 'page' : undefined}
                                                onClick={() => setActiveChapter(chapter.id)}
                                                data-testid={'portal-help-chapter-' + chapter.id}
                                            >
                                                {chapter.title}
                                            </button>
                                        </li>
                                    ))}
                                </ul>
                            </nav>

                            <div className="sma-portal-help__content" data-testid="portal-help-content">
                                {current && (
                                    <>
                                        <h3 className="sma-portal-help__chapter-title">{current.title}</h3>
                                        <p className="sma-portal-help__chapter-summary">{current.summary}</p>

                                        {(current.topics || []).map((topic) => (
                                            <article
                                                className="sma-portal-help__topic"
                                                key={topic.id}
                                                data-testid={'portal-help-topic-' + topic.id}
                                            >
                                                <h4>{topic.title}</h4>
                                                <dl className="sma-portal-defs">
                                                    <Field label={t('help.purpose')} value={topic.purpose} />
                                                    <Field label={t('help.when')} value={topic.when} />
                                                    <Field label={t('help.permissions')} value={topic.permissions} />
                                                    <Field label={t('help.prerequisites')} value={topic.prerequisites} />
                                                </dl>

                                                {Array.isArray(topic.steps) && topic.steps.length > 0 && (
                                                    <div className="sma-portal-help__field">
                                                        <dt>{t('help.steps')}</dt>
                                                        <dd>
                                                            <ol>
                                                                {topic.steps.map((step, index) => (
                                                                    <li key={index}>{step}</li>
                                                                ))}
                                                            </ol>
                                                        </dd>
                                                    </div>
                                                )}

                                                <dl className="sma-portal-defs">
                                                    <Field label={t('help.expected')} value={topic.expected} />
                                                </dl>

                                                {Array.isArray(topic.warnings) && topic.warnings.length > 0 && (
                                                    <div className="sma-portal-help__warnings" data-testid="portal-help-warnings">
                                                        <p className="sma-portal-help__subhead">{t('help.warnings')}</p>
                                                        <ul>
                                                            {topic.warnings.map((warning, index) => (
                                                                <li key={index}>{warning}</li>
                                                            ))}
                                                        </ul>
                                                    </div>
                                                )}

                                                {Array.isArray(topic.troubleshooting) && topic.troubleshooting.length > 0 && (
                                                    <div className="sma-portal-help__troubleshooting">
                                                        <p className="sma-portal-help__subhead">{t('help.troubleshooting')}</p>
                                                        <ul>
                                                            {topic.troubleshooting.map((row, index) => (
                                                                <li key={index}>
                                                                    <strong>{row.problem}</strong>
                                                                    <span> — {row.fix}</span>
                                                                </li>
                                                            ))}
                                                        </ul>
                                                    </div>
                                                )}

                                                {topic.link
                                                    && topic.link.type === 'section'
                                                    && typeof onNavigate === 'function'
                                                    && topic.link.section ? (
                                                        <button
                                                            type="button"
                                                            className="sma-portal-button"
                                                            onClick={() => onNavigate(topic.link.section)}
                                                            data-testid={'portal-help-link-' + topic.id}
                                                        >
                                                            {topic.link.label || t('help.openScreen')}
                                                        </button>
                                                    ) : null}
                                            </article>
                                        ))}
                                    </>
                                )}
                            </div>
                        </div>
                    )}

                    <p className="sma-portal-hint sma-portal-help__accuracy">{t('help.accuracyNote')}</p>
                </>
            )}
        </section>
    );
}

export default HelpScreen;
