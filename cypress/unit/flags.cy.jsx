/**
 * Cypress unit spec — utils/flags isEnabledFlag.
 *
 * faithful port of the Jest suite frontend-admin/src/__tests__/flags.test.js
 * (Phase-3.1 D-4 regression family; jest 4 tests → cypress 4 tests, titles
 * preserved verbatim). Assertions preserved 1:1 with Chai equality.
 */

import { isEnabledFlag } from '@utils/flags';

describe('utils/flags isEnabledFlag (exact string-flag contract)', () => {
    it('enabled representations: true / 1 / "1" / "true"', () => {
        expect(isEnabledFlag(true)).to.equal(true);
        expect(isEnabledFlag(1)).to.equal(true);
        expect(isEnabledFlag('1')).to.equal(true);
        expect(isEnabledFlag('true')).to.equal(true);
    });

    it("the '0' string and numeric zero are OFF (the D-4 regression)", () => {
        expect(isEnabledFlag(false)).to.equal(false);
        expect(isEnabledFlag(0)).to.equal(false);
        expect(isEnabledFlag('0')).to.equal(false);
        expect(isEnabledFlag('false')).to.equal(false);
    });

    it('empty / missing values are OFF', () => {
        expect(isEnabledFlag('')).to.equal(false);
        expect(isEnabledFlag(null)).to.equal(false);
        expect(isEnabledFlag(undefined)).to.equal(false);
    });

    it('loose animation/truthy words and other numbers are OFF (no generic Boolean coercion)', () => {
        expect(isEnabledFlag('yes')).to.equal(false);
        expect(isEnabledFlag('on')).to.equal(false);
        expect(isEnabledFlag('00')).to.equal(false);
        expect(isEnabledFlag('01')).to.equal(false);
        expect(isEnabledFlag(2)).to.equal(false);
        expect(isEnabledFlag({})).to.equal(false);
        expect(isEnabledFlag([])).to.equal(false);
    });
});
