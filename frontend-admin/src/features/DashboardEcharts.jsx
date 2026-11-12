/**
 * Dashboard chart (echarts for React). RTL-tolerant canvas charts fed
 * exclusively with the server aggregates — no client-side recomputation.
 */

import React from 'react';
import { useTranslation } from 'react-i18next';
import ReactECharts from 'echarts-for-react';
import { WITHDRAW_STATUS } from '@utils/format';

const SERIES_LABEL_KEYS = [1, 2, 3, 4];

export function DashboardEcharts({ withdrawAmounts = {}, withdrawCounts = {} }) {
    const { t, i18n } = useTranslation();

    const data = SERIES_LABEL_KEYS.map((key) => ({
        key,
        label: t(WITHDRAW_STATUS[key].label),
        amount: Number(withdrawAmounts[key] ?? 0),
        count: Number(withdrawCounts[key] ?? 0),
    }));

    const option = {
        grid: { top: 40, bottom: 30, right: 16, left: 16, containLabel: true },
        tooltip: {
            trigger: 'axis',
            axisPointer: { type: 'shadow' },
            valueFormatter: (value) => Number(value ?? 0).toLocaleString('fa-IR'),
        },
        xAxis: {
            type: 'category',
            data: data.map((entry) => entry.label),
            axisLabel: {
                fontFamily: 'Vazirmatn',
                color: i18n.language === 'fa' ? '#334155' : undefined,
            },
        },
        yAxis: {
            type: 'value',
            axisLabel: {
                fontFamily: 'Vazirmatn',
                formatter: (value) => Number(value).toLocaleString('fa-IR'),
            },
        },
        series: [
            {
                name: t('app.dashboard.withdrawAmounts'),
                type: 'bar',
                itemStyle: { color: '#33a195', borderRadius: [6, 6, 0, 0] },
                data: data.map((entry) => entry.amount),
            },
        ],
    };

    return <ReactECharts option={option} notMerge lazyUpdate style={{ height: 300, width: '100%' }} />;
}

export default DashboardEcharts;
