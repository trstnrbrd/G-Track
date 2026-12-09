// ESLint for the app's own JavaScript (resources/js) and its unit tests.
// Inline <script> blocks inside Blade views aren't linted: ESLint can't parse
// Blade. Keep logic that's worth checking in resources/js. Run: npm run lint
import js from '@eslint/js';
import globals from 'globals';

export default [
    {
        ignores: ['public/**', 'vendor/**', 'node_modules/**', 'storage/**', 'bootstrap/**'],
    },
    js.configs.recommended,
    {
        files: ['resources/js/**/*.js'],
        languageOptions: {
            ecmaVersion: 2022,
            sourceType: 'module',
            globals: {
                ...globals.browser,
                Swal: 'readonly', // SweetAlert2, loaded from the CDN in layouts/app
            },
        },
    },
    {
        files: ['tests/js/**/*.js'],
        languageOptions: {
            ecmaVersion: 2022,
            sourceType: 'module',
            globals: { ...globals.node },
        },
    },
    {
        files: ['*.config.js'],
        languageOptions: { globals: { ...globals.node } },
    },
];
