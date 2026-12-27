/**
 * Component spec — Global Administrator reconstruction.
 *
 * Covers the parts that do not need a live WordPress:
 *  - locale-driven formatting (Persian and English);
 *  - locale → language/direction detection (the single source);
 *  - translation parity between the two shipped bundles;
 *  - the navigation contract (one model, groups included);
 *  - settlement action gating (terminal states offer no action);
 *  - two of the new screens rendering their real server contract.
 */

import React from 'react';

import { mountWithProviders, REST_ROOT } from '../support/mountApp';
import { detectLanguage, detectDirection } from '@i18n';
import { formatNumber, formatJalaliDate, setFormatLocale } from '@utils/format';
import { NAV_ITEMS, NAV_GROUPS } from '@app/AppShell';
import { ALLOWED_ACTIONS } from '@features/Settlement';
import { Modules } from '@features/Modules';
import { Principals } from '@features/Principals';

import en from '../../frontend-admin/src/i18n/en.json';
import fa from '../../frontend-admin/src/i18n/fa.json';

function flatten(object, prefix = '', out = {}) {
    Object.keys(object).forEach((key) => {
        const value = object[key];
        const path = prefix ? prefix + '.' + key : key;
        if (value && typeof value === 'object' && !Array.isArray(value)) {
            flatten(value, path, out);
        } else {
            out[path] = value;
        }
    });
    return out;
}

describe('locale-driven presentation', () => {
    it('numbers use Latin digits in English and Persian digits in Persian', () => {
        setFormatLocale('en');
        expect(formatNumber(1250000)).to.equal('1,250,000');
        setFormatLocale('fa');
        expect(formatNumber(1250000)).to.equal('۱,۲۵۰,۰۰۰');
        setFormatLocale('en');
    });

    it('dates use the Gregorian calendar in English and the Jalali calendar in Persian', () => {
        setFormatLocale('en');
        expect(formatJalaliDate('2025-08-12 10:30:00', { withTime: false })).to.equal('12/08/2025');
        setFormatLocale('fa');
        // Jalali year (date digits stay Latin by the documented nu-latn rule)
        expect(formatJalaliDate('2025-08-12 10:30:00', { withTime: false })).to.contain('1404');
        setFormatLocale('en');
    });

    it('language and direction come from the WordPress locale only', () => {
        expect(detectLanguage({ i18nLanguage: 'fa' })).to.equal('fa');
        expect(detectLanguage({ i18nLanguage: 'en' })).to.equal('en');
        // no configuration: English, never a forced Persian default
        expect(detectLanguage({})).to.equal('en');
        expect(detectDirection({ i18nDirection: 'rtl' })).to.equal('rtl');
        expect(detectDirection({ i18nDirection: 'ltr' })).to.equal('ltr');
        expect(detectDirection({})).to.equal('ltr');
    });

    it('both locale bundles carry exactly the same keys', () => {
        const flatEn = flatten(en);
        const flatFa = flatten(fa);
        expect(Object.keys(flatEn).sort()).to.deep.equal(Object.keys(flatFa).sort());
        expect(Object.keys(flatEn).length).to.be.greaterThan(400);
    });
});

describe('navigation contract', () => {
    it('lists one grouped model that includes every reconstructed area', () => {
        const paths = NAV_ITEMS.map((item) => item.path);
        [
            '/dashboard',
            '/principals',
            '/representatives',
            '/marketers',
            '/affiliates',
            '/agreements',
            '/commissions/orders',
            '/commissions/obligations',
            '/settlement',
            '/adjustments',
            '/withdraws',
            '/products',
            '/verifications',
            '/notifications',
            '/reports',
            '/modules',
            '/settings',
        ].forEach((path) => {
            expect(paths).to.include(path);
        });
        const groups = new Set(NAV_ITEMS.map((item) => item.group));
        NAV_GROUPS.forEach((group) => expect(groups.has(group)).to.equal(true));
    });
});

describe('settlement action gating', () => {
    it('terminal states offer no action and approval is separate from dispatch', () => {
        expect(ALLOWED_ACTIONS.paid).to.deep.equal([]);
        expect(ALLOWED_ACTIONS.cancelled).to.deep.equal([]);
        expect(ALLOWED_ACTIONS.ready_for_approval).to.include('approve');
        expect(ALLOWED_ACTIONS.ready_for_approval).to.not.include('payment/dispatch');
        expect(ALLOWED_ACTIONS.approved).to.deep.equal(['payment/dispatch']);
    });
});

describe('reconstructed screens', () => {
    it('Modules renders the server state and offers five switches', () => {
        cy.intercept('GET', '**/wp-json/sma-commercial/v1/modules', {
            modules: {
                representatives: true,
                affiliates: false,
                marketers: true,
                attribution: false,
                settlements: false,
            },
        }).as('modules');

        mountWithProviders(<Modules />);
        cy.wait('@modules');

        cy.contains('ماژول‌های تجاری').should('exist');
        // PO-SETTLEMENT-01: settlement is the fifth switchable module.
        cy.get('input[type="checkbox"]').should('have.length', 5);
        cy.contains('ماژول تسویه').should('exist');
    });

    it('Principals explains the explicit-association rule when none is authorized', () => {
        cy.intercept('GET', REST_ROOT + '/principals', {
            items: [],
            total: 0,
            claimable: [],
            current: null,
        }).as('principals');

        mountWithProviders(<Principals />);
        cy.wait('@principals');

        cy.contains('هیچ کسب‌وکاری به حساب شما متصل نیست').should('exist');
        cy.contains('این فهرست پاسخ سرور است').should('exist');
    });
});
