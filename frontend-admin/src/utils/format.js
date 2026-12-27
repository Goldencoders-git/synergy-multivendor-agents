/**
 * Presentation formatters (view-side only — no business math here).
 *
 * All financial values arrive from PHP already computed; these helpers only
 * format for display.
 */

import i18n from '@i18n';

const FA_DIGITS = ['۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹'];

/**
 * Presentation locale ('fa' | 'en').
 *
 * It is READ from the active i18next language, which is initialized from the
 * WordPress administration locale — one source, no second state to keep in
 * sync. `setFormatLocale` stays available as an explicit override for tests.
 */
let overrideLocale = '';

/**
 * @param {String} language 'fa' or 'en'.
 */
export function setFormatLocale(language) {
    overrideLocale = language === 'fa' ? 'fa' : (language === 'en' ? 'en' : '');
}

/** @returns {String} the active presentation locale. */
export function getFormatLocale() {
    if (overrideLocale) {
        return overrideLocale;
    }
    const active = i18n && typeof i18n.language === 'string' ? i18n.language : '';
    if (!active) {
        // No i18n boot (pure formatter use): keep the historical Persian
        // default instead of silently switching every caller to English.
        return 'fa';
    }
    return active === 'fa' ? 'fa' : 'en';
}

/** Converts ASCII digits in a string to Persian digits. */
export function toPersianDigits(value) {
    return String(value ?? '').replace(/[0-9]/g, (match) => FA_DIGITS[Number(match)]);
}

/** Thousands-grouped amount; Persian digits only for the Persian locale. */
export function formatNumber(value, options = {}) {
    const persianDigits = options.persianDigits === undefined
        ? getFormatLocale() === 'fa'
        : options.persianDigits;
    const numeric = Number(value ?? 0);
    const safe = Number.isFinite(numeric) ? numeric : 0;
    const grouped = safe.toLocaleString('en-US', { maximumFractionDigits: 2 });
    return persianDigits ? toPersianDigits(grouped) : grouped;
}

/** Money display: grouped number + currency symbol (never recomputes). */
export function formatMoney(value, currencySymbol = '', options = {}) {
    return formatNumber(value, options) + (currencySymbol ? ' ' + currencySymbol : '');
}

/**
 * Date string for display. The Persian interface uses the Jalali (Shamsi)
 * calendar; the English interface uses the Gregorian calendar.
 *
 * @param {String} rawDate MySQL/raw datetime string.
 * @param {Object} [options] {withTime}.
 * @returns {String}
 */
export function formatJalaliDate(rawDate, { withTime = true } = {}) {
    if (!rawDate) {
        return '—';
    }
    const date = new Date(String(rawDate).replace(' ', 'T'));
    if (Number.isNaN(date.getTime())) {
        return String(rawDate);
    }
    const persian = getFormatLocale() === 'fa';
    let out = '';
    try {
        out = new Intl.DateTimeFormat(persian ? 'fa-IR-u-ca-persian-nu-latn' : 'en-GB', {
            year: 'numeric',
            month: '2-digit',
            day: '2-digit',
        }).format(date);
        if (withTime) {
            const time = new Intl.DateTimeFormat('en-GB', {
                hour: '2-digit',
                minute: '2-digit',
            }).format(date);
            out += ' - ' + (persian ? toPersianDigits(time) : time);
        }
    } catch (intl_unavailable) {
        return String(rawDate);
    }
    return out;
}

/** Authoritative withdraw-status vocabulary (mirrors get_withdraw_status_list());
 *  mirrored keys must NEVER be widened on the client. */
export const WITHDRAW_STATUS = {
    1: { label: 'app.withdraws.status1', tone: 'info' },
    2: { label: 'app.withdraws.status2', tone: 'success' },
    3: { label: 'app.withdraws.status3', tone: 'neutral' },
    4: { label: 'app.withdraws.status4', tone: 'error' },
};

/** Withdraw status label key (or null when unknown — never invented). */
export function withdrawStatusKey(status) {
    return Object.prototype.hasOwnProperty.call(WITHDRAW_STATUS, Number(status)) ? Number(status) : null;
}

/** Verification document statuses (server whitelisted vocabulary). */
export const VERIFICATION_STATUS = {
    approved: { label: 'app.docsStatus.approved', tone: 'success' },
    rejected: { label: 'app.docsStatus.rejected', tone: 'error' },
    submitted: { label: 'app.docsStatus.submitted', tone: 'warning' },
    verified: { label: 'app.docsStatus.verified', tone: 'success' },
};

export function verificationStatusKey(status) {
    return Object.prototype.hasOwnProperty.call(VERIFICATION_STATUS, String(status)) ? String(status) : null;
}

/**
 * Commission type options — the code vocabulary (fixed/percent), identical
 * to what the settings screen writes and the backend branches on.
 */
export const COMMISSION_TYPES = [
    { value: 'fixed', label: 'app.commissions.type_fixed' },
    { value: 'percent', label: 'app.commissions.type_percent' },
];

/** CSV export of an array of row objects (used by the Reports screen). */
export function exportCsv(rows, columns, filename) {
    if (!Array.isArray(rows) || rows.length === 0) {
        return false;
    }
    const header = columns.map((column) => escapeCsvCell(column.label)).join(',');
    const lines = rows.map((row) => columns.map((column) => escapeCsvCell(row[column.key])).join(','));
    const blob = new Blob(['\ufeff' + header + '\n' + lines.join('\n')], { type: 'text/csv;charset=utf-8;' });
    const url = URL.createObjectURL(blob);
    const anchor = document.createElement('a');
    anchor.href = url;
    anchor.download = filename || 'sma-export.csv';
    anchor.click();
    URL.revokeObjectURL(url);
    return true;
}

function escapeCsvCell(value) {
    if (value === null || value === undefined) {
        return '""';
    }
    return '"' + String(value).replace(/"/g, '""') + '"';
}
