/**
 * PageHeader — page title, subtitle, and optional action buttons.
 * (Breadcrumbs themselves live in the AppShell; they depend on route state.)
 */

import React from 'react';
import Box from '@mui/material/Box';
import Typography from '@mui/material/Typography';

export function PageHeader({ title, subtitle, actions }) {
    return (
        <Box sx={{ mb: 3 }}>
            <Box sx={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', flexWrap: 'wrap', gap: 1, mb: 0.5 }}>
                <Typography variant="h4">{title}</Typography>
                {actions ? (
                    <Box sx={{ display: 'flex', gap: 1, alignItems: 'center' }}>
                        {actions}
                    </Box>
                ) : null}
            </Box>
            {subtitle ? (
                <Typography variant="body2" color="text.secondary">
                    {subtitle}
                </Typography>
            ) : null}
        </Box>
    );
}
