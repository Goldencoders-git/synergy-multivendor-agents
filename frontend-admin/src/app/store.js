/**
 * Redux store (RTK Query + mutations layer).
 */

import { configureStore } from '@reduxjs/toolkit';
import { smaAdminApi } from '@api/rtk/smaAdminApi';

export function createStore() {
    return configureStore({
        reducer: {
            [smaAdminApi.reducerPath]: smaAdminApi.reducer,
        },
        middleware: (getDefaultMiddleware) =>
            getDefaultMiddleware({
                serializableCheck: false, // WP objects may leak through payloads
            }).concat(smaAdminApi.middleware),
    });
}
