/**
 * Application shell: grouped sidebar navigation, top header, breadcrumbs,
 * Principal switcher and the responsive drawer.
 *
 * Direction is read from the MUI theme (which is created from the
 * WordPress locale), never hard-coded: the drawer anchors to the start
 * side, so Persian is right-anchored and English is left-anchored.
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
import { useTheme } from '@mui/material/styles';
import IconButton from '@mui/material/IconButton';
import MenuIcon from '@mui/icons-material/Menu';
import DashboardRoundedIcon from '@mui/icons-material/DashboardRounded';
import GroupsRoundedIcon from '@mui/icons-material/GroupsRounded';
import FactCheckRoundedIcon from '@mui/icons-material/FactCheckRounded';
import AccountBalanceWalletRoundedIcon from '@mui/icons-material/AccountBalanceWalletRounded';
import PercentRoundedIcon from '@mui/icons-material/PercentRounded';
import Inventory2RoundedIcon from '@mui/icons-material/Inventory2Rounded';
import SummarizeRoundedIcon from '@mui/icons-material/SummarizeRounded';
import NotificationsRoundedIcon from '@mui/icons-material/NotificationsRounded';
import SettingsRoundedIcon from '@mui/icons-material/SettingsRounded';
import CampaignRoundedIcon from '@mui/icons-material/CampaignRounded';
import InsightsRoundedIcon from '@mui/icons-material/InsightsRounded';
import TuneRoundedIcon from '@mui/icons-material/TuneRounded';
import StorefrontRoundedIcon from '@mui/icons-material/StorefrontRounded';
import HubRoundedIcon from '@mui/icons-material/HubRounded';
import HandshakeRoundedIcon from '@mui/icons-material/HandshakeRounded';
import PeopleRoundedIcon from '@mui/icons-material/PeopleRounded';
import ReceiptLongRoundedIcon from '@mui/icons-material/ReceiptLongRounded';
import BalanceRoundedIcon from '@mui/icons-material/BalanceRounded';
import HistoryRoundedIcon from '@mui/icons-material/HistoryRounded';
import MenuBookRoundedIcon from '@mui/icons-material/MenuBookRounded';
import TuneRoundedIconFallback from '@mui/icons-material/TuneRounded';
import { PrincipalSwitcher } from '@components/PrincipalSwitcher';
import { useOptionalPrincipalContext } from '@app/PrincipalContext';

const DRAWER_WIDTH = 268;

/**
 * One navigation model, grouped by the operator's job.
 * `group` labels come from i18n (`app.groups.*`).
 */
