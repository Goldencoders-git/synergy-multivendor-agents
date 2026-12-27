/**
 * E2E 37 — Representative verification documents: portal submission and
 * administrator review (Phase 9 acceptance readiness).
 *
 * Fixture: sma_e2e_docs_rep (mapped to the fixture vendor, no documents).
 * Reset with `php tests/live/verification-fixture.php reset-docs`.
 *
 * Journey: the Representative submits personal and address documents through
 * the portal, sees the submitted status and an authorized file download; the
 * Site Administrator approves the personal document and rejects the address
 * document (the existing correction-request status); the Representative sees
 * both decisions and can resubmit. Cross-user, cross-role and manipulated-id
 * attempts are refused server-side.
 */

import { itE2e } from '../support/e2e-gate';

const FIXTURE_PASSWORD = 'Sma-E2E-Fixture-#2026!';
const DOCS_USER = 'sma_e2e_docs_rep';

function loginAs(user) {
    cy.session([user, FIXTURE_PASSWORD], () => {
        cy.request({
            method: 'POST',
            url: '/wp-login.php',
            form: true,
            body: {
                log: user,
                pwd: FIXTURE_PASSWORD,
                rememberme: 'forever',
                'wp-submit': 'Log In',
                redirect_to: '/my-account/',
                testcookie: '1',
            },
            followRedirect: true,
        });
    });
}

function logOut() {
    cy.clearAllCookies();
    cy.clearAllLocalStorage();
    cy.clearAllSessionStorage();
}

function portalFetch(win, path, options = {}) {
    const nonce = String((win.smaPortalApp && win.smaPortalApp.wpRestNonce) || '');
    return win.fetch(path, {
        ...options,
        credentials: 'same-origin',
        headers: {
            Accept: 'application/json',
            'X-WP-Nonce': nonce,
            ...(options.headers || {}),
        },
    }).then(async (res) => ({ status: res.status, body: await res.json().catch(() => null) }));
}

function openVerification() {
    cy.get('[data-testid="portal-shell"]', { timeout: 40000 }).should('exist');
    cy.get('[data-testid="portal-nav-verification"]', { timeout: 40000 }).click({ force: true });
    cy.get('[data-testid="portal-verification"]', { timeout: 30000 }).should('exist');
}

function statusText(kind, timeout) {
    return cy.get('[data-testid="portal-verification-' + kind + '-status"]', timeout ? { timeout } : {});
}

function verificationSummary() {
    return cy.window().then((win) => portalFetch(win, '/wp-json/sma-commercial/v1/portal/verification')).then(({ status, body }) => {
        expect(status, 'own verification read').to.eq(200);
        return body;
    });
}

const PNG_BASE64 = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==';

// Valid uploads are NOT intercepted: Cypress request interception buffers
// multipart bodies as UTF-8 and corrupts binary files. The File is built inside
// the page from the exact 70-byte PNG fixture bytes.
function selectPng(selector) {
    cy.window().then((win) => {
        const bin = win.atob(PNG_BASE64);
        const bytes = new Uint8Array(bin.length);
        for (let i = 0; i < bin.length; i += 1) bytes[i] = bin.charCodeAt(i);
        const file = new win.File([bytes], 'sample-document.png', { type: 'image/png' });
        const dt = new win.DataTransfer();
        dt.items.add(file);
        const input = win.document.querySelector(selector);
        input.files = dt.files;
        input.dispatchEvent(new win.Event('change', { bubbles: true }));
        const chosen = input.files[0];
        expect(chosen.size, 'selected fixture size').to.eq(70);
        expect(chosen.type, 'selected fixture mime').to.eq('image/png');
    });
}

