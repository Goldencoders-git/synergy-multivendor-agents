/**
 * Application shell: sidebar navigation (RTL layout with logical spacing),
 * top header, breadcrumbs, notification surface, and the responsive
 * collapse behavior for narrower admin screens.
 */

import React from 'react';
import { Outlet, useLocation, Link as RouterLink } from 'react-router-dom';
import { useTranslation } from 'react-i18next';
import Box from '@mui/material/Box';
import Drawer from '@mui/material/Drawer';
import List from '@mui/material/List';
import ListItemButton from '@mui/material/ListItemButton';
import ListItemIcon from '@mui/material/ListItemIcon';
import ListItemText from '@mui/material/ListItemText';
import Divider from '@mui/material/Divider';
import Toolbar from '@mui/material/Toolbar';
import AppBar from '@mui/material/AppBar';
import Breadcrumbs from '@mui/material/Breadcrumbs';
import Typography from '@mui/material/Typography';
import Link from '@mui/material/Link';
import useMediaQuery from '@mui/material/useMediaQuery';
import IconButton from '@mui/material/IconButton';
import MenuIcon from '@mui/icons-material/Menu';
import DashboardRoundedIcon from '@mui/icons-material/DashboardRounded';
import GroupsRoundedIcon from '@mui/icons-material/GroupsRounded';
import FactCheckRoundedIcon from '@mui/icons-material/FactCheckRounded';
import AccountBalanceWalletRoundedIcon from '@mui/icons-material/AccountBalanceWalletRounded';
import PercentRoundedIcon from '@mui/icons-material/PercentRounded';
import Inventory2RoundedIcon from '@mui/icons-material/Inventory2Rounded';
import SummarizeRoundedIcon from '@mui/icons-material/SummarizeRounded';

const DRAWER_WIDTH = 268;

export const NAV_ITEMS = [
    { path: '/dashboard', translateKey: 'app.menu.dashboard', icon: DashboardRoundedIcon },
    { path: '/representatives', translateKey: 'app.menu.representatives', icon: GroupsRoundedIcon },
    { path: '/verifications', translateKey: 'app.menu.verifications', icon: FactCheckRoundedIcon },
    { path: '/withdraws', translateKey: 'app.menu.withdraws', icon: AccountBalanceWalletRoundedIcon },
    { path: '/commissions/orders', translateKey: 'app.menu.commissions', icon: PercentRoundedIcon },
    { path: '/commissions/settings', hiddenFromSidebar: true, translateKey: 'app.menu.commissionsSettings' },
    { path: '/products', translateKey: 'app.menu.products', icon: Inventory2RoundedIcon },
    { path: '/reports', translateKey: 'app.menu.reports', icon: SummarizeRoundedIcon },
];

export function AppShell({ legacyLinks = {} }) {
    const { t } = useTranslation();
    const location = useLocation();
    const isNarrow = useMediaQuery('(max-width: 960px)');
    const [drawerOpen, setDrawerOpen] = React.useState(false);

    React.useEffect(() => {
        setDrawerOpen(false);
    }, [location.pathname]);

    const renderItem = (item) => {
        const Icon = item.icon;
        const selected = location.pathname.startsWith(item.path);
        const node = (
            <ListItemButton
                selected={selected}
                component={RouterLink}
                to={item.path}
                aria-current={selected ? 'page' : undefined}
                sx={{
                    borderRadius: 1.5,
                    mb: 0.5,
                    mx: 1,
                    '&.Mui-selected': {
                        backgroundColor: 'primary.main',
                        color: 'primary.contrastText',
                        '& .MuiListItemIcon-root': { color: 'primary.contrastText' },
                        '&:hover': { backgroundColor: 'primary.main' },
                    },
                }}
            >
                <ListItemIcon sx={{ minWidth: 36 }}>
                    {Icon ? <Icon fontSize="small" /> : null}
                </ListItemIcon>
                <ListItemText primary={t(item.translateKey)} slotProps={{ primary: { variant: 'body2', fontWeight: 600 } }} />
            </ListItemButton>
        );
        return <React.Fragment key={item.path}>{node}</React.Fragment>;
    };

    const nav = (
        <Box role="navigation" aria-label={t('app.admin')} sx={{ pt: 1 }}>
            <Box sx={{ px: 2.5, py: 2 }}>
                <Typography variant="subtitle2" sx={{ fontWeight: 700, color: 'primary.main' }}>
                    {t('app.title')}
                </Typography>
                <Typography variant="caption" color="text.secondary">
                    {t('app.admin')}
                </Typography>
            </Box>
            <Divider />
            <List sx={{ py: 1 }}>
                {NAV_ITEMS.filter((item) => !item.hiddenFromSidebar).map(renderItem)}
            </List>
            <Divider />
            <Box sx={{ px: 2, py: 1.5 }}>
                {Object.entries(legacyLinks).map(([label, url]) => (
                    <Link
                        key={label}
                        href={url}
                        underline="none"
                        variant="body2"
                        sx={{ display: 'block', py: 0.5, color: 'text.secondary' }}
                    >
                        {label}
                    </Link>
                ))}
            </Box>
        </Box>
    );

    return (
        <Box sx={{ display: 'flex', minHeight: '100vh', bgcolor: 'background.default' }}>
            <AppBar
                position="fixed"
                color="inherit"
                elevation={0}
                sx={{
                    borderBottom: '1px solid',
                    borderColor: 'divider',
                    bgcolor: 'background.paper',
                    zIndex: (theme) => theme.zIndex.drawer + 1,
                }}
            >
                <Toolbar sx={{ display: 'flex', gap: 1 }}>
                    {isNarrow ? (
                        <IconButton edge="start" color="inherit" onClick={() => setDrawerOpen(true)} aria-label="menu">
                            <MenuIcon />
                        </IconButton>
                    ) : null}
                    <Breadcrumbs aria-label="breadcrumb" sx={{ maxWidth: '60%', overflow: 'hidden' }}>
                        <Link component={RouterLink} to="/dashboard" underline="hover" color="text.secondary" variant="body2">
                            {t('app.admin')}
                        </Link>
                        <Typography variant="body2" color="text.primary" noWrap>
                            {currentCrumbs(location.pathname, t)}
                        </Typography>
                    </Breadcrumbs>
                    <Box sx={{ flexGrow: 1 }} />
                    <Typography variant="caption" color="text.disabled">
                        {t('app.title')}
                    </Typography>
                </Toolbar>
            </AppBar>

            <Drawer
                variant={isNarrow ? 'temporary' : 'permanent'}
                open={isNarrow ? drawerOpen : true}
                onClose={() => setDrawerOpen(false)}
                anchor="right"
                sx={{
                    width: DRAWER_WIDTH,
                    flexShrink: 0,
                    '& .MuiDrawer-paper': { width: DRAWER_WIDTH, borderLeft: 'none' },
                }}
            >
                {nav}
            </Drawer>
            <Box sx={{ width: DRAWER_WIDTH, flexShrink: 0, display: { xs: 'none', md: 'block' } }} />

            <Box component="main" sx={{ flexGrow: 1, p: 3, mt: 9, minHeight: '100%' }}>
                <Outlet />
            </Box>
        </Box>
    );
}

function currentCrumbs(pathname, t) {
    const match = NAV_ITEMS.filter((item) => pathname.startsWith(item.path)).sort((a, b) => b.path.length - a.path.length)[0];
    return match ? t(match.translateKey) : t('app.menu.dashboard');
}
