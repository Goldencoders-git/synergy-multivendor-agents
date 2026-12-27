/**
 * Synergy portal entry point (Phase 8.2).
 *
 * Mounts the React shell into the My Account mount node rendered by
 * SMA\Portal\AgentPortal (id="sma-portal-root"). The bundle never performs
 * authorization: the runtime config (window.smaPortalApp) only carries the
 * REST base and nonce, and the server scopes every response to the current
 * identity and Principal.
 */

import React from 'react';
import { createRoot } from 'react-dom/client';

import '@fontsource/vazirmatn/400.css';
import '@fontsource/vazirmatn/500.css';
import '@fontsource/vazirmatn/700.css';
import './styles/index.scss';

import { initI18n } from './i18n';
import { getPortalConfig } from './config';
import { getClientConfig } from './client/config';
import { PortalApp } from './app/PortalApp';
import { ClientPortalApp } from './client/ClientPortalApp';

function mount(node, config, App) {
    createRoot(node).render(
        <React.StrictMode>
            <App config={config} />
        </React.StrictMode>
    );
}

function boot() {
    const portalNode = document.getElementById('sma-portal-root');
    const clientNode = document.getElementById('sma-client-root');

    if (portalNode) {
        const config = getPortalConfig();
        initI18n(config);
        mount(portalNode, config, PortalApp);
        return;
    }

    if (clientNode) {
        // Phase 8.4: client surface of the same bundle.
        const config = getClientConfig();
        initI18n(config);
        mount(clientNode, config, ClientPortalApp);
    }
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', boot);
} else {
    boot();
}