function fillPersonal() {
    cy.get('[data-testid="portal-verification-personal-firstname"]').clear({ force: true }).type('Ali', { force: true });
    cy.get('[data-testid="portal-verification-personal-lastname"]').clear({ force: true }).type('Tester', { force: true });
    cy.get('[data-testid="portal-verification-personal-tel"]').clear({ force: true }).type('02112345678', { force: true });
    cy.get('[data-testid="portal-verification-personal-mobile"]').clear({ force: true }).type('09121234567', { force: true });
    cy.get('[data-testid="portal-verification-personal-nationalcode"]').clear({ force: true }).type('1234567890', { force: true });
    cy.get('[data-testid="portal-verification-personal-email"]').clear({ force: true }).type('docs-rep@example.test', { force: true });
    cy.get('[data-testid="portal-verification-personal-bank"]').clear({ force: true }).type('Test Bank', { force: true });
    cy.get('[data-testid="portal-verification-personal-shaba"]').clear({ force: true }).type('1234567890', { force: true });
    cy.get('[data-testid="portal-verification-personal-type"]').clear({ force: true }).type('National ID', { force: true });
    selectPng('[data-testid="portal-verification-personal-file-input"]');
}

function fillAddress() {
    cy.get('[data-testid="portal-verification-address-address"]').clear({ force: true }).type('Test Street 1', { force: true });
    cy.get('[data-testid="portal-verification-address-state"]').clear({ force: true }).type('Tehran', { force: true });
    cy.get('[data-testid="portal-verification-address-postalcode"]').clear({ force: true }).type('12345678901', { force: true });
    selectPng('[data-testid="portal-verification-address-file-input"]');
}

