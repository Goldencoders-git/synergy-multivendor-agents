/**
 * Customers — administrator customer management (gap-closure mission).
 *
 * Uses the manage_options-gated AdminUserApi routes: list, create and edit
 * customer accounts. No password is set or shown here; the server generates
 * or resets credentials through the WordPress flow.
 */

import React, { useEffect, useMemo, useState } from 'react';
import { useTranslation } from 'react-i18next';
import { useSnackbar } from 'notistack';
import Box from '@mui/material/Box';
import Button from '@mui/material/Button';
import TextField from '@mui/material/TextField';
import MenuItem from '@mui/material/MenuItem';
import Dialog from '@mui/material/Dialog';
import DialogTitle from '@mui/material/DialogTitle';
import DialogContent from '@mui/material/DialogContent';
import DialogActions from '@mui/material/DialogActions';
import {
    useListCustomersQuery,
    useCreateCustomerMutation,
    useUpdateCustomerMutation,
} from '@api/rtk/smaAdminApi';
import { extractErrorMessage } from '@api/errorMessage';
import { PageHeader } from '@components/PageHeader';
import { DataTable } from '@components/DataTable';

const EMPTY = {
    user_login: '',
    user_email: '',
    display_name: '',
    first_name: '',
    last_name: '',
    phone: '',
    status: '',
};

