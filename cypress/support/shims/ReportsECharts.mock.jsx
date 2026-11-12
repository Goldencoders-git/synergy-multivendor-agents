/**
 * TEST-ONLY module-boundary shim — the Cypress equivalent of the jest
 * `jest.mock('@features/ReportsECharts')` in reports.flow.int.test.jsx
 * and router-shell.int.test.jsx (see DashboardEcharts.mock.jsx for the
 * rationale). The last invocation's props are recorded on
 * window.__lastReportsChartProps.
 */

import React from 'react';

export default function ReportsEChartsMock(props) {
    /* the last chart invocation is exposed for payload assertions */
    window.__lastReportsChartProps = props;
    return <div data-testid="reports-chart" />;
}
