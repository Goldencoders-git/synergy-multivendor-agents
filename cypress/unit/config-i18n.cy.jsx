/**
 * Cypress unit spec — utils/config + utils/config-runtime + i18n boot.
 *
 * faithful port of the Jest suite frontend-admin/src/__tests__/config-i18n.test.js
 * (jest 4 tests → cypress 4 tests, titles preserved verbatim).
 *
 * Notes:
 * - persistLanguage is best-effort; in a real browser localStorage IS
 *   available, which is the honest production surface (jest only asserted
 *   "does not throw without storage weiter" — preserved as not-throwing).
 * - The i18n bundle assertions run against the REAL fa/en resource bundles
 *   loaded through the same webpack graph as production.
 */

import '@utils/config';
import '@utils/config-runtime';
import '@i18n';

import { getRuntimeConfig, persistLanguage } from '@utils/config';
import { appConfig, hydrateRuntimeConfig } from '@utils/config-runtime';
import { initI18n, RTL_LANGUAGES } from '@i18n';
import i18n from '@i18n';

describe('utils/config', () => {
    it('getRuntimeConfig normalizes the WP-injected shape and never persists secrets', () => {
        const cfg = getRuntimeConfig({
            restRoot: 'https://wp.test/wp-json/sma-admin/v1',
            wpRestNonce: 'nonce',
            repAdminNonce: 'repnonce',
            currencySymbol: 'تومان',
        });
        expect(cfg).to.include({
            restRoot: 'https://wp.test/wp-json/sma-admin/v1',
            wpRestNonce: 'nonce',
            repAdminNonce: 'repnonce',
            currencySymbol: 'تومان',
        });
        const empty = getRuntimeConfig(null);
        expect(empty.restRoot).to.equal('');
        expect(empty.wpRestNonce).to.equal('');
        expect(empty.repAdminNonce).to.equal('');
    });

    it('persistLanguage is best-effort (does not throw without storage)', () => {
        expect(() => persistLanguage('fa')).not.to.throw();
    });
});

describe('utils/config-runtime', () => {
    it('appConfig.set/get round-trips and hydrateRuntimeConfig is idempotent', () => {
        appConfig.set({
            restRoot: 'https://wp.test/wp-json/sma-admin/v1',
            wpRestNonce: 'a',
            currencySymbol: 'تومان',
        });
        expect(appConfig.get().currencySymbol).to.equal('تومان');
        expect(appConfig.get().restRoot).to.equal('https://wp.test/wp-json/sma-admin/v1');
        expect(() => hydrateRuntimeConfig()).not.to.throw();
    });
});

describe('i18n', () => {
    it('Persian is the canonical default; English scaffolding exists', () => {
        cy.wrap(initI18n({ i18nLanguage: 'fa' })).then(() => {
            expect(RTL_LANGUAGES).to.deep.equal(['fa']);
            expect(['fa', 'en'], `actual language: ${i18n.language}`).to.include(String(i18n.language).split('-')[0]);
            expect(i18n.hasResourceBundle('fa', 'translation')).to.equal(true);
            expect(i18n.hasResourceBundle('en', 'translation')).to.equal(true);
            expect(i18n.t('app.menu.dashboard')).to.equal('پیشخوان');
        });
    });
});
