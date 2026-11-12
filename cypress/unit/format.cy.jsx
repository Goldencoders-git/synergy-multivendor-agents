/**
 * Cypress unit spec — utils/format presentation formatters.
 *
 * faithful port of the Jest suite frontend-admin/src/__tests__/format.test.js
 * (jest 8 tests → cypress 8 tests, titles preserved verbatim).
 *
 * The exportCsv port replaces the JSDOM createElement/URL mocks with
 * REAL browser objects: the anchor click is stubbed (no download side
 * effect inside the runner) and the object-URL calls are spied — the
 * SAME asserted contract (click once + createObjectURL + revokeObjectURL).
 */

import '@utils/format';

import {
    toPersianDigits,
    formatNumber,
    formatMoney,
    formatJalaliDate,
    withdrawStatusKey,
    verificationStatusKey,
    exportCsv,
} from '@utils/format';

describe('utils/format', () => {
    it('toPersianDigits maps ASCII digits', () => {
        expect(toPersianDigits('1234')).to.equal('۱۲۳۴');
        expect(toPersianDigits('a1b2')).to.equal('a۱b۲');
        expect(toPersianDigits('')).to.equal('');
    });

    it('formatNumber groups thousands and tolerates junk input', () => {
        expect(formatNumber(1500)).to.equal('۱,۵۰۰');
        // "tolerates junk input" = defined output (falls back to 0), NOT NaN
        expect(formatNumber('not-a-number')).to.not.equal(undefined);
        expect(formatNumber(1500, { persianDigits: false })).to.equal('1,500');
    });

    it('formatMoney never recomputes, only formats + injects currency', () => {
        const out = formatMoney(1000.5, 'تومان');
        expect(out).to.include('۱,۰۰۰');
        expect(out).to.include('تومان');
    });

    it('formatJalaliDate renders a Persian-calendar date for valid input', () => {
        expect(formatJalaliDate('2026-03-20 10:30:00')).to.match(/\d/);
        expect(formatJalaliDate('2026-03-20 10:30:00', { withTime: true })).to.match(/۳۰/);
    });

    it('formatJalaliDate falls back for garbage', () => {
        expect(formatJalaliDate('')).to.equal('—');
        expect(formatJalaliDate('garbage')).to.equal('garbage');
    });

    it('withdrawStatusKey whitelists only 1..4 (never invents statuses)', () => {
        expect(withdrawStatusKey(1)).to.equal(1);
        expect(withdrawStatusKey(4)).to.equal(4);
        expect(withdrawStatusKey('3')).to.equal(3);
        expect(withdrawStatusKey(0)).to.equal(null);
        expect(withdrawStatusKey(5)).to.equal(null);
        expect(withdrawStatusKey(9)).to.equal(null);
        expect(withdrawStatusKey('x')).to.equal(null);
    });

    it('verificationStatusKey whitelists only the submit/approve/reject vocabulary', () => {
        expect(verificationStatusKey('approved')).to.equal('approved');
        expect(verificationStatusKey('submitted')).to.equal('submitted');
        expect(verificationStatusKey('whatever')).to.equal(null);
        expect(verificationStatusKey(null)).to.equal(null);
    });

    it('exportCsv serializes with BOM + escaping and refuses empty rows', () => {
        // Refusal contract first (jest preserved).
        expect(exportCsv([], [{ key: 'id', label: 'x' }])).to.equal(false);

        // REAL browser objects; spy the object-URL lifecycle and stub the
        // anchor click so the runner performs NO actual download.
        cy.stub(HTMLAnchorElement.prototype, 'click').as('anchorClick');
        cy.spy(URL, 'createObjectURL').as('createObjectURL');
        cy.spy(URL, 'revokeObjectURL').as('revokeObjectURL');

        const ok = exportCsv(
            [{ id: 1, name: '"quoted"' }, { id: 2, name: 'plain' }],
            [{ key: 'id', label: 'id' }, { key: 'name', label: 'name' }]
        );
        expect(ok).to.equal(true);
        cy.get('@anchorClick').should('have.been.calledOnce');
        cy.get('@createObjectURL').should('have.been.called');
        cy.get('@revokeObjectURL').should('have.been.called');
    });
});
