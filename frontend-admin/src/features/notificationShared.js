/**
 * Shared presentation helpers for the Phase 9 notification screens.
 *
 * Presentation only: the server owns classification, recipients, retention
 * and authorization. These helpers never derive access or invent a label.
 */

import { usePrincipalContext } from '@app/PrincipalContext';

/**
 * The validated Principal the administration screens operate on. The server
 * re-resolves and re-authorizes it on every request; this is only the
 * selection that identifies which context the operator is looking at.
 *
 * @returns {{principalKey: string, loading: boolean, hasPrincipal: boolean}}
 */
export function useNotificationPrincipal() {
    const context = usePrincipalContext();
    return {
        principalKey: context.selectedKey || '',
        loading: Boolean(context.loading || context.pending),
        hasPrincipal: Boolean(context.selectedKey),
    };
}

/**
 * Localized title/body with a safe fallback (never empty when any locale is
 * present).
 *
 * @param {Object} row Notification row.
 * @param {string} language Active i18n language.
 * @returns {{title: string, body: string}}
 */
export function localizedText(row, language) {
    if (!row || typeof row !== 'object') {
        return { title: '', body: '' };
    }
    const fa = language === 'fa';
    const title = (fa ? row.title_fa : row.title_en) || row.title_en || row.title_fa || '';
    const body = (fa ? row.body_fa : row.body_en) || row.body_en || row.body_fa || '';

    return { title, body };
}

/**
 * Localized label for a configuration row (importance/impact/category/
 * retention). Unknown keys are shown verbatim rather than replaced by a
 * fabricated label.
 *
 * @param {Array} rows Configuration rows.
 * @param {string} key Row key.
 * @param {string} language Active i18n language.
 * @param {string} keyField Field holding the key.
 * @returns {string}
 */
export function configLabel(rows, key, language, keyField) {
    const field = keyField || 'level_key';
    const list = Array.isArray(rows) ? rows : [];
    const row = list.find((item) => String(item[field]) === String(key));
    if (!row) {
        return String(key || '');
    }
    if (language === 'fa') {
        return row.label_fa || row.label_en || String(key);
    }

    return row.label_en || row.label_fa || String(key);
}

/** @param {string} value @returns {string} */
export function categoryLabel(rows, key, language) {
    return configLabel(rows, key, language, 'category_key');
}
