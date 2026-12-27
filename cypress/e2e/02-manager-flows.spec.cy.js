/**
 * Cypress E2E — manager flows over the REAL WordPress data plane.
 *
 * Covers the documented manager read/write workflows: representative
 * management, withdrawal management (+ whitelisted status write),
 * commission settings, product price/stock edit and the bot flag.
 *
 * Corrective side phase 2026-12-23 (WP10-3-C01): the product-write coverage
 * was replaced. The earlier product tests asserted only that a request was
 * issued; they did not assert HTTP status, response body or persisted state,
 * and so missed the WP10-3-D01 fatal response on both product-write
 * endpoints. The product tests below use the deterministic fixture product
 * created by `tests/live/product-write-fixture.php` and assert:
 *   - request URL, method (POST with JSON body; D-08) and payload;
 *   - HTTP 200 and the JSON response body {success:true};
 *   - legacy GET routes remain accepted for existing consumers (D-08);
 *   - persisted product state via `product-write-fixture.php inspect`;
 *   - UI success/error surfacing (no false success on a server error);
 *   - guest 401 and authenticated non-capable 403 without state change;
 *   - invalid requests 400/404 without unintended persistence.
 * Only fixture-owned records (marker-owned product and fixture viewer user)
 * are created and cleaned up by the fixture reset command.
 *
 * The fixture product baseline is: regular 150000, no sale price, in stock,
 * bot flag 0.
 */

import { itE2e } from '../support/e2e-gate';

const FIXTURE = 'php tests/live/product-write-fixture.php';
const SEARCH = 'SMA E2E Product Write Fixture';
const VIEWER_LOGIN = 'sma_e2e_product_viewer';
const VIEWER_PASSWORD = 'Sma-E2E-Fixture-#2026!';
const BASELINE = {
    regular_price: '150000',
    sale_price: '',
    stock_status: 'instock',
    update_by_bot: '0',
};

function php(command) {
    return cy.exec(command, { timeout: 180000, failOnNonZeroExit: true });
}

function fixture(command) {
    return php(FIXTURE + ' ' + command).then(({ stdout }) => JSON.parse(stdout));
}

function logOut() {
    cy.clearAllCookies();
    cy.clearAllLocalStorage();
    cy.clearAllSessionStorage();
}

function adminLogin() {
    logOut();
    cy.session('admin', () => cy.wpAdminLogin());
}

function searchFixture() {
    // Match only the final full-text search read (not the unfiltered first load
    // and not the intermediate per-keystroke reads).
    cy.intercept(
        'GET',
        /\/wp-json\/sma-admin\/v1\/products\?.*search=SMA(\+|%20)E2E(\+|%20)Product(\+|%20)Write(\+|%20)Fixture/
    ).as('fixtureSearch');
    cy.visitAdminApp('#/products');
    cy.contains('label', 'جستجو')
        .closest('.MuiFormControl-root')
        .find('input')
        .should('be.visible')
        .type(SEARCH);
    cy.wait('@fixtureSearch').its('response.statusCode').should('eq', 200);
    cy.contains('[role="grid"]', SEARCH, { timeout: 30000 }).should('be.visible');
}

function assertBaselineUnchanged(productId) {
    fixture('inspect ' + productId).then((state) => {
        expect(state.regular_price, 'regular price unchanged').to.eq(BASELINE.regular_price);
        expect(state.sale_price, 'sale price unchanged').to.eq(BASELINE.sale_price);
        expect(state.stock_status, 'stock status unchanged').to.eq(BASELINE.stock_status);
        expect(state.update_by_bot, 'bot flag unchanged').to.eq(BASELINE.update_by_bot);
    });
}

