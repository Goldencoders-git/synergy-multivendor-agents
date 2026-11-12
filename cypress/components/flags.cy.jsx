/**
 * Component c-test #1 — the exact string-flag truthiness contract
 * (utils/flags, phase-3.1 defect D-4 regression family).
 *
 * products.update_by_bot arrives as the STRINGS '1'/'0'; Boolean('0') ===
 * true leaked OFF flags as ON switches before the 3.1 fix. Cypress is the
 * approved standard (owner Phase 3.2 mandate) — these are the same
 * assertions as the jest suite, through the same module graph.
 */

import { isEnabledFlag } from '@utils/flags';

describe('utils/flags.isEnabledFlag (cypress component)', () => {
    it('enables exactly true / 1 / "1" / "true"', () => {
        expect(isEnabledFlag(true)).to.equal(true);
        expect(isEnabledFlag(1)).to.equal(true);
        expect(isEnabledFlag('1')).to.equal(true);
        expect(isEnabledFlag('true')).to.equal(true);
    });

    it("renders '0' and 0 OFF (the D-4 Boolean('0') regression)", () => {
        expect(isEnabledFlag(false)).to.equal(false);
        expect(isEnabledFlag(0)).to.equal(false);
        expect(isEnabledFlag('0')).to.equal(false);
        expect(isEnabledFlag('false')).to.equal(false);
    });

    it('treats empty and missing values as OFF', () => {
        expect(isEnabledFlag('')).to.equal(false);
        expect(isEnabledFlag(null)).to.equal(false);
        expect(isEnabledFlag(undefined)).to.equal(false);
    });

    it('never applies generic truthiness (no Boolean coercion)', () => {
        expect(isEnabledFlag('yes')).to.equal(false);
        expect(isEnabledFlag('on')).to.equal(false);
        expect(isEnabledFlag('00')).to.equal(false);
        expect(isEnabledFlag('01')).to.equal(false);
        expect(isEnabledFlag(2)).to.equal(false);
        expect(isEnabledFlag({})).to.equal(false);
        expect(isEnabledFlag([])).to.equal(false);
    });
});
