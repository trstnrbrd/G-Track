// What the app adds to `window`, so `npm run typecheck` knows about it.
// Add a line here when app.js / bootstrap.js puts something new on window.
import type { AxiosStatic } from 'axios';

declare global {
    interface Window {
        Alpine: any;
        axios: AxiosStatic;
        gtrackPasswordStrength: (password: string) => unknown;
    }
}

export {};