describe('manager flows (Cypress E2E)', () => {
    beforeEach(() => {
        cy.session('admin', () => cy.wpAdminLogin());
    });

    itE2e('representatives: the list grid renders API rows with the Persian headers', () => {
        cy.visitAdminApp('#/representatives');
        cy.get('[role="grid"]').should('exist');
        cy.contains('نام نمایشی').should('be.visible');
    });

    itE2e('withdrawals: the list renders and the status dialog writes the whitelisted contract', () => {
        cy.intercept('GET', '**/wp-json/sma-admin/v1/withdraws*').as('withdrawsRead');
        cy.visitAdminApp('#/withdraws');
        cy.wait('@withdrawsRead').its('response.statusCode').should('eq', 200);
        cy.contains('برداشت‌ها').should('be.visible');
        cy.intercept('POST', '**/wp-json/sma-admin/v1/withdraws/*/status').as('statusWrite');
        cy.contains('button', 'تغییر وضعیت').first().click();
        cy.get('[role="dialog"]').should('be.visible');
        // confirm writes POST /withdraws/{id}/status (1..4 vocabulary)
        cy.get('[role="dialog"]').find('[role="combobox"]').click();
        cy.get('[role="option"]').last().click();
        cy.get('[role="dialog"]').contains('button', 'تأیید').click();
        cy.wait('@statusWrite').then((interception) => {
            expect([1, 2, 3, 4]).to.include(interception.request.body.status);
        });
    });

    itE2e('commission settings: validated save posts the fixed|percent payload', () => {
        cy.intercept('GET', '**/wp-json/sma-admin/v1/commissions/settings').as('settingsRead');
        cy.intercept('POST', '**/wp-json/sma-admin/v1/commissions/settings').as('settingsWrite');
        cy.visitAdminApp('#/commissions/settings');
        cy.wait('@settingsRead').its('response.statusCode').should('eq', 200);
        cy.contains('button', 'ذخیره').first().click();
        cy.get('[role="dialog"]').contains('button', 'تأیید').click();
        cy.wait('@settingsWrite').its('response.statusCode').should('eq', 200);
    });
});