describe('representative verification documents — portal and admin review', () => {
    beforeEach(() => {
        Cypress.config('pageLoadTimeout', 240000);
        Cypress.config('defaultCommandTimeout', 60000);
        Cypress.config('responseTimeout', 60000);
        Cypress.config('requestTimeout', 60000);
        cy.exec('php tests/live/verification-fixture.php reset-docs');
    });

    after(() => {
        cy.exec('php tests/live/verification-fixture.php reset-docs');
    });

    itE2e('the representative submits both documents, sees status and downloads own file, then the administrator decides and the representative sees the result', () => {
        logOut();
        loginAs(DOCS_USER);
        cy.visit('/my-account/synergy-portal/');
        openVerification();

        // Initial state: nothing submitted yet.
        statusText('personal').should('contain', 'ارسال نشده');
        statusText('address').should('contain', 'ارسال نشده');

        // Personal documents through the real portal form.
        fillPersonal();
        cy.get('[data-testid="portal-verification-personal-submit"]').click({ force: true });
        cy.get('[data-testid="portal-verification-notice"]', { timeout: 60000 }).should('be.visible');
        statusText('personal', 60000).should('contain', 'ارسال شده');
        verificationSummary().then((body) => {
            expect(body.personal.status, 'personal submitted and persisted').to.eq('submitted');
            expect(body.personal.files.length, 'personal file stored').to.eq(1);
        });
        cy.get('[data-testid="portal-verification-personal-file-0"]').should('exist');

        // Authorized own-file download through the authenticated route.
        cy.get('[data-testid="portal-verification-personal-file-0"]').invoke('attr', 'href').then((href) => {
            expect(href, 'download URL present').to.be.a('string').and.not.eq('');
            cy.request({ url: href }).then((response) => {
                expect(response.status, 'own document download succeeds').to.eq(200);
                expect(String(response.headers['content-type'] || '')).to.contain('image/png');
            });
        });

        // Address documents through the real portal form.
        fillAddress();
        cy.get('[data-testid="portal-verification-address-submit"]').click({ force: true });
        statusText('address', 60000).should('contain', 'ارسال شده');
        verificationSummary().then((body) => {
            expect(body.address.status, 'address submitted and persisted').to.eq('submitted');
            expect(body.address.files.length, 'address file stored').to.eq(1);
        });

        // Invalid file type is refused server-side; the status stays submitted.
        // No cy.intercept is used on upload routes: interception buffers the
        // multipart body as UTF-8 and corrupts binary files in this runner.
        cy.get('[data-testid="portal-verification-address-file-input"]').selectFile('cypress/fixtures/sample-document.txt', { force: true });
        cy.get('[data-testid="portal-verification-address-submit"]').click({ force: true });
        cy.get('[data-testid="portal-verification-error"]', { timeout: 60000 }).should('be.visible');
        statusText('address').should('contain', 'ارسال شده');
        verificationSummary().then((body) => {
            expect(body.address.status, 'rejected upload did not change the submitted record').to.eq('submitted');
            expect(body.address.files.length, 'rejected upload did not replace the stored file').to.eq(1);
        });

        // Server-side authorization from the same session: manipulated target id refused,
        // missing file refused, unknown file index refused.
        cy.window().then((win) => {
            const form = new FormData();
            form.append('kind', 'address');
            form.append('user_id', '213');
            const nonce = String((win.smaPortalApp && win.smaPortalApp.wpRestNonce) || '');
            return win.fetch('/wp-json/sma-commercial/v1/portal/verification', {
                method: 'POST',
                credentials: 'same-origin',
                headers: { Accept: 'application/json', 'X-WP-Nonce': nonce },
                body: form,
            }).then(async (res) => ({ status: res.status, body: await res.json().catch(() => null) }));
        }).then(({ status, body }) => {
            expect(status, 'manipulated target id refused').to.eq(400);
            expect(body && body.code, 'manipulated target id refused with scope code').to.eq('sma_portal_verification_scope');
        });
        cy.window().then((win) => portalFetch(win, '/wp-json/sma-commercial/v1/portal/verification/file?kind=personal&index=99')).then(({ status }) => {
            expect(status, 'unknown file index refused').to.eq(404);
        });

        // Site Administrator approves the personal document and rejects the address document.
        logOut();
        cy.session('admin', () => cy.wpAdminLogin());
        cy.visitAdminApp('#/verifications');
        cy.intercept('POST', '**/wp-admin/admin-ajax.php').as('decision');
        cy.contains('[role="row"]', 'SMA E2E Docs Rep', { timeout: 150000 }).should('be.visible');
        cy.contains('[role="row"]', 'SMA E2E Docs Rep').contains('button', 'تأیید').click();
        cy.get('[role="dialog"]', { timeout: 60000 }).should('be.visible').contains('button', 'تأیید').click();
        cy.wait('@decision', { timeout: 90000 }).then((interception) => {
            expect(interception.response.statusCode, 'approve gate accepted').to.be.at.most(399);
        });

        // Switch the document kind to Address and reject.
        cy.contains('[role="combobox"]', 'مدارک شخصی', { timeout: 60000 }).click({ force: true });
        cy.get('li[data-value="address"]', { timeout: 10000 }).click({ force: true });
        cy.contains('[role="row"]', 'SMA E2E Docs Rep', { timeout: 30000 }).should('be.visible');
        cy.contains('[role="row"]', 'SMA E2E Docs Rep').contains('button', 'حذف').click();
        cy.get('[role="dialog"]', { timeout: 60000 }).should('be.visible').contains('button', 'تأیید').click();
        cy.wait('@decision', { timeout: 90000 }).then((interception) => {
            expect(interception.response.statusCode, 'reject gate accepted').to.be.at.most(399);
        });

        // The Representative sees the decisions and can submit the rejected document again.
        logOut();
        cy.session(['docs-rep-review', FIXTURE_PASSWORD], () => {
            cy.request({
                method: 'POST',
                url: '/wp-login.php',
                form: true,
                body: {
                    log: DOCS_USER,
                    pwd: FIXTURE_PASSWORD,
                    rememberme: 'forever',
                    'wp-submit': 'Log In',
                    redirect_to: '/my-account/',
                    testcookie: '1',
                },
                followRedirect: true,
            });
        });
        cy.visit('/my-account/synergy-portal/');
        openVerification();
        statusText('personal').should('contain', 'تأیید شده');
        statusText('address').should('contain', 'رد شده');

        fillAddress();
        cy.get('[data-testid="portal-verification-address-submit"]').click({ force: true });
        statusText('address', 60000).should('contain', 'ارسال شده');
        verificationSummary().then((body) => {
            expect(body.address.status, 'resubmission persisted').to.eq('submitted');
            expect(body.address.files.length, 'resubmitted file stored').to.eq(1);
        });
    });

    itE2e('other roles and other representatives cannot read, submit or download these documents', () => {
        // Prepare one submitted personal document as the owner.
        logOut();
        loginAs(DOCS_USER);
        cy.visit('/my-account/synergy-portal/');
        openVerification();
        fillPersonal();
        cy.get('[data-testid="portal-verification-personal-submit"]').click({ force: true });
        statusText('personal', 60000).should('contain', 'ارسال شده');

        // Another Representative sees only their own (empty) record and cannot download the owner's file.
        logOut();
        loginAs('sma_e2e_mapped_rep');
        cy.visit('/my-account/synergy-portal/');
        cy.window().then((win) => portalFetch(win, '/wp-json/sma-commercial/v1/portal/verification')).then(({ status, body }) => {
            expect(status).to.eq(200);
            expect(body.personal && body.personal.status, 'other representative has no submitted personal docs').to.not.eq('submitted');
            expect(body.personal.files.length, 'other representative sees no files from the owner').to.eq(0);
        });
        cy.window().then((win) => portalFetch(win, '/wp-json/sma-commercial/v1/portal/verification/file?kind=personal&index=0')).then(({ status }) => {
            expect(status, 'other representative cannot download the owner file').to.eq(404);
        });
        cy.window().then((win) => {
            const form = new FormData();
            form.append('kind', 'personal');
            form.append('firstname', 'Other');
            form.append('lastname', 'Rep');
            form.append('user_id', '235');
            const nonce = String((win.smaPortalApp && win.smaPortalApp.wpRestNonce) || '');
            return win.fetch('/wp-json/sma-commercial/v1/portal/verification', {
                method: 'POST',
                credentials: 'same-origin',
                headers: { Accept: 'application/json', 'X-WP-Nonce': nonce },
                body: form,
            }).then(async (res) => ({ status: res.status, body: await res.json().catch(() => null) }));
        }).then(({ status, body }) => {
            expect(status, 'cross-representative submission with target id refused').to.eq(400);
            expect(body && body.code, 'manipulated target id refused with scope code').to.eq('sma_portal_verification_scope');
        });

        // A Marketer is refused both the read and the write.
        logOut();
        loginAs('sma_e2e_marketer');
        cy.visit('/my-account/synergy-portal/');
        cy.get('[data-testid="portal-shell"]', { timeout: 40000 }).should('exist');
        cy.window().then((win) => portalFetch(win, '/wp-json/sma-commercial/v1/portal/verification')).then(({ status }) => {
            expect(status, 'Marketer refused verification read').to.eq(403);
        });
        cy.window().then((win) => {
            const form = new FormData();
            form.append('kind', 'personal');
            const nonce = String((win.smaPortalApp && win.smaPortalApp.wpRestNonce) || '');
            return win.fetch('/wp-json/sma-commercial/v1/portal/verification', {
                method: 'POST',
                credentials: 'same-origin',
                headers: { Accept: 'application/json', 'X-WP-Nonce': nonce },
                body: form,
            }).then(async (res) => ({ status: res.status }));
        }).then(({ status }) => {
            expect(status, 'Marketer refused verification write').to.eq(403);
        });

        // The Site Administrator is not a portal actor: the portal verification route is refused.
        logOut();
        cy.session('admin', () => cy.wpAdminLogin());
        cy.request('/wp-admin/admin-ajax.php?action=rest-nonce').then((nonceResponse) =>
            cy.request({
                url: '/wp-json/sma-commercial/v1/portal/verification',
                headers: { 'X-WP-Nonce': String(nonceResponse.body || '').trim() },
                failOnStatusCode: false,
            })
        ).then((response) => {
            expect(response.status, 'administrator refused the portal verification route').to.eq(403);
        });

        // A guest is refused both read and write (401).
        logOut();
        cy.request({
            url: '/wp-json/sma-commercial/v1/portal/verification',
            failOnStatusCode: false,
        }).then((response) => {
            expect(response.status, 'guest read refused').to.eq(401);
        });
        cy.request({
            method: 'POST',
            url: '/wp-json/sma-commercial/v1/portal/verification',
            body: { kind: 'personal' },
            failOnStatusCode: false,
        }).then((response) => {
            expect(response.status, 'guest write refused').to.eq(401);
        });
    });
});
