/**
 * MUI theme + RTL tokens for the administration application.
 * Light theme canonical; dark scaffold present but not enabled until
 * consistently verified (documented decision, phase-2-architecture §3).
 */

import { createTheme, responsiveFontSizes } from '@mui/material/styles';
import { amber, blue, green, grey, indigo, red } from '@mui/material/colors';

/* Brand scale (mirrors tailwind.config.js `brand`) */
export const BRAND = {
    50: '#eef8f6',
    100: '#d5eeea',
    200: '#aaded7',
    300: '#7ecbc3',
    400: '#54b8ac',
    500: '#33a195',
    600: '#25867c',
    700: '#1e6b64',
    800: '#1b5550',
    900: '#16353f',
};

export const NEUTRAL = {
    50: '#f8fafc',
    100: '#f1f5f9',
    200: '#e2e8f0',
    300: '#cbd5e1',
    400: '#94a3b8',
    500: '#64748b',
    600: '#475569',
    700: '#334155',
};

const fontStack = ['Vazirmatn', 'IRANSans', 'Segoe UI', 'Tahoma', 'sans-serif'];

export function createAppTheme(direction = 'rtl', mode = 'light') {
    const isDark = mode === 'dark';
    const theme = createTheme({
        direction,
        palette: {
            mode,
            primary: { main: BRAND[600], contrastText: '#ffffff' },
            secondary: { main: indigo[600] },
            success: { main: green[600] },
            warning: { main: amber[600] },
            error: { main: red[600] },
            info: { main: blue[600] },
            background: {
                default: isDark ? grey[900] : NEUTRAL[50],
                paper: isDark ? grey[800] : '#ffffff',
            },
            text: {
                primary: isDark ? '#ffffff' : NEUTRAL[700],
            },
        },
        shape: { borderRadius: 10 },
        typography: {
            fontFamily: fontStack,
            button: { textTransform: 'none', fontWeight: 600 },
            h4: { fontWeight: 700 },
            h5: { fontWeight: 700 },
            h6: { fontWeight: 600 },
            subtitle2: { fontWeight: 600 },
        },
        components: {
            MuiPaper: { defaultProps: { elevation: 0 } },
            MuiCard: { styleOverrides: { root: { border: '1px solid ' + NEUTRAL[200] } } },
            MuiTableCell: { styleOverrides: { root: { fontSize: '0.875rem' } } },
            MuiButton: {
                styleOverrides: { root: { borderRadius: 8, boxShadow: 'none' } },
                defaultProps: { disableElevation: true },
            },
            MuiTextField: { defaultProps: { size: 'small' } },
            MuiFormControl: { defaultProps: { size: 'small' } },
            MuiChip: { styleOverrides: { root: { borderRadius: 6, fontWeight: 600 } } },
            MuiTooltip: { styleOverrides: { arrow: { color: 'inherit' } } },
        },
    });
    return responsiveFontSizes(theme);
}
