/**
 * Cypress E2E support file.
 *
 * E2E tests target a dedicated test WordPress instance.
 * Without SMA_E2E_BASE_URL every E2E test self-skips.
 */

/* Assert the target is explicitly configured. */
if (!Cypress.config('baseUrl')) {
    Cypress.log({
        name: 'E2E gate',
        message: 'SMA_E2E_BASE_URL not set — every E2E test will self-skip',
    });
}

/**
 * Programmatic WP admin login.
 *
 * Credentials are retrieved securely through cy.env().
 */
Cypress.Commands.add('wpAdminLogin', () => {
    return cy.env(['smaE2eUser', 'smaE2ePassword']).then(
        ({ smaE2eUser: user, smaE2ePassword: password }) => {
            if (!user || !password) {
                throw new Error(
                    'Cypress E2E login fixture prerequisites missing: set SMA_E2E_USER and SMA_E2E_PASSWORD ' +
                    '(dedicated test instance credentials only).'
                );
            }

            return cy.request({
                method: 'POST',
                url: '/wp-login.php',
                form: true,
                body: {
                    log: user,
                    pwd: password,
                    rememberme: 'forever',
                    'wp-submit': 'Log In',
                    redirect_to: '/wp-admin/',
                    testcookie: '1',
                },
                followRedirect: true,
            });
        }
    );
});

/** Opens the plugin admin page. */
Cypress.Commands.add('visitAdminApp', (section = '') => {
    const slug = Cypress.expose('smaE2eAdminSlug') || 'sma-admin';
    const adminPath = Cypress.expose('smaE2eAdminPath') || '/wp-admin/';

    return cy.visit(`${adminPath}admin.php?page=${slug}${section}`);
});