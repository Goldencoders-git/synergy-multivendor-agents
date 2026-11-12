/**
 * Component c-test — the shared mutation-failure error extractor
 * (api/errorMessage, phase-3.1 D-5 fix family). Same priority contract as
 * the jest unit suite: normalized error.message first, RTK
 * error.data.message compatible, localized fallback last.
 */

import { extractErrorMessage } from '@api/errorMessage';

describe('api/errorMessage.extractErrorMessage (cypress component)', () => {
    it('prefers the normalized server message on error.message', () => {
        const error = { status: 400, message: 'Invalid commission settings payload.', data: { message: 'nested' } };
        expect(extractErrorMessage(error, 'fallback')).to.equal('Invalid commission settings payload.');
    });

    it('stays compatible with the RTK error.data.message nesting', () => {
        expect(extractErrorMessage({ status: 400, data: { message: 'nested copy' } }, 'fallback')).to.equal('nested copy');
        expect(extractErrorMessage({}, 'fallback')).to.equal('fallback');
    });

    it('uses the fallback when no message exists anywhere', () => {
        expect(extractErrorMessage(undefined, 'ذخیره ناموفق بود. مقادیر را بررسی کنید.'))
            .to.equal('ذخیره ناموفق بود. مقادیر را بررسی کنید.');
        expect(extractErrorMessage({ status: 500 }, 'fallback')).to.equal('fallback');
        expect(extractErrorMessage(null)).to.equal('');
        expect(extractErrorMessage({ data: null }, 'x')).to.equal('x');
    });

    it('extracts a network-normalized message verbatim', () => {
        expect(extractErrorMessage({ message: 'Network request failed' }, 'fallback'))
            .to.equal('Network request failed');
    });
});
