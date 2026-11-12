/** Language toggle: fa ⇄ en, persisted via utils/config (best effort). */

import React from 'react';
import { useTranslation } from 'react-i18next';
import IconButton from '@mui/material/IconButton';
import Tooltip from '@mui/material/Tooltip';
import TranslateIcon from '@mui/icons-material/Translate';
import { persistLanguage } from '@utils/config';

export function LanguageToggle() {
    const { i18n } = useTranslation();
    const next = i18n.language === 'fa' ? 'en' : 'fa';

    return (
        <Tooltip title={next === 'fa' ? 'فارسی' : 'English'}>
            <IconButton
                size="small"
                aria-label="language"
                onClick={async () => {
                    await i18n.changeLanguage(next);
                    persistLanguage(next);
                }}
            >
                <TranslateIcon fontSize="small" />
                <span style={{ fontSize: 12, marginInlineStart: 4 }}>{next.toUpperCase()}</span>
            </IconButton>
        </Tooltip>
    );
}
