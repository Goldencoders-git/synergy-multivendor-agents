/**
 * Principal Context Switcher (Phase 8.2; P-05/P-07).
 *
 * Drop-in header control. It renders NOTHING unless the signed-in
 * Administrator has at least one explicit Principal association, or there
 * is an unassociated single-vendor Principal that can be explicitly
 * claimed. The list and every selection come from the server; this file
 * never derives a Principal, never caches one, and never widens access.
 */

import React from 'react';
import { useTranslation } from 'react-i18next';
import Box from '@mui/material/Box';
import Button from '@mui/material/Button';
import Chip from '@mui/material/Chip';
import CircularProgress from '@mui/material/CircularProgress';
import FormControl from '@mui/material/FormControl';
import InputLabel from '@mui/material/InputLabel';
import Menu from '@mui/material/Menu';
import MenuItem from '@mui/material/MenuItem';
import Select from '@mui/material/Select';
import Tooltip from '@mui/material/Tooltip';
import Typography from '@mui/material/Typography';
import StorefrontRoundedIcon from '@mui/icons-material/StorefrontRounded';
import { useOptionalPrincipalContext } from '@app/PrincipalContext';

/**
 * @param {{compact?: Boolean}} props
 */
export function PrincipalSwitcher({ compact = false }) {
    const { t } = useTranslation();
    const context = useOptionalPrincipalContext();
    const [claimAnchor, setClaimAnchor] = React.useState(null);

    // Mounted outside the provider (legacy shell-only surfaces): stay inert.
    if (!context) {
        return null;
    }

    const {
        principals,
        claimable,
        selectedKey,
        pending,
        error,
        selectPrincipal,
        claim,
        hasAuthorized,
        hasClaimable,
    } = context;

    if (!hasAuthorized && !hasClaimable) {
        return null;
    }

    const handleSelect = (event) => {
        selectPrincipal(event.target.value);
    };

    const handleClaim = (key) => {
        setClaimAnchor(null);
        claim(key);
    };

    const selected = selectedKey ? principals.find((item) => item.key === selectedKey) : null;

    return (
        <Box
            data-testid="principal-switcher"
            sx={{ display: 'flex', alignItems: 'center', gap: 1, minWidth: 0 }}
        >
            <StorefrontRoundedIcon fontSize="small" color="action" />

            {hasAuthorized ? (
                <FormControl size="small" sx={{ minWidth: compact ? 180 : 240 }} error={Boolean(error)}>
                    <InputLabel id="sma-principal-switcher-label">{t('app.principal.label')}</InputLabel>
                    <Select
                        labelId="sma-principal-switcher-label"
                        label={t('app.principal.label')}
                        value={selectedKey}
                        onChange={handleSelect}
                        disabled={pending}
                        displayEmpty
                        renderValue={(value) => {
                            if (!value) {
                                return (
                                    <Typography component="span" variant="body2" color="text.secondary">
                                        {t('app.principal.placeholder')}
                                    </Typography>
                                );
                            }
                            return (
                                <Box component="span" sx={{ display: 'inline-flex', alignItems: 'center', gap: 0.75 }}>
                                    <span>{selected ? selected.label || selected.key : value}</span>
                                    {selected ? (
                                        <Chip
                                            size="small"
                                            variant="outlined"
                                            label={
                                                selected.mode === 'single'
                                                    ? t('app.principal.single')
                                                    : t('app.principal.multivendor')
                                            }
                                        />
                                    ) : null}
                                </Box>
                            );
                        }}
                    >
                        {principals.map((principal) => (
                            <MenuItem key={principal.key} value={principal.key}>
                                <Box sx={{ display: 'flex', alignItems: 'center', gap: 1, width: '100%' }}>
                                    <Box sx={{ flexGrow: 1, minWidth: 0 }}>
                                        <Typography variant="body2" noWrap>
                                            {principal.label || principal.key}
                                        </Typography>
                                        <Typography variant="caption" color="text.secondary" noWrap>
                                            {principal.key}
                                        </Typography>
                                    </Box>
                                    <Chip
                                        size="small"
                                        variant="outlined"
                                        label={
                                            principal.mode === 'single'
                                                ? t('app.principal.single')
                                                : t('app.principal.multivendor')
                                        }
                                    />
                                    {principal.provider_state && principal.provider_state !== 'not_applicable' ? (
                                        <Chip
                                            size="small"
                                            color={principal.available ? 'success' : 'error'}
                                            label={
                                                principal.available
                                                    ? t('app.principal.available')
                                                    : t('app.principal.unavailable')
                                            }
                                        />
                                    ) : null}
                                </Box>
                            </MenuItem>
                        ))}
                    </Select>
                </FormControl>
            ) : null}

            {hasClaimable ? (
                <>
                    <Button
                        size="small"
                        variant="outlined"
                        disabled={pending}
                        onClick={(event) => setClaimAnchor(event.currentTarget)}
                    >
                        {t('app.principal.claim')}
                    </Button>
                    <Menu
                        anchorEl={claimAnchor}
                        open={Boolean(claimAnchor)}
                        onClose={() => setClaimAnchor(null)}
                    >
                        {claimable.map((item) => (
                            <MenuItem key={item.key} onClick={() => handleClaim(item.key)}>
                                {item.label || item.key}
                            </MenuItem>
                        ))}
                    </Menu>
                </>
            ) : null}

            {pending ? <CircularProgress size={16} data-testid="principal-switcher-pending" /> : null}

            {error ? (
                <Tooltip title={error}>
                    <Chip
                        size="small"
                        color="error"
                        label={t('app.principal.error')}
                        data-testid="principal-switcher-error"
                    />
                </Tooltip>
            ) : null}
        </Box>
    );
}

export default PrincipalSwitcher;
