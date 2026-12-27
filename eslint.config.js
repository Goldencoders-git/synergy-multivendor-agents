/**
 * ESLint flat config — Phase 2 React administration app + Phase 8.2 vendor
 * portal. Scope: the two frontend source trees only (the PHP suites and
 * legacy code are out of JS-lint scope). Rules stay close to
 * react/recommended with hooks.
 */

import js from '@eslint/js';
import globals from 'globals';
import react from 'eslint-plugin-react';
import reactHooks from 'eslint-plugin-react-hooks';

const browserGlobals = globals.browser;

export default [
    {
        ignores: ['build/**', 'node_modules/**', 'frontend-admin/src/tests/coverage/**'],
    },
    js.configs.recommended,
    {
        files: ['frontend-admin/src/**/*.{js,jsx}', 'frontend-portal/src/**/*.{js,jsx}'],
        languageOptions: {
            ecmaVersion: 2022,
            sourceType: 'module',
            parserOptions: {
                ecmaFeatures: { jsx: true },
            },
            globals: {
                ...browserGlobals,
                ...globals.jest,
                ...globals.node,
                __webpack_public_path__: 'readonly',
            },
        },
        settings: {
            react: { version: 'detect' },
        },
        plugins: {
            react,
            'react-hooks': reactHooks,
        },
        rules: {
            ...react.configs.recommended.rules,
            ...reactHooks.configs.recommended.rules,
            'no-unused-vars': ['warn', { argsIgnorePattern: '^_', varsIgnorePattern: '^_' }],
            'react/react-in-jsx-scope': 'off',
            'react/prop-types': 'off',
            'no-console': ['warn', { allow: ['warn', 'error'] }],
            eqeqeq: ['error', 'always', { null: 'ignore' }],
        },
    },
];
