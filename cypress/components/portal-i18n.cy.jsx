/**
 * Component tests — Synergy portal localization contract (Phase 8.2).
 *
 * The portal ships two dictionaries. Any key that exists in one and not
 * the other silently degrades to the raw key in the UI, so parity is
 * asserted structurally (same key set, no empty values, both directions
 * mapped).
 */

import en from '../../frontend-portal/src/i18n/en.json';
import fa from '../../frontend-portal/src/i18n/fa.json';
import { isRtlLanguage, RTL_LANGUAGES, detectLanguage } from '../../frontend-portal/src/i18n';

/**
 * Flattens a dictionary to dotted keys.
 *
 * @param {Object} source Dictionary.
 * @param {string} [prefix]
 * @returns {Object<string, *>} Flattened map.
 */
function flatten(source, prefix = '') {
    return Object.keys(source).reduce((acc, key) => {
        const path = prefix ? prefix + '.' + key : key;
        const value = source[key];

        if (value && typeof value === 'object' && !Array.isArray(value)) {
            return { ...acc, ...flatten(value, path) };
        }

        acc[path] = value;
        return acc;
    }, {});
}

describe('Synergy portal — i18n parity', () => {
    it('declares exactly the same keys in both dictionaries', () => {
        const enFlat = flatten(en);
        const faFlat = flatten(fa);

        expect(Object.keys(faFlat).sort()).to.deep.equal(Object.keys(enFlat).sort());
    });

    it('has no empty translations', () => {
        [en, fa].forEach((dictionary) => {
            Object.entries(flatten(dictionary)).forEach(([key, value]) => {
                expect(typeof value, key + ' must be a string').to.equal('string');
                expect(value.trim(), key + ' must not be empty').to.not.equal('');
            });
        });
    });

    it('maps Persian to RTL and English to LTR', () => {
        expect(RTL_LANGUAGES).to.deep.equal(['fa']);
        expect(isRtlLanguage('fa')).to.equal(true);
        expect(isRtlLanguage('en')).to.equal(false);
    });

    it('honors an explicit runtime language override', () => {
        expect(detectLanguage({ i18nLanguage: 'en' })).to.equal('en');
        expect(detectLanguage({ i18nLanguage: 'fa' })).to.equal('fa');
    });
});
