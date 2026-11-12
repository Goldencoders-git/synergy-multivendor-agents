/**
 * TEST-ONLY module-boundary shim — the Cypress equivalent of the jest
 * `jest.mock('@features/DashboardEcharts')` in dashboard.flow.int.test.jsx
 * and router-shell.int.test.jsx.
 *
 * In a real browser canvas IS available, but the jest tests asserted the
 * chart's PROPS CONTRACT verbatim ("no client math" on the aggregates);
 * that contract is unobservable through a canvas rendering, so the same
 * module boundary is replaced the same way (webpack exact-path alias in
 * cypress.config.js — never a production-source change) and the last
 * invocation's props are recorded on window.__lastEchartsProps.
 */

import React from 'react';

export default function DashboardEchartsMock(props) {
    /* the mock re-renders with real props once the server data lands */
    window.__lastEchartsProps = props;
    return <div data-testid="dashboard-echarts-mock" />;
}
