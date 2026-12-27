/**
 * DataTable — thin, opinionated wrapper around MUI DataGrid enforcing the
 * server-side data rules: pagination comes from the API, never unbounded
 * client datasets, and loading/empty/error states are consistent.
 */

import React from 'react';
import { useTranslation } from 'react-i18next';
import { DataGrid } from '@mui/x-data-grid';
import { faIR as dataGridPersianLocale } from '@mui/x-data-grid/locales';
import Box from '@mui/material/Box';
import Typography from '@mui/material/Typography';
import { ErrorState, TableSkeleton } from './Atom';

/**
 * @param {Array}   rows        Current page rows (server response items).
 * @param {Array}   columns     DataGrid column definitions (no dataFields mutation).
 * @param {String}  [sortOrder='desc']
 * @param {String}  [sortField]
 * @param {Number}  page        Zero-based DataGrid page.
 * @param {Number}  pageSize
 * @param {Number}  total
 * @param {Boolean} [loading]
 * @param {Object}  [error]     Normalized RTK/query error ({status,message}).
 * @param {Function} onPageChange   (zeroBasedPage) => void
 * @param {Function} [onPageSizeChange]
 * @param {Function} [onSortModelChange]
 * @param {Number}  [height=560] px height (DataGrid needs a bounded region).
 */
/**
 * @param {Array}   rows        Current page rows (server response items).
 * @param {Array}   columns     DataGrid column definitions (no dataFields mutation).
 * @param {String}  [sortOrder='desc']
 * @param {String}  [sortField]
 * @param {Number}  page        Zero-based DataGrid page.
 * @param {Number}  pageSize
 * @param {Number}  total
 * @param {Boolean} [loading]
 * @param {Object}  [error]     Normalized RTK/query error ({status,message}).
 * @param {Function} onPageChange   (zeroBasedPage) => void
 * @param {Function} [onPageSizeChange]
 * @param {Function} [onSortModelChange]
 * @param {Number}  [height=560] px height (DataGrid needs a bounded region).
 */
export function DataTable(props) {
    const {
        rows = [],
        columns,
        page = 0,
        pageSize = 10,
        total = 0,
        loading = false,
        error = null,
        onPageChange,
        onPageSizeChange,
        onSortModelChange,
        height = 560,
        emptyHint,
        getRowId,
        initialSortModel = [],
    } = props;
    const { i18n } = useTranslation();
    const localeText = i18n.language === 'fa' ? dataGridPersianLocale.components.MuiDataGrid.defaultProps.localeText : undefined;
    const rtl = i18n.dir && i18n.dir() === 'rtl';

    return (
        <Box sx={{ width: '100%', height }}>
            {error ? (
                <ErrorState error={{ status: error.status, message: error.message }} onRetry={props.onRetry} />
            ) : loading ? (
                <TableSkeleton />
            ) : (
                <Box sx={{ display: 'flex', flexDirection: 'column', height: '100%' }}>
                    <Box sx={{ flexGrow: 1, minHeight: 0 }}>
                        <DataGrid
                            autoPageSize={false}
                            rows={rows}
                            getRowId={getRowId || ((row) => row.id)}
                            columns={columns}
                            loading={loading}
                            localeText={localeText}
                            disableColumnFilter
                            disableColumnSelector
                            disableDensitySelector
                            density="compact"
                            pagination
                            paginationMode="server"
                            sortingMode="server"
                            rowCount={total}
                            /* MUI X v8 pagination contract: one controlled model */
                            /* + a single change event (page/pageSize are not   */
                            /* separate props anymore, see phase-3.1 D-1 fix).  */
                            paginationModel={{ page, pageSize }}
                            pageSizeOptions={[10, 20, 50]}
                            /* Keep far columns rendered (MUI X v8 buffer is in
                             * pixels, default 80). The default virtualised the
                             * actions column of wide RTL tables out of the DOM
                             * (AUD-07). */
                            columnBufferPx={2000}
                            onPaginationModelChange={(model) => {
                                if (model.page !== page && typeof onPageChange === 'function') {
                                    onPageChange(model.page);
                                }
                                if (model.pageSize !== pageSize && typeof onPageSizeChange === 'function') {
                                    onPageSizeChange(model.pageSize);
                                }
                            }}
                            onSortModelChange={onSortModelChange}
                            initialState={{ sorting: { sortModel: initialSortModel } }}
                            sx={{
                                ...(rtl ? { direction: rtl ? 'rtl' : undefined } : undefined),
                                '& .MuiDataGrid-columnHeader': {
                                    fontWeight: 600,
                                    color: 'text.primary',
                                },
                            }}
                        />
                    </Box>
                    {/* The v8 default no-rows overlay keeps the faIR message; */
                    /* the contextual hint renders beneath the empty grid so */
                    /* both stay visible (was: dead noRowsOverlay prop).     */}
                    {!loading && rows.length === 0 && total === 0 && emptyHint ? (
                        <Typography variant="body2" color="text.disabled" sx={{ pt: 1, textAlign: 'center' }}>
                            {emptyHint}
                        </Typography>
                    ) : null}
                </Box>
            )}
        </Box>
    );
}
