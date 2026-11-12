/**
 * Presentation formatters (view-side only — no business math here).
 *
 * All financial values arrive from PHP already computed; these helpers only
 * format for display.
 */

const FA_DIGITS = ['۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹'];

/** Converts ASCII digits in a string to Persian digits. */
export function toPersianDigits(value) {
    return String(value ?? '').replace(/[0-9]/g, (match) => FA_DIGITS[Number(match)]);
}

/** Thousands-grouped amount, optionally Persian digits. */
export function formatNumber(value, { persianDigits = true } = {}) {
    const numeric = Number(value ?? 0);
    const safe = Number.isFinite(numeric) ? numeric : 0;
    const grouped = safe.toLocaleString('en-US', { maximumFractionDigits: 2 });
    return persianDigits ? toPersianDigits(grouped) : grouped;
}

/** Money display: grouped number + currency symbol (never recomputes). */
export function formatMoney(value, currencySymbol = '', options = {}) {
    return formatNumber(value, options) + (currencySymbol ? ' ' + currencySymbol : '');
}

/** Jalali (Shamsi) date string from a MySQL/raw datetime string. */
export function formatJalaliDate(rawDate, { withTime = true } = {}) {
    if (!rawDate) {
        return '—';
    }
    const date = new Date(String(rawDate).replace(' ', 'T'));
    if (Number.isNaN(date.getTime())) {
        return String(rawDate);
    }
    let out = '';
    try {
        // Intl based Jalali formatting keeps the bundle tiny (no extra runtime).
        out = new Intl.DateTimeFormat('fa-IR-u-ca-persian-nu-latn', {
            year: 'numeric',
            month: '2-digit',
            day: '2-digit',
        }).format(date);
        if (withTime) {
            const time = new Intl.DateTimeFormat('en-GB', {
                hour: '2-digit',
                minute: '2-digit',
            }).format(date);
            out += ' - ' + toPersianDigits(time);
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
