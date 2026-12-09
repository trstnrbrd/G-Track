import './bootstrap';

import Alpine from 'alpinejs';
import { MIN_LENGTH, passwordStrength } from './password-strength';

window.Alpine = Alpine;

// Used by <x-password-strength> in Alpine expressions.
window.gtrackPasswordStrength = passwordStrength;

/**
 * The "change my password" form (Settings and Profile): current + new + confirm.
 * Mirrors the server's min:8 and `confirmed` rules for instant feedback; the
 * server still re-checks. The strength bar already says "N more characters to
 * go", so length gets no second message.
 */
Alpine.data('updatePasswordForm', (config = {}) => ({
    current: '',
    password: '',
    confirmation: '',
    serverCurrent: config.serverCurrent || '',
    serverPassword: config.serverPassword || '',
    submitting: false,

    get tooShort() {
        return this.password.length > 0 && this.password.length < MIN_LENGTH;
    },

    get mismatch() {
        return this.confirmation.length > 0 && this.confirmation !== this.password;
    },

    get matches() {
        return this.password.length >= MIN_LENGTH && this.confirmation === this.password;
    },

    get blockedReason() {
        if (! this.current) return 'Enter your current password.';
        if (! this.password) return 'Enter a new password.';
        if (this.password.length < MIN_LENGTH) return 'Use at least ' + MIN_LENGTH + ' characters.';
        if (! this.confirmation) return 'Type the new password again.';
        if (this.mismatch) return "The two passwords don't match yet.";

        return '';
    },

    // Say it near the button only when nothing above already has.
    get showReason() {
        return !! this.blockedReason && ! this.tooShort && ! this.mismatch;
    },
}));

Alpine.start();

/* ===== Keep the login alive =====
   The counter leaves the app open all day; without this the session lapses
   after SESSION_LIFETIME and the next transaction fails with 419. A ping every
   10 minutes keeps it fresh. Timers stop while a phone is locked, so it also
   pings the moment the page is visible again — and if the session already
   expired, reloads (→ Login) before anyone types a transaction into a dead page. */
(function () {
    /** @type {HTMLMetaElement | null} */
    var meta = document.querySelector('meta[name="gtrack-keepalive"]');
    if (!meta) return; // guest pages

    function ping() {
        fetch(meta.content, {
            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            credentials: 'same-origin',
            cache: 'no-store',
        }).then(function (response) {
            if (response.status === 401 || response.status === 419) window.location.reload();
        }).catch(function () { /* offline for a moment: the next ping retries */ });
    }

    setInterval(ping, 10 * 60 * 1000);
    document.addEventListener('visibilitychange', function () {
        if (document.visibilityState === 'visible') ping();
    });
})();

/* ===== Liquid backdrop (auth pages) =====
   Loaded only on a page that has a [data-liquid-ether] element, as its own
   chunk, so the app pages never download the WebGL code. Options come from
   the attribute as JSON. */
document.querySelectorAll('[data-liquid-ether]').forEach(function (/** @type {HTMLElement} */ el) {
    import('./liquid-ether.js').then(function (module) {
        var options = {};
        try { options = JSON.parse(el.dataset.liquidEther || '{}'); } catch { /* defaults */ }
        module.mountLiquidEther(el, options);
    });
});

/* ===== Global loading state — top progress bar + button spinner =====
   Drives the #gt-progress bar (from partials/loader.blade.php) on internal
   navigation and form submits, and swaps submit buttons to a spinner. */
(function () {
    var bar = document.getElementById('gt-progress');
    if (!bar) return; // page didn't include the loader partial

    var timer = null;
    var width = 0;

    function start() {
        if (timer) return; // already running
        width = 8;
        bar.style.opacity = '1';
        bar.style.width = width + '%';
        timer = setInterval(function () {
            width += (90 - width) * 0.1; // ease toward 90%
            bar.style.width = width + '%';
            if (width > 89) {
                clearInterval(timer);
                timer = null;
            }
        }, 200);
    }

    function reset() {
        if (timer) {
            clearInterval(timer);
            timer = null;
        }
        width = 0;
        bar.style.opacity = '0';
        bar.style.width = '0%';
    }

    // Start when navigating via internal links
    document.addEventListener('click', function (e) {
        var a = /** @type {Element} */ (e.target).closest('a');
        if (!a) return;
        var href = a.getAttribute('href');
        if (!href || href.charAt(0) === '#') return; // anchors
        if (a.target === '_blank' || a.hasAttribute('download')) return;
        if (href.indexOf('javascript:') === 0) return;
        if (a.origin && a.origin !== location.origin) return; // external
        start();
    });

    // Start on form submit + show button spinner
    document.addEventListener('submit', function (e) {
        start();
        var form = /** @type {HTMLFormElement} */ (e.target);
        /** @type {HTMLButtonElement | null} */
        var btn = form.querySelector(
            'button[type="submit"], button:not([type]), input[type="submit"]'
        );
        if (btn && !btn.dataset.gtLoading) {
            btn.dataset.gtLoading = '1';
            btn.dataset.gtOriginal = btn.innerHTML;
            btn.disabled = true;
            btn.style.opacity = '0.85';
            btn.style.cursor = 'wait';
            btn.innerHTML = '<span class="gt-spinner"></span>Please wait...';
        }
    });

    // New page (or back/forward restore) → hide the bar cleanly
    window.addEventListener('pageshow', reset);
})();
