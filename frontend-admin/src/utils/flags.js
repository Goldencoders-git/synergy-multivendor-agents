/**
 * Truthiness contract for server-delivered FLAG columns
 * (e.g. products.update_by_bot, which arrives as the STRINGS '1'/'0').
 *
 * Phase-3 defect D-4: `Boolean('0') === true` rendered the OFF flag as an
 * ON switch. Flags are ON only for the exact enabled representations;
 * everything else — including the string '0' and numeric 0 — is OFF.
 *
 * @param {Boolean|Number|String|*} value
 * @returns {Boolean}
 */
export function isEnabledFlag(value) {
    return value === true || value === 1 || value === '1' || value === 'true';
}
