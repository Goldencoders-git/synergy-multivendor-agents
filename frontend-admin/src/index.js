/**
 * Application entry point.
 *
 * Boot order: runtime config (server-injected) → i18n → RTK store → theme
 * (direction from the WordPress locale) → router → notifications. No
 * credential is ever embedded in the bundle: everything real arrives via
 * window.smaAdminApp.
 */

import React from 'react';
import { createRoot } from 'react-dom/client';
import { Provider } from 'react-redux';
import { RouterProvider } from 'react-router-dom';
import { ThemeProvider, CssBaseline } from '@mui/material';
import { SnackbarProvider } from 'notistack';

import '@fontsource/vazirmatn/400.css';
import '@fontsource/vazirmatn/500.css';
import '@fontsource/vazirmatn/600.css';
import '@fontsource/vazirmatn/700.css';
import './styles/index.scss';

import { initI18n, detectDirection, detectLanguage } from '@i18n';
import { getRuntimeConfig } from '@utils/config';
import { appConfig } from '@utils/config-runtime';
import { setFormatLocale } from '@utils/format';
import { createStore } from '@app/store';
import { createAppTheme } from '@app/theme';
import { createAppRouter } from '@app/router';
import { PrincipalProvider } from '@app/PrincipalContext';

/**
 * Both hosts mount the same application: the product entry
 * (page=synergy-systems) and the technical app page (page=sma-admin).
 *
 * @returns {HTMLElement|null}
 */
function findMountNode() {
    return document.getElementById('sma-admin-root');
}

function boot() {
    const node = findMountNode();
    if (!node) {
        return; // not on an administration host page; elsewhere: no-op
    }

    const config = appConfig.set(getRuntimeConfig());

    // Lazy route chunks resolve against the WordPress-served build URL —
    // injected at runtime, never hard-coded (works from any plugin dir).
    if (config.assetBaseUrl) {
        // Webpack runtime asset base (lazy chunks + fonts), injected from
        // the WordPress localization layer.
        // eslint-disable-next-line no-global-assign
        __webpack_public_path__ = config.assetBaseUrl;
    }

    const language = detectLanguage(config);
    const direction = detectDirection(config);
    initI18n(config);
    setFormatLocale(language);

    // The document direction/lang follow the same single source as the
    // theme; no component sets its own `dir` any more.
    document.documentElement.setAttribute('dir', direction);
    document.documentElement.setAttribute('lang', language === 'fa' ? 'fa-IR' : 'en-US');

    const store = createStore();
    const router = createAppRouter();
    const theme = createAppTheme(direction, 'light');

    createRoot(node).render(
        <React.StrictMode>
            <Provider store={store}>
                <ThemeProvider theme={theme}>
                    <CssBaseline />
                    <SnackbarProvider
                        maxSnack={3}
                        anchorOrigin={{
                            vertical: 'bottom',
                            horizontal: direction === 'rtl' ? 'left' : 'right',
                        }}
                    >
                        <PrincipalProvider>
                            <RouterProvider router={router} />
                        </PrincipalProvider>
                    </SnackbarProvider>
                </ThemeProvider>
            </Provider>
        </React.StrictMode>
    );
}

export default boot;

if (typeof window !== 'undefined') {
    if (document.readyState === 'loading') {
        window.addEventListener('DOMContentLoaded', boot);
    } else {
        boot();
    }
}
