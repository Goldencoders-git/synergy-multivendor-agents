/**
 * Products — server-paged catalogue. Mutations go through the Phase 1
 * restored contracts synergu/v1/updateproduct (price/sale_price/is_in_stock)
 * and /updateproductbybot (bot flag) — the app never invents product writes.
 */

import React, { useMemo, useState } from 'react';
import { useTranslation } from 'react-i18next';
import Box from '@mui/material/Box';
import Typography from '@mui/material/Typography';
import TextField from '@mui/material/TextField';
import Button from '@mui/material/Button';
import Grid from '@mui/material/Grid';
import Switch from '@mui/material/Switch';
import FormControlLabel from '@mui/material/FormControlLabel';
import EditIcon from '@mui/icons-material/Edit';
import SmartToyIcon from '@mui/icons-material/SmartToy';
import { useSnackbar } from 'notistack';
import { useListProductsQuery, useUpdateProductMutation, useUpdateProductByBotMutation } from '@api/rtk/smaAdminApi';
import { PageHeader } from '@components/PageHeader';
import { DataTable } from '@components/DataTable';
import { ConfirmDialog } from '@components/ConfirmDialog';
import { Money } from '@components/Atom';
import { isEnabledFlag } from '@utils/flags';

export function ProductsPage() {
    const { t } = useTranslation();
    const { enqueueSnackbar } = useSnackbar();
    const [page, setPage] = useState(0);
    const [pageSize, setPageSize] = useState(10);
    const [search, setSearch] = useState('');
    const [draft, setDraft] = useState(null);

    const query = useListProductsQuery({
        page: page + 1,
        per_page: pageSize,
        ...(search ? { search } : {}),
    });

    const [updateProduct, { isLoading: savingProduct }] = useUpdateProductMutation();
    const [updateProductByBot, { isLoading: savingBot }] = useUpdateProductByBotMutation();

    const columns = useMemo(
        () => [
            { field: 'id', headerName: t('app.products.id'), width: 90 },
            {
                field: 'name',
                headerName: t('app.products.name'),
                flex: 2,
                minWidth: 200,
                renderCell: (params) => (
                    <Typography variant="body2" sx={{ fontWeight: 600 }}>
                        {params.row.name}
                    </Typography>
                ),
            },
            { field: 'type', headerName: t('app.products.type'), width: 110 },
            {
                field: 'price',
                headerName: t('app.products.price'),
                width: 150,
                renderCell: (params) => <Money value={params.row.price} />,
            },
            {
                field: 'sale_price',
                headerName: t('app.products.salePrice'),
                width: 150,
                renderCell: (params) => (
                    <Typography variant="body2" color={params.row.sale_price > 0 ? 'secondary' : 'text.disabled'}>
                        <Money value={params.row.sale_price} />
                    </Typography>
                ),
            },
            {
                field: 'stock',
                headerName: t('app.products.stock'),
                width: 130,
                renderCell: (params) => (
                    <Typography variant="body2" color={params.row.in_stock ? 'success.main' : 'text.disabled'}>
                        {params.row.in_stock ? t('app.products.inStock') : t('app.products.outOfStock')}
                    </Typography>
                ),
            },
            {
                field: 'bot',
                headerName: t('app.products.botFlag'),
                width: 130,
                renderCell: (params) => (
                    <FormControlLabel
                        /* D-4 fix (phase-3.1): the contract carries the STRINGS
                         * '1'/'0' — Boolean('0') was true, rendering OFF flags
                         * as ON. isEnabledFlag keeps '0'/0 OFF, '1'/1 ON. */
                        control={<Switch size="small" checked={isEnabledFlag(params.row.update_by_bot)} />}
                        onChange={async (event) => {
                            try {
                                await updateProductByBot({
                                    id: params.row.id,
                                    enable: Boolean(event.target.checked),
                                }).unwrap();
                                enqueueSnackbar(t('app.common.savedSuccessfully'), { variant: 'success' });
                            } catch (error) {
                                enqueueSnackbar(error?.message || t('app.common.error'), { variant: 'error' });
                            }
                        }}
                        label={<SmartToyIcon fontSize="small" />}
                    />
                ),
            },
            {
                field: 'actions',
                headerName: t('app.common.actions'),
                sortable: false,
                width: 130,
                renderCell: (params) => (
                    <Button
                        size="small"
                        variant="outlined"
                        startIcon={<EditIcon />}
                        onClick={() =>
                            setDraft({
                                id: params.row.id,
                                name: params.row.name,
                                price: params.row.price,
                                sale_price: params.row.sale_price,
                                in_stock: params.row.in_stock,
                                clearSale: false,
                            })
                        }
                    >
                        {t('app.common.edit')}
                    </Button>
                ),
            },
        ],
        [t]
    );

    return (
        <Box>
            <PageHeader
                title={t('app.products.title')}
                subtitle={t('app.products.subtitle')}
                actions={
                    <TextField
                        size="small"
                        label={t('app.common.search')}
                        value={search}
                        onChange={(event) => {
                            setSearch(event.target.value);
                            setPage(0);
                        }}
                        sx={{ minWidth: 220 }}
                    />
                }
            />

            <DataTable
                rows={(query.data?.items ?? []).map((row) => ({
                    ...row,
                    in_stock: String(row.stock_status) === 'instock',
                }))}
                columns={columns}
                page={page}
                pageSize={pageSize}
                total={query.data?.total ?? 0}
                loading={query.isFetching}
                error={query.error ? { status: query.error.status, message: query.error.message } : null}
                onRetry={query.refetch}
                onPageChange={setPage}
                onPageSizeChange={(next) => {
                    setPageSize(next);
                    setPage(0);
                }}
                height={620}
            />

            <ConfirmDialog
                open={Boolean(draft)}
                title={t('app.products.confirmUpdate')}
                message={draft ? draft.name + ' — ' + t('app.products.updatePrompt') : ''}
                busy={savingProduct}
                onClose={() => setDraft(null)}
                onConfirm={async () => {
                    const current = draft;
                    setDraft(null);
                    try {
                        await updateProduct({
                            id: current.id,
                            price: current.price,
                            salePrice: current.clearSale ? '' : String(current.sale_price || ''),
                            inStock: Boolean(current.in_stock),
                        }).unwrap();
                        enqueueSnackbar(t('app.common.savedSuccessfully'), { variant: 'success' });
                    } catch (error) {
                        enqueueSnackbar(error?.message || t('app.common.error'), { variant: 'error' });
                    }
                }}
            >
                {draft ? (
                    <Grid container spacing={2} sx={{ mt: 1, display: 'flex', flexDirection: 'column' }}>
                        <Grid item>
                            <TextField
                                fullWidth
                                size="small"
                                type="number"
                                label={t('app.products.price')}
                                value={draft.price}
                                onChange={(event) => setDraft({ ...draft, price: event.target.value })}
                            />
                        </Grid>
                        <Grid item>
                            <TextField
                                fullWidth
                                size="small"
                                type="number"
                                label={t('app.products.salePrice')}
                                disabled={draft.clearSale}
                                value={draft.sale_price}
                                onChange={(event) => setDraft({ ...draft, sale_price: event.target.value })}
                            />
                            <Button
                                size="small"
                                onClick={() => setDraft({ ...draft, clearSale: !draft.clearSale, sale_price: draft.clearSale ? 0 : '' })}
                            >
                                {draft.clearSale ? t('app.products.cancel') : t('app.products.clearSale')}
                            </Button>
                        </Grid>
                        <Grid item>
                            <FormControlLabel
                                control={
                                    <Switch
                                        checked={Boolean(draft.in_stock)}
                                        onChange={(event) => setDraft({ ...draft, in_stock: event.target.checked })}
                                    />
                                }
                                label={draft.in_stock ? t('app.products.inStock') : t('app.products.outOfStock')}
                            />
                        </Grid>
                    </Grid>
                ) : null}
            </ConfirmDialog>
        </Box>
    );
}

export default ProductsPage;
