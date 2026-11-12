/** @type {import('tailwindcss').Config} */
// Phase 2: content tree limited to the new React administration sources.
module.exports = {
    content: [
        './frontend-admin/src/**/*.{js,jsx}',
    ],
    darkMode: ['selector', '[data-theme="dark"]'],
    theme: {
        container: {
            center: true,
            padding: '1rem',
        },
        extend: {
            colors: {
                brand: {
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
                },
                surface: {
                    50: '#f8fafc',
                    100: '#f1f5f9',
                    200: '#e2e8f0',
                    300: '#cbd5e1',
                    400: '#94a3b8',
                    500: '#64748b',
                    600: '#475569',
                    700: '#334155',
                },
            },
            fontFamily: {
                sans: ['Vazirmatn', 'IRANSans', 'sans-serif'],
            },
        },
    },
    plugins: [
        require('@tailwindcss/forms'),
    ],
};
