/**
 * Application entry point.
 *
 * Boot order: runtime config (server-injected) → i18n → RTK store → theme
 * (RTL-first) → router → notifications. No credential is ever embedded in
 * the bundle: everything real arrives via window.smaAdminApp.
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

import { initI18n } from '@i18n';
import { getRuntimeConfig } from '@utils/config';
import { appConfig } from '@utils/config-runtime';
import { createStore } from '@app/store';
import { createAppTheme } from '@app/theme';
import { createAppRouter } from '@app/router';
import { LanguageToggle } from '@components/LanguageToggle';

function boot() {
    const node = document.getElementById('sma-admin-root');
    if (!node) {
        return; // hosted only on the sma-admin admin page; elsewhere: no-op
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
    initI18n(config);

    const store = createStore();
    const router = createAppRouter();
    const theme = createAppTheme('rtl', 'light');

    createRoot(node).render(
        <React.StrictMode>
            <Provider store={store}>
                <ThemeProvider theme={theme}>
                    <CssBaseline />
                    <SnackbarProvider
                        maxSnack={3}
                        anchorOrigin={{ vertical: 'bottom', horizontal: 'left' }}
                    >
                        <RouterProvider router={router} />
                    </SnackbarProvider>
                </ThemeProvider>
            </Provider>
        </React.StrictMode>
    );
}

export { LanguageToggle };
// ^ re-exported for consumers (tests); the WP loader only needs the boot side-effect.
export default boot;

if (typeof window !== 'undefined') {
    if (document.readyState === 'loading') {
        window.addEventListener('DOMContentLoaded', boot);
    } else {
        boot();
    }
}