export const NAV_ITEMS = [
    { path: '/dashboard', translateKey: 'app.menu.dashboard', icon: DashboardRoundedIcon, group: 'overview' },

    { path: '/principals', translateKey: 'app.menu.principals', icon: StorefrontRoundedIcon, group: 'network' },
    { path: '/representatives', translateKey: 'app.menu.representatives', icon: GroupsRoundedIcon, group: 'network' },
    { path: '/marketers', translateKey: 'app.menu.marketers', icon: HubRoundedIcon, group: 'network' },
    { path: '/affiliates', translateKey: 'app.menu.affiliates', icon: HandshakeRoundedIcon, group: 'network' },
    { path: '/customers', translateKey: 'app.menu.customers', icon: PeopleRoundedIcon, group: 'network' },

    { path: '/agreements', translateKey: 'app.menu.agreements', icon: ReceiptLongRoundedIcon, group: 'commerce' },
    { path: '/commissions/orders', translateKey: 'app.menu.commissions', icon: PercentRoundedIcon, group: 'commerce' },
    { path: '/commissions/obligations', translateKey: 'app.menu.commissionObligations', icon: BalanceRoundedIcon, group: 'commerce' },
    { path: '/commissions/settings', translateKey: 'app.menu.commissionsSettings', icon: TuneRoundedIconFallback, group: 'commerce' },
    { path: '/settlement', translateKey: 'app.menu.settlement', icon: AccountBalanceWalletRoundedIcon, group: 'commerce' },
    { path: '/adjustments', translateKey: 'app.menu.adjustments', icon: ReceiptLongRoundedIcon, group: 'commerce' },
    { path: '/withdraws', translateKey: 'app.menu.withdraws', icon: AccountBalanceWalletRoundedIcon, group: 'commerce' },
    { path: '/products', translateKey: 'app.menu.products', icon: Inventory2RoundedIcon, group: 'commerce' },

    { path: '/verifications', translateKey: 'app.menu.verifications', icon: FactCheckRoundedIcon, group: 'operations' },
    { path: '/notifications', translateKey: 'app.menu.notifications', icon: NotificationsRoundedIcon, group: 'operations' },
    { path: '/notifications/settings', translateKey: 'app.menu.notificationSettings', icon: SettingsRoundedIcon, group: 'operations' },
    { path: '/notifications/bulk', translateKey: 'app.menu.notificationBulk', icon: CampaignRoundedIcon, group: 'operations' },
    { path: '/notifications/analytics', translateKey: 'app.menu.notificationAnalytics', icon: InsightsRoundedIcon, group: 'operations' },
    { path: '/reports', translateKey: 'app.menu.reports', icon: SummarizeRoundedIcon, group: 'operations' },

    { path: '/modules', translateKey: 'app.menu.modules', icon: TuneRoundedIcon, group: 'governance' },
    { path: '/settings', translateKey: 'app.menu.settings', icon: SettingsRoundedIcon, group: 'governance' },
    { path: '/audit', translateKey: 'app.menu.audit', icon: HistoryRoundedIcon, group: 'governance' },

    { path: '/help', translateKey: 'app.menu.help', icon: MenuBookRoundedIcon, group: 'help' },
];

export const NAV_GROUPS = ['overview', 'network', 'commerce', 'operations', 'governance', 'help'];

