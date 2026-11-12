/**
 * Reports charts (echarts). Fed only by already-fetched dashboard/table data.
 */

import React from 'react';
import ReactECharts from 'echarts-for-react';

const PALETTE = ['#33a195', '#54b8ac', '#25867c', '#d97706'];

export function ReportsECharts({ type, data = [] }) {
    const option =
        type === 'pie'
            ? {
                  tooltip: {
                      trigger: 'item',
                      valueFormatter: (value) => Number(value ?? 0).toLocaleString('fa-IR'),
                  },
                  legend: { bottom: 0, textStyle: { fontFamily: 'Vazirmatn' } },
                  color: PALETTE,
                  series: [
                      {
                          type: 'pie',
                          radius: ['42%', '68%'],
                          itemStyle: { borderRadius: 6 },
                          label: { fontFamily: 'Vazirmatn' },
                          data: data
                              .filter((entry) => entry.count > 0)
                              .map((entry) => ({ name: entry.name, value: entry.value })),
                      },
                  ],
              }
            : {
                  grid: { top: 24, bottom: 30, right: 16, left: 16, containLabel: true },
                  tooltip: {
                      trigger: 'axis',
                      axisPointer: { type: 'shadow' },
                      valueFormatter: (value) => Number(value ?? 0).toLocaleString('fa-IR'),
                  },
                  xAxis: {
                      type: 'category',
                      data: data.map((entry) => entry.name),
                      axisLabel: { fontFamily: 'Vazirmatn', rotate: 20, fontSize: 10 },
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
                          type: 'bar',
                          itemStyle: { color: '#33a195', borderRadius: [6, 6, 0, 0] },
                          data: data.map((entry) => entry.value),
                      },
                  ],
              };

    return <ReactECharts option={option} notMerge lazyUpdate style={{ height: 320, width: '100%' }} />;
}

export default ReportsECharts;
