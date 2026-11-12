/**
 * Commission orders — per-representative completed orders with the
 * PHP-computed commission (get_customer_order_commission is the authority;
 * the client only renders).
 */

import React, { useMemo, useState } from 'react';
import { useTranslation } from 'react-i18next';
import { useSearchParams } from 'react-router-dom';
import Box from '@mui/material/Box';
import Card from '@mui/material/Card';
import CardContent from '@mui/material/CardContent';
import MenuItem from '@mui/material/MenuItem';
import TextField from '@mui/material/TextField';
import Typography from '@mui/material/Typography';
import { useListCommissionOrdersQuery, useListRepresentativesQuery } from '@api/rtk/smaAdminApi';
import { PageHeader } from '@components/PageHeader';
import { DataTable } from '@components/DataTable';
import { Money, JalaliDate } from '@components/Atom';
import { formatNumber } from '@utils/format';

export function CommissionOrders() {
    const { t } = useTranslation();
    const [searchParams, setSearchParams] = useSearchParams();
    const preselected = Number(searchParams.get('user_id') || 0);
    const [userId, setUserId] = useState(preselected);
    const [page, setPage] = useState(0);
    const [pageSize, setPageSize] = useState(10);

    const repsQuery = useListRepresentativesQuery({ page: 1, per_page: 100 });
    const ordersQuery = useListCommissionOrdersQuery(
        { user_id: userId, page: page + 1, per_page: pageSize },
        { skip: !userId }
    );

    const columns = useMemo(
        () => [
            { field: 'order_id', headerName: t('app.commissions.orderId'), width: 120 },
            {
                field: 'date',
                headerName: t('app.commissions.orderDate'),
                width: 190,
                renderCell: (params) => <JalaliDate date={params.row.date} />,
            },
            {
                field: 'total',
                headerName: t('app.commissions.orderTotal'),
                width: 150,
                renderCell: (params) => <Money value={params.row.total} />,
            },
            {
                field: 'commission',
                headerName: t('app.commissions.commission'),
                width: 150,
                renderCell: (params) => <Money value={params.row.commission} />,
            },
            {
                field: 'items',
                headerName: t('app.commissions.items'),
                flex: 1,
                minWidth: 200,
                sortable: false,
                renderCell: (params) => (
                    <Typography variant="caption" color="text.secondary">
                        {(params.row.items || [])
                            .map((item) => item.name + ' ×' + formatNumber(item.quantity, { persianDigits: false }))
                            .join('، ')}
                    </Typography>
                ),
            },
        ],
        [t]
    );

    return (
        <Box>
            <PageHeader
                title={t('app.commissions.title')}
                subtitle={t('app.commissions.subtitle')}
                actions={
                    <TextField
                        select
                        size="small"
                        label={t('app.commissions.selectRep')}
                        value={userId}
                        onChange={(event) => {
                            setUserId(Number(event.target.value));
                            setSearchParams(event.target.value ? { user_id: event.target.value } : {});
                            setPage(0);
                        }}
                        sx={{ minWidth: 230 }}
                    >
                        <MenuItem value={0}>—</MenuItem>
                        {(repsQuery.data?.items ?? []).map((row) => (
                            <MenuItem key={row.id} value={row.id}>
                                {row.display_name || row.user_login}
                            </MenuItem>
                        ))}
                    </TextField>
                }
            />

            <Card variant="outlined">
                <CardContent>
                    <DataTable
                        rows={ordersQuery.data?.items ?? []}
                        columns={columns}
                        /* D-6 fix (phase-3.1): the commission contract keys
                         * rows by order_id (no `id` field) — the default
                         * getRowId=row.id resolved undefined and MUI X v8
                         * crashed the whole screen. The order identifier IS
                         * the stable row identity; nothing is generated. */
                        getRowId={(row) => row.order_id}
                        page={page}
                        pageSize={pageSize}
                        total={(ordersQuery.data?.items ?? []).length}
                        loading={ordersQuery.isFetching}
                        error={ordersQuery.error ? { status: ordersQuery.error.status, message: ordersQuery.error.message } : null}
                        onRetry={ordersQuery.refetch}
                        onPageChange={setPage}
                        onPageSizeChange={(next) => {
                            setPageSize(next);
                            setPage(0);
                        }}
                        height={560}
                    />
                </CardContent>
            </Card>
        </Box>
    );
}

export default CommissionOrders;
