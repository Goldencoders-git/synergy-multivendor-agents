/**
 * Presentation helpers for the Synergy portal (Phase 8.2).
 *
 * Deliberately formatting-only: no financial computations and no business
 * rules. Amounts are formatted exactly as the server sends them.
 */

import { ERROR_SHAPE } from '../api';

/**
 * Translation key for an error's guidance message.
 *
 * @param {Error|null} error Error produced by the API layer.
 * @returns {string} i18n key.
 */
export function errorMessageKey(error) {
    if (!error) {
        return 'state.error';
    }
    if (error.errorShape === ERROR_SHAPE.SESSION) {
        return 'state.errorSession';
    }
    if (error.errorShape === ERROR_SHAPE.DENIED) {
        return 'state.errorDenied';
    }
    if (error.errorShape === ERROR_SHAPE.PERMISSION) {
        return 'state.errorPermission';
    }
    if (error.errorShape === ERROR_SHAPE.NETWORK) {
        return 'state.errorNetwork';
    }

    return 'state.error';
}

/**
 * Formats a unix timestamp (seconds) as a date-only label.
 *
 * @param {number|string|null} value Unix seconds or null.
 * @param {string} locale Locale tag for Intl.
 * @returns {string} Date label or an empty string when unavailable.
 */
export function formatTimestamp(value, locale) {
    const seconds = Number(value);
    if (!Number.isFinite(seconds) || seconds <= 0) {
        return '';
    }

    try {
        return new Intl.DateTimeFormat(locale === 'fa' ? 'fa-IR' : 'en-GB', {
            year: 'numeric',
            month: '2-digit',
            day: '2-digit',
        }).format(new Date(seconds * 1000));
    } catch (unavailable) {
        void unavailable;
        return '';
    }
}

/**
 * Formats a server-supplied numeric amount with the runtime currency
 * symbol. No arithmetic is performed: the value is only rendered.
 *
 * @param {number|string|null} value Raw amount from the server.
 * @param {string} symbol Currency symbol from the runtime config.
 * @param {string} locale Locale tag for Intl.
 * @returns {string} Amount label or an empty string when unavailable.
 */
export function formatAmount(value, symbol, locale) {
    const amount = Number(value);
    if (!Number.isFinite(amount)) {
        return '';
    }

    let rendered;
    try {
        rendered = new Intl.NumberFormat(locale === 'fa' ? 'fa-IR' : 'en-GB', {
            maximumFractionDigits: 2,
        }).format(amount);
    } catch (unavailable) {
        void unavailable;
        rendered = String(amount);
    }

    const unit = typeof symbol === 'string' ? symbol.trim() : '';

    return unit === '' ? rendered : rendered + ' ' + unit;
}

const PERSIAN_DIGITS = ['۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹'];

/**
 * Renders a server-supplied EXACT decimal string (Phase 8.3).
 *
 * The server sends canonical decimal strings for balances and payments.
 * This helper groups thousands and localizes digits WITHOUT converting
 * the value to a JavaScript number, so no precision is lost and no
 * rounding can occur. Anything that is not a canonical decimal string is
 * refused (an unreadable amount is never guessed).
 *
 * @param {string|null} value Canonical decimal string from the server.
 * @param {string} symbol Currency symbol from the runtime config.
 * @param {string} locale Locale tag ('fa' | 'en').
 * @returns {string} Amount label or an empty string when unreadable.
 */
export function formatDecimalAmount(value, symbol, locale) {
    if (typeof value !== 'string') {
        return '';
    }

    const match = /^(-?)(0|[1-9][0-9]*)(?:\.([0-9]+))?$/.exec(value.trim());
    if (!match) {
        return '';
    }

    const persian = locale === 'fa';
    const groupSeparator = persian ? '٬' : ',';
    const decimalSeparator = persian ? '٫' : '.';

    const integerPart = match[2];
    const fractionPart = match[3] || '';
    const isZero = /^0*$/.test(integerPart) && /^0*$/.test(fractionPart);

    let grouped = '';
    let rest = integerPart;
    while (rest.length > 3) {
        grouped = groupSeparator + rest.slice(-3) + grouped;
        rest = rest.slice(0, -3);
    }
    grouped = rest + grouped;

    let rendered = grouped;
    if (fractionPart !== '') {
        rendered += decimalSeparator + fractionPart;
    }
    if (match[1] === '-' && !isZero) {
        rendered = '-' + rendered;
    }

    if (persian) {
        rendered = rendered.replace(/[0-9]/g, (digit) => PERSIAN_DIGITS[Number(digit)]);
    }

    const unit = typeof symbol === 'string' ? symbol.trim() : '';

    return unit === '' ? rendered : rendered + ' ' + unit;
}

/**
 * Only well-formed http(s) links are rendered (defense in depth: an
 * unexpected scheme is dropped rather than linked).
 *
 * @param {string} value Candidate URL.
 * @returns {string} Safe URL or an empty string.
 */
export function safeLink(value) {
    if (typeof value !== 'string' || value === '') {
        return '';
    }

    return /^https?:\/\//i.test(value) ? value : '';
}
