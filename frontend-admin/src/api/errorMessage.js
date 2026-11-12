/**
 * One extractor for mutation-failure snackbars across the screens.
 *
 * The app has two authoritative error shapes:
 *  - axios/client-normalized errors (createApiClient + axiosBaseQuery):
 *    the server message lands on `error.message` (client.js:90) with the
 *    HTTP status on `error.httpStatus` and the WP code on `error.errorCode`.
 *  - standard RTK Query shaped errors (`error.data.message`), and the
 *    legacy admin-ajax payloads surfaced as error.message too.
 *
 * The Phase-3 defect D-5 was CommissionSettings reading ONLY
 * `error?.data?.message` — always undefined on normalized errors — so the
 * precise server validation message was dropped and a generic localized
 * copy was shown instead.
 *
 * @param {Object}  [error]   The caught mutation error (any shape above).
 * @param {String}  [fallback] Localized copy used when no server message exists.
 * @returns {String}
 */
export function extractErrorMessage(error, fallback) {
    const directMessage =
        error && typeof error === 'object' && typeof error.message === 'string' ? error.message : '';
    const nestedData =
        error && typeof error.data === 'object' && error.data !== null ? error.data : null;
    const nestedMessage = nestedData && typeof nestedData.message === 'string' ? nestedData.message : '';
    return directMessage || nestedMessage || fallback || '';
}