export function Customers() {
    const { t } = useTranslation();
    const { enqueueSnackbar } = useSnackbar();
    const [search, setSearch] = useState('');
    const [debounced, setDebounced] = useState('');
    const [dialog, setDialog] = useState(null);
    const [values, setValues] = useState(EMPTY);

    useEffect(() => {
        const timer = setTimeout(() => setDebounced(search.trim()), 300);
        return () => clearTimeout(timer);
    }, [search]);

    const query = useListCustomersQuery(debounced ? { search: debounced } : {});
    const [createCustomer, createState] = useCreateCustomerMutation();
    const [updateCustomer, updateState] = useUpdateCustomerMutation();
    const rows = query.data?.items ?? [];
    const busy = createState.isLoading || updateState.isLoading;

    function openCreate() {
        setValues(EMPTY);
        setDialog({ mode: 'create' });
    }

    function openEdit(row) {
        setValues({
            user_login: row.user_login || '',
            user_email: row.email || '',
            display_name: row.display_name || '',
            first_name: '',
            last_name: '',
            phone: row.billing_phone || '',
            status: row.status || 'active',
        });
        setDialog({ mode: 'edit', row });
    }

    const columns = useMemo(
        () => [
            { field: 'id', headerName: t('app.common.id'), width: 80 },
            { field: 'display_name', headerName: t('app.customers.displayName'), flex: 1.2, minWidth: 160 },
            { field: 'user_login', headerName: t('app.customers.login'), flex: 1, minWidth: 140 },
            { field: 'email', headerName: t('app.customers.email'), flex: 1.2, minWidth: 180 },
            { field: 'billing_phone', headerName: t('app.customers.phone'), width: 140 },
            { field: 'status', headerName: t('app.customers.status'), width: 120 },
            {
                field: 'actions',
                headerName: t('app.common.actions'),
                sortable: false,
                width: 100,
                renderCell: (params) => (
                    <Button size="small" onClick={() => openEdit(params.row)} data-testid={'customer-edit-' + params.row.id}>
                        {t('app.customers.edit')}
                    </Button>
                ),
            },
        ],
        [t]
    );

    async function save() {
        try {
            if (dialog?.mode === 'create') {
                await createCustomer({
                    user_login: values.user_login,
                    user_email: values.user_email,
                    display_name: values.display_name,
                    first_name: values.first_name,
                    last_name: values.last_name,
                    phone: values.phone,
                }).unwrap();
                enqueueSnackbar(t('app.customers.createdOk'), { variant: 'success' });
            } else if (dialog?.mode === 'edit') {
                const payload = {
                    id: dialog.row.id,
                    display_name: values.display_name,
                    user_email: values.user_email,
                    first_name: values.first_name,
                    last_name: values.last_name,
                    phone: values.phone,
                    status: values.status === 'suspended' ? 'suspended' : 'active',
                };
                await updateCustomer(payload).unwrap();
                enqueueSnackbar(t('app.customers.updatedOk'), { variant: 'success' });
            }
            setDialog(null);
        } catch (error) {
            enqueueSnackbar(extractErrorMessage(error, t('app.common.error')), { variant: 'error' });
        }
    }

    const set = (key) => (event) => setValues((current) => ({ ...current, [key]: event.target.value }));

    return (
        <Box>
            <PageHeader
                title={t('app.customers.title')}
                subtitle={t('app.customers.subtitle')}
                actions={
                    <Box sx={{ display: 'flex', gap: 1 }}>
                        <TextField
                            size="small"
                            label={t('app.common.search')}
                            value={search}
                            onChange={(event) => setSearch(event.target.value)}
                            sx={{ minWidth: 200 }}
                        />
                        <Button variant="contained" onClick={openCreate} data-testid="customers-create">
                            {t('app.customers.create')}
                        </Button>
                    </Box>
                }
            />
            <DataTable
                rows={rows}
                columns={columns}
                page={0}
                pageSize={Math.max(1, rows.length)}
                total={query.data?.total ?? 0}
                loading={query.isFetching}
                error={query.error ? { status: query.error.status, message: query.error.message } : null}
                onRetry={query.refetch}
                height={620}
                emptyHint={t('app.customers.empty')}
            />
            <Dialog open={Boolean(dialog)} onClose={() => setDialog(null)} maxWidth="sm" fullWidth>
                <DialogTitle>
                    {dialog?.mode === 'create' ? t('app.customers.createTitle') : t('app.customers.editTitle')}
                </DialogTitle>
                <DialogContent dividers sx={{ display: 'grid', gap: 2 }}>
                    {dialog?.mode === 'create' ? (
                        <>
                            <TextField
                                label={t('app.customers.login')}
                                value={values.user_login}
                                onChange={set('user_login')}
                                inputProps={{ 'data-testid': 'customer-login' }}
                                required
                            />
                            <TextField
                                label={t('app.customers.email')}
                                value={values.user_email}
                                onChange={set('user_email')}
                                inputProps={{ 'data-testid': 'customer-email' }}
                                required
                            />
                        </>
                    ) : null}
                    <TextField
                        label={t('app.customers.displayName')}
                        value={values.display_name}
                        onChange={set('display_name')}
                        inputProps={{ 'data-testid': 'customer-display-name' }}
                    />
                    <TextField
                        label={t('app.customers.firstName')}
                        value={values.first_name}
                        onChange={set('first_name')}
                        inputProps={{ 'data-testid': 'customer-first-name' }}
                    />
                    <TextField
                        label={t('app.customers.lastName')}
                        value={values.last_name}
                        onChange={set('last_name')}
                        inputProps={{ 'data-testid': 'customer-last-name' }}
                    />
                    <TextField
                        label={t('app.customers.phone')}
                        value={values.phone}
                        onChange={set('phone')}
                        inputProps={{ 'data-testid': 'customer-phone' }}
                    />
                    {dialog?.mode === 'edit' ? (
                        <>
                            <TextField
                                label={t('app.customers.email')}
                                value={values.user_email}
                                onChange={set('user_email')}
                                inputProps={{ 'data-testid': 'customer-email' }}
                            />
                            <TextField select label={t('app.customers.status')} value={values.status} onChange={set('status')}>
                                <MenuItem value="active">{t('app.customers.statusActive')}</MenuItem>
                                <MenuItem value="suspended">{t('app.customers.statusSuspended')}</MenuItem>
                            </TextField>
                        </>
                    ) : null}
                </DialogContent>
                <DialogActions>
                    <Button onClick={() => setDialog(null)}>{t('app.common.cancel')}</Button>
                    <Button
                        variant="contained"
                        disabled={busy}
                        onClick={save}
                        data-testid="customer-save"
                    >
                        {t('app.common.save')}
                    </Button>
                </DialogActions>
            </Dialog>
        </Box>
    );
}

export default Customers;