export function AppShell({ legacyLinks = {} }) {
    const { t } = useTranslation();
    const theme = useTheme();
    const location = useLocation();
    const isNarrow = useMediaQuery('(max-width: 960px)');
    const [drawerOpen, setDrawerOpen] = React.useState(false);
    const principalContext = useOptionalPrincipalContext();
    const scopeLabel = principalContext && principalContext.selectedPrincipal
        ? principalContext.selectedPrincipal.label
        : '';

    React.useEffect(() => {
        setDrawerOpen(false);
    }, [location.pathname]);

    const renderItem = (item) => {
        const Icon = item.icon;
        const selected = location.pathname === item.path
            || location.pathname.startsWith(item.path + '/');
        return (
            <ListItemButton
                key={item.path}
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
                <ListItemText
                    primary={t(item.translateKey)}
                    slotProps={{ primary: { variant: 'body2', fontWeight: 600 } }}
                />
            </ListItemButton>
        );
    };

    const nav = (
        <Box role="navigation" aria-label={t('app.admin')} sx={{ pt: 1, pb: 2 }}>
            <Box sx={{ px: 2.5, py: 2 }}>
                <Typography variant="subtitle2" sx={{ fontWeight: 700, color: 'primary.main' }}>
                    {t('app.title')}
                </Typography>
                <Typography variant="caption" color="text.secondary">
                    {scopeLabel || t('app.admin')}
                </Typography>
            </Box>
            <Divider />
            <List sx={{ py: 1 }} dense>
                {NAV_GROUPS.map((group) => (
                    <React.Fragment key={group}>
                        <Typography
                            variant="overline"
                            color="text.disabled"
                            sx={{ display: 'block', px: 2.5, pt: 1.5, pb: 0.5, lineHeight: 1.6 }}
                        >
                            {t('app.groups.' + group)}
                        </Typography>
                        {NAV_ITEMS
                            .filter((item) => item.group === group && !item.hiddenFromSidebar)
                            .map(renderItem)}
                    </React.Fragment>
                ))}
            </List>
            {Object.keys(legacyLinks).length > 0 ? (
                <>
                    <Divider />
                    <Box sx={{ px: 2, py: 1.5 }}>
                        <Typography variant="overline" color="text.disabled">
                            {t('app.menu.legacyScreens')}
                        </Typography>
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
                </>
            ) : null}
        </Box>
    );

    /* The application is HOSTED inside wp-admin, not full-screen. A fixed
     * AppBar/drawer anchors to the VIEWPORT and therefore covers the
     * WordPress admin menu (observed live: the drawer covered the 160px RTL
     * menu strip). Sticky/flow positioning keeps the shell inside
     * #wpbody-content, so the WordPress menu stays visible and clickable. */
    return (
        <Box
            sx={{
                display: 'flex',
                flexDirection: 'column',
                minHeight: 'calc(100vh - 32px)',
                bgcolor: 'background.default',
            }}
        >
            <AppBar
                position="sticky"
                color="inherit"
                elevation={0}
                sx={{
                    borderBottom: '1px solid',
                    borderColor: 'divider',
                    bgcolor: 'background.paper',
                    zIndex: (owner) => owner.zIndex.drawer + 1,
                }}
            >
                <Toolbar sx={{ display: 'flex', gap: 1 }}>
                    {isNarrow ? (
                        <IconButton
                            edge="start"
                            color="inherit"
                            onClick={() => setDrawerOpen(true)}
                            aria-label={t('app.common.menu')}
                        >
                            <MenuIcon />
                        </IconButton>
                    ) : null}
                    <Breadcrumbs aria-label="breadcrumb" sx={{ maxWidth: '60%', overflow: 'hidden' }}>
                        <Link
                            component={RouterLink}
                            to="/dashboard"
                            underline="hover"
                            color="text.secondary"
                            variant="body2"
                        >
                            {t('app.admin')}
                        </Link>
                        <Typography variant="body2" color="text.primary" noWrap>
                            {currentCrumbs(location.pathname, t)}
                        </Typography>
                    </Breadcrumbs>
                    <Box sx={{ flexGrow: 1 }} />
                    <PrincipalSwitcher />
                </Toolbar>
            </AppBar>

            <Box sx={{ display: 'flex', alignItems: 'flex-start', width: '100%', minWidth: 0 }}>
            <Drawer
                variant={isNarrow ? 'temporary' : 'permanent'}
                open={isNarrow ? drawerOpen : true}
                onClose={() => setDrawerOpen(false)}
                anchor={theme.direction === 'rtl' ? 'right' : 'left'}
                sx={{
                    width: DRAWER_WIDTH,
                    minWidth: DRAWER_WIDTH,
                    flex: `0 0 ${DRAWER_WIDTH}px`,
                    flexShrink: 0,
                    '& .MuiDrawer-paper': isNarrow
                        ? {
                              width: DRAWER_WIDTH,
                              borderInlineEnd: '1px solid',
                              borderColor: 'divider',
                          }
                        : {
                              /* flow/sticky: never viewport-fixed inside wp-admin */
                              position: 'sticky',
                              top: 0,
                              alignSelf: 'flex-start',
                              height: 'calc(100vh - 32px)',
                              width: DRAWER_WIDTH,
                              borderInlineEnd: '1px solid',
                              borderColor: 'divider',
                          },
                }}
            >
                {nav}
            </Drawer>

            <Box
                component="main"
                sx={{ flexGrow: 1, p: 3, minHeight: 'calc(100vh - 96px)', minWidth: 0 }}
            >
                <Outlet />
            </Box>
            </Box>
        </Box>
    );
}

function currentCrumbs(pathname, t) {
    const match = NAV_ITEMS
        .filter((item) => pathname === item.path || pathname.startsWith(item.path + '/'))
        .sort((a, b) => b.path.length - a.path.length)[0];
    return match ? t(match.translateKey) : t('app.menu.dashboard');
}
