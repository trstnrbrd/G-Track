// JavaScript unit tests (Vitest). Separate from vite.config.js so the Laravel
// plugin isn't loaded just to run tests. Put tests in tests/js/*.test.js.
// Run: npm test
import { defineConfig } from 'vitest/config';

export default defineConfig({
    test: {
        include: ['tests/js/**/*.test.js'],
        environment: 'node',
    },
});