describe('product writes — response, persistence and refusals (WP10-3-C01)', () => {
    let fx;

    beforeEach(() => {
        adminLogin();
        fixture('seed').then((data) => {
            fx = data;
            expect(fx.product_id, 'fixture product id').to.be.greaterThan(0);
        });
    });

    afterEach(() => {
        php(FIXTURE + ' reset');
    });

    itE2e('products: the edit dialog updates price/sale/stock, returns HTTP 200 {success:true} and persists the product', () => {
        searchFixture();

        cy.contains('button', 'ویرایش').first().click();
        cy.get('[role="dialog"]').should('be.visible');
        cy.get('[role="dialog"]').contains('label', /^قیمت$/).closest('.MuiFormControl-root').find('input')
            .should('have.value', '150000')
            .clear()
            .type('175000');
        cy.get('[role="dialog"]').contains('label', /^قیمت فروش ویژه$/).closest('.MuiFormControl-root').find('input')
            .clear()
            .type('125000');
        cy.get('[role="dialog"] [role="switch"]').should('be.checked').click();
        cy.get('[role="dialog"] [role="switch"]').should('not.be.checked');

        cy.intercept('POST', '**/wp-json/synergy/v1/updateproduct').as('productWrite');
        cy.get('[role="dialog"]').contains('button', 'تأیید').click();

        cy.wait('@productWrite').then(({ request, response }) => {
            expect(request.method, 'HTTP method').to.eq('POST');
            const url = new URL(request.url);
            expect(url.pathname, 'endpoint path').to.eq('/wp-json/synergy/v1/updateproduct');
            expect(String(request.body.id), 'product id').to.eq(String(fx.product_id));
            expect(String(request.body.price), 'price parameter').to.eq('175000');
            expect(String(request.body.sale_price), 'sale price parameter').to.eq('125000');
            expect(String(request.body.is_in_stock), 'stock parameter').to.eq('0');
            expect(url.searchParams.get('t'), 'no cache-buster on the write').to.eq(null);
            expect(response.statusCode, 'HTTP status').to.eq(200);
            expect(response.body, 'JSON response body').to.deep.eq({ success: true });
        });

        cy.contains('با موفقیت ذخیره شد').should('be.visible');
        cy.contains('[role="gridcell"]', /^ناموجود$/).should('be.visible');

        fixture('inspect ' + fx.product_id).then((state) => {
            expect(state.regular_price, 'persisted regular price').to.eq('175000');
            expect(state.sale_price, 'persisted sale price').to.eq('125000');
            expect(state.stock_status, 'persisted stock status').to.eq('outofstock');
            expect(state.update_by_bot, 'unrelated bot flag unchanged').to.eq('0');
        });
    });

    itE2e('products: a server error on the edit write shows an error, no success message, and leaves the product unchanged', () => {
        searchFixture();

        cy.contains('button', 'ویرایش').first().click();
        cy.get('[role="dialog"]').should('be.visible');
        cy.get('[role="dialog"]').contains('label', /^قیمت$/).closest('.MuiFormControl-root').find('input')
            .clear()
            .type('199000');

        cy.intercept('POST', '**/wp-json/synergy/v1/updateproduct', {
            statusCode: 500,
            body: { code: 'sma_e2e_forced_failure', message: 'SMA E2E forced server failure' },
        }).as('productWriteFail');
        cy.get('[role="dialog"]').contains('button', 'تأیید').click();

        cy.wait('@productWriteFail').its('response.statusCode').should('eq', 500);
        cy.contains('SMA E2E forced server failure').should('be.visible');
        cy.contains('با موفقیت ذخیره شد').should('not.exist');
        cy.contains('[role="gridcell"]', /^موجود$/).should('be.visible');
        assertBaselineUnchanged(fx.product_id);
    });

    itE2e('products: the bot-flag toggle sends the contract, returns HTTP 200 {success:true}, and persists both directions', () => {
        searchFixture();

        cy.intercept('POST', '**/wp-json/synergy/v1/updateproductbybot').as('botWriteOn');
        cy.get('[role="grid"] .MuiSwitch-input').first().click();
        cy.wait('@botWriteOn').then(({ request, response }) => {
            expect(request.method, 'HTTP method').to.eq('POST');
            const url = new URL(request.url);
            expect(url.pathname, 'endpoint path').to.eq('/wp-json/synergy/v1/updateproductbybot');
            expect(String(request.body.id), 'product id').to.eq(String(fx.product_id));
            expect(String(request.body.update_by_bot), 'bot flag parameter').to.eq('1');
            expect(response.statusCode, 'HTTP status').to.eq(200);
            expect(response.body, 'JSON response body').to.deep.eq({ success: true });
        });
        cy.contains('با موفقیت ذخیره شد').should('be.visible');
        cy.get('[role="grid"] .MuiSwitch-input').first().should('be.checked');
        fixture('inspect ' + fx.product_id).then((state) => {
            expect(state.update_by_bot, 'persisted bot flag ON').to.eq('1');
            expect(state.regular_price, 'unrelated regular price unchanged').to.eq('150000');
            expect(state.sale_price, 'unrelated sale price unchanged').to.eq('');
            expect(state.stock_status, 'unrelated stock unchanged').to.eq('instock');
        });

        cy.intercept('POST', '**/wp-json/synergy/v1/updateproductbybot').as('botWriteOff');
        cy.get('[role="grid"] .MuiSwitch-input').first().click();
        cy.wait('@botWriteOff').then(({ request, response }) => {
            expect(request.method, 'HTTP method off').to.eq('POST');
            expect(String(request.body.update_by_bot), 'bot flag parameter off').to.eq('0');
            expect(response.statusCode, 'HTTP status').to.eq(200);
            expect(response.body, 'JSON response body').to.deep.eq({ success: true });
        });
        cy.get('[role="grid"] .MuiSwitch-input').first().should('not.be.checked');
        fixture('inspect ' + fx.product_id).then((state) => {
            expect(state.update_by_bot, 'persisted bot flag OFF').to.eq('0');
        });
    });

    itE2e('products: a server error on the bot-flag write shows an error, no success message, and leaves the flag unchanged', () => {
        searchFixture();

        cy.intercept('POST', '**/wp-json/synergy/v1/updateproductbybot', {
            statusCode: 500,
            body: { code: 'sma_e2e_forced_failure', message: 'SMA E2E forced bot failure' },
        }).as('botWriteFail');
        cy.get('[role="grid"] .MuiSwitch-input').first().click();

        cy.wait('@botWriteFail').its('response.statusCode').should('eq', 500);
        cy.contains('SMA E2E forced bot failure').should('be.visible');
        cy.contains('با موفقیت ذخیره شد').should('not.exist');
        cy.get('[role="grid"] .MuiSwitch-input').first().should('not.be.checked');
        assertBaselineUnchanged(fx.product_id);
    });

    itE2e('products: guest 401 and authenticated subscriber 403 are refused for both endpoints without changing the product', () => {
        const productPath = '/wp-json/synergy/v1/updateproduct';
        const botPath = '/wp-json/synergy/v1/updateproductbybot';
        const productBody = { id: String(fx.product_id), price: '100', is_in_stock: '1' };
        const botBody = { id: String(fx.product_id), update_by_bot: '1' };

        logOut();
        cy.request({ url: productPath, method: 'POST', body: productBody, headers: { Accept: 'application/json' }, failOnStatusCode: false }).then((response) => {
            expect(response.status, 'guest updateproduct refused').to.eq(401);
            expect(response.body && response.body.code, 'guest updateproduct code').to.eq('rest_forbidden');
        });
        cy.request({ url: botPath, method: 'POST', body: botBody, headers: { Accept: 'application/json' }, failOnStatusCode: false }).then((response) => {
            expect(response.status, 'guest updateproductbybot refused').to.eq(401);
            expect(response.body && response.body.code, 'guest updateproductbybot code').to.eq('rest_forbidden');
        });
        assertBaselineUnchanged(fx.product_id);

        cy.request({ method: 'GET', url: '/wp-login.php' });
        cy.request({
            method: 'POST',
            url: '/wp-login.php',
            form: true,
            body: {
                log: VIEWER_LOGIN,
                pwd: VIEWER_PASSWORD,
                rememberme: 'forever',
                'wp-submit': 'Log In',
                redirect_to: '/my-account/',
                testcookie: '1',
            },
            followRedirect: true,
        });

        cy.request({ method: 'GET', url: '/wp-admin/admin-ajax.php?action=rest-nonce' }).then((nonceResponse) => {
            const nonce = String(nonceResponse.body || '').trim();
            expect(nonce, 'subscriber REST nonce').to.not.eq('');

            cy.request({
                url: productPath,
                method: 'POST',
                body: productBody,
                headers: { Accept: 'application/json', 'X-WP-Nonce': nonce },
                failOnStatusCode: false,
            }).then((response) => {
                expect(response.status, 'subscriber updateproduct refused').to.eq(403);
                expect(response.body && response.body.code, 'subscriber updateproduct code').to.eq('rest_forbidden');
            });
            cy.request({
                url: botPath,
                method: 'POST',
                body: botBody,
                headers: { Accept: 'application/json', 'X-WP-Nonce': nonce },
                failOnStatusCode: false,
            }).then((response) => {
                expect(response.status, 'subscriber updateproductbybot refused').to.eq(403);
                expect(response.body && response.body.code, 'subscriber updateproductbybot code').to.eq('rest_forbidden');
            });
        });

        assertBaselineUnchanged(fx.product_id);
    });

    itE2e('products: invalid requests to both endpoints are rejected without changing the product', () => {
        cy.visitAdminApp('#/products');
        cy.window().its('smaAdminApp.wpRestNonce').then((nonce) => {
            expect(nonce, 'admin REST nonce').to.be.a('string').and.not.eq('');

            const cases = [
                ['/wp-json/synergy/v1/updateproduct', { id: 'abc', price: '100', is_in_stock: '1' }, 400, 'sma_rest_invalid_id'],
                ['/wp-json/synergy/v1/updateproduct', { id: String(fx.product_id), price: 'abc', is_in_stock: '1' }, 400, 'sma_rest_invalid_price'],
                ['/wp-json/synergy/v1/updateproduct', { id: String(fx.product_id), price: '100', is_in_stock: 'maybe' }, 400, 'sma_rest_invalid_stock'],
                ['/wp-json/synergy/v1/updateproduct', { id: String(fx.product_id), price: '100', sale_price: '200', is_in_stock: '1' }, 400, 'sma_rest_sale_price_exceeds_regular'],
                ['/wp-json/synergy/v1/updateproduct', { id: '999999999', price: '100', is_in_stock: '1' }, 404, 'sma_rest_product_not_found'],
                ['/wp-json/synergy/v1/updateproductbybot', { id: 'abc', update_by_bot: '1' }, 400, 'sma_rest_invalid_id'],
                ['/wp-json/synergy/v1/updateproductbybot', { id: '999999999', update_by_bot: '1' }, 404, 'sma_rest_product_not_found'],
            ];

            cases.forEach(([url, body, status, code]) => {
                cy.request({
                    url,
                    method: 'POST',
                    body,
                    headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-WP-Nonce': nonce },
                    failOnStatusCode: false,
                }).then((response) => {
                    expect(response.status, url + ' HTTP status').to.eq(status);
                    expect(response.body && response.body.code, url + ' error code').to.eq(code);
                });
            });
        });

        assertBaselineUnchanged(fx.product_id);
    });

    itE2e('products: the legacy GET routes remain accepted for existing consumers (D-08 backward compatibility)', () => {
        cy.visitAdminApp('#/products');
        cy.window().its('smaAdminApp.wpRestNonce').then((nonce) => {
            expect(nonce, 'admin REST nonce').to.be.a('string').and.not.eq('');
            cy.request({
                url: '/wp-json/synergy/v1/updateproduct?id=' + fx.product_id + '&price=150000&is_in_stock=1',
                method: 'GET',
                headers: { Accept: 'application/json', 'X-WP-Nonce': nonce },
                failOnStatusCode: false,
            }).then((response) => {
                expect(response.status, 'legacy GET updateproduct accepted').to.eq(200);
                expect(response.body, 'legacy GET updateproduct body').to.deep.eq({ success: true });
            });
            cy.request({
                url: '/wp-json/synergy/v1/updateproductbybot?id=' + fx.product_id + '&update_by_bot=0',
                method: 'GET',
                headers: { Accept: 'application/json', 'X-WP-Nonce': nonce },
                failOnStatusCode: false,
            }).then((response) => {
                expect(response.status, 'legacy GET updateproductbybot accepted').to.eq(200);
                expect(response.body, 'legacy GET updateproductbybot body').to.deep.eq({ success: true });
            });
        });
        assertBaselineUnchanged(fx.product_id);
    });
});
