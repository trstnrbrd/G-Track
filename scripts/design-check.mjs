#!/usr/bin/env node
/**
 * GTrack design check: screenshots every page at phone, tablet and desktop
 * widths, and checks the rules in CLAUDE.md → "Working with Tristan → Design
 * direction" against the real rendered page.
 *
 *   colour   every visible colour comes from the palette in tailwind.config.js
 *            (gcash blue, cash green, gray, red, amber, white/black, canvas,
 *            surface). A default Tailwind blue-600 or green-100 is a different
 *            colour from gcash-600 / cash-100 and is flagged.
 *   shadow   borders, not shadows. Modals, popovers and the two .glass-card
 *            balance cards are exempt. Rings (0-offset, 0-blur) are borders.
 *   tap      on the phone width, buttons and fields are at least 44px tall
 *            (the counter is a phone held in one hand); text links at least 24px.
 *   focus    tabbing through the page, every stop shows a focus indicator.
 *   overflow nothing wider than the screen (no sideways scrolling on a phone).
 *   font     one font family (plus the mono font, for reference numbers).
 *
 * Needs: the app running (php artisan serve), Edge or Chrome installed, and an
 * owner login in the environment — never in this file:
 *
 *   PowerShell:  $env:DESIGN_CHECK_EMAIL = "…"; $env:DESIGN_CHECK_PASSWORD = "…"; npm run design:check
 *   Git Bash:    DESIGN_CHECK_EMAIL=… DESIGN_CHECK_PASSWORD=… npm run design:check
 *
 * Optional: DESIGN_CHECK_URL (default http://127.0.0.1:8000), CHROME_PATH,
 * --only=dashboard,history  to check some pages, --dark for the dark theme.
 *
 * Output: storage/design-check/<width>/<page>.png and report.md. Exits 1 when
 * anything fails, so it can gate CI later.
 */

import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import puppeteer from 'puppeteer-core';
import resolveConfig from 'tailwindcss/resolveConfig.js';
import tailwindConfig from '../tailwind.config.js';

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');
const outDir = path.join(root, 'storage', 'design-check');
const baseUrl = (process.env.DESIGN_CHECK_URL || 'http://127.0.0.1:8000').replace(/\/$/, '');
const args = process.argv.slice(2);
const only = (args.find((a) => a.startsWith('--only=')) || '').slice('--only='.length).split(',').filter(Boolean);
const dark = args.includes('--dark');

const WIDTHS = [
    { name: 'phone', width: 390, height: 844, mobile: true },
    { name: 'tablet', width: 820, height: 1180, mobile: true },
    { name: 'desktop', width: 1440, height: 900, mobile: false },
];

const PAGES = [
    { name: 'login', path: '/login', guest: true },
    { name: 'forgot-password', path: '/forgot-password', guest: true },
    { name: 'dashboard', path: '/dashboard' },
    { name: 'history', path: '/history?range=all' },
    { name: 'balance', path: '/balance?range=all' },
    { name: 'store', path: '/store' },
    { name: 'capital', path: '/capital' },
    { name: 'user-management', path: '/user-management' },
    { name: 'settings', path: '/settings' },
    { name: 'search', path: '/search?q=09' },
    { name: 'not-found', path: '/this-page-does-not-exist', expectStatus: 404 },
].filter((p) => only.length === 0 || only.includes(p.name));

// ---- the palette ----------------------------------------------------------------

/** Every colour the design allows, as [r, g, b], straight from tailwind.config.js. */
function allowedPalette() {
    const colors = resolveConfig(tailwindConfig).theme.colors;
    const allowedFamilies = ['gcash', 'cash', 'gray', 'red', 'amber'];
    const hexes = [colors.white, colors.black, colors.canvas, colors.surface];

    for (const family of allowedFamilies) {
        hexes.push(...Object.values(colors[family]));
    }

    // The login page's fixed dark panel (layouts/guest.blade.php): arbitrary
    // values on purpose, so the dark theme doesn't remap them. Navy = blue family.
    hexes.push('#0B1220');

    return hexes.filter((h) => typeof h === 'string' && h.startsWith('#')).map(hexToRgb);
}

function hexToRgb(hex) {
    const h = hex.replace('#', '');
    const full = h.length === 3 ? h.split('').map((c) => c + c).join('') : h.slice(0, 6);

    return [0, 2, 4].map((i) => parseInt(full.slice(i, i + 2), 16));
}

// ---- what runs inside the page --------------------------------------------------

function inspectPage({ palette, isPhone, monoFamily }) {
    const findings = [];
    const add = (rule, el, message) => findings.push({ rule, where: describe(el), message });

    function describe(el) {
        if (! el || ! el.tagName) return '(page)';
        const cls = (typeof el.className === 'string' ? el.className : '').trim().split(/\s+/).filter(Boolean).slice(0, 4).join('.');
        const text = (el.innerText || el.value || el.getAttribute('aria-label') || '').trim().replace(/\s+/g, ' ').slice(0, 40);

        return `<${el.tagName.toLowerCase()}${el.id ? '#' + el.id : ''}${cls ? '.' + cls : ''}>${text ? ' "' + text + '"' : ''}`;
    }

    function visible(el) {
        const style = getComputedStyle(el);
        if (style.display === 'none' || style.visibility === 'hidden' || parseFloat(style.opacity) === 0) return false;
        const rect = el.getBoundingClientRect();

        return rect.width > 0 && rect.height > 0;
    }

    function parseColor(value) {
        const m = value.match(/rgba?\(([^)]+)\)/);
        if (! m) return null;
        const parts = m[1].split(/[\s,/]+/).filter(Boolean).map(Number);
        const alpha = parts.length > 3 ? parts[3] : 1;

        return alpha === 0 ? null : parts.slice(0, 3);
    }

    function offPalette(rgb) {
        let best = Infinity;
        for (const p of palette) {
            const d = Math.hypot(rgb[0] - p[0], rgb[1] - p[1], rgb[2] - p[2]);
            if (d < best) best = d;
        }

        return best > 6;
    }

    const toHex = (rgb) => '#' + rgb.map((v) => Math.round(v).toString(16).padStart(2, '0')).join('').toUpperCase();

    const exempt = (el) => el.closest('.glass-card, canvas, svg, [data-liquid-ether], .swal2-container, [data-design-check-exempt]');
    const inOverlay = (el) => {
        for (let n = el; n && n !== document.body; n = n.parentElement) {
            if (getComputedStyle(n).position === 'fixed') return true;
        }

        return false;
    };

    const all = [...document.body.querySelectorAll('*')].filter((el) => ! exempt(el) && visible(el));

    // colour
    const seenColour = new Set();
    for (const el of all) {
        const style = getComputedStyle(el);
        const hasText = [...el.childNodes].some((n) => n.nodeType === 3 && n.textContent.trim());
        const checks = [['background', style.backgroundColor]];
        if (hasText) checks.push(['text', style.color]);
        if (parseFloat(style.borderTopWidth) > 0 || parseFloat(style.borderBottomWidth) > 0) checks.push(['border', style.borderTopColor]);

        for (const [kind, value] of checks) {
            const rgb = parseColor(value);
            if (! rgb || ! offPalette(rgb)) continue;
            const key = kind + toHex(rgb) + describe(el);
            if (seenColour.has(key)) continue;
            seenColour.add(key);
            add('colour', el, `${kind} ${toHex(rgb)} is not in the GTrack palette`);
        }
    }

    // shadow
    for (const el of all) {
        const shadow = getComputedStyle(el).boxShadow;
        if (! shadow || shadow === 'none' || inOverlay(el)) continue;
        // A ring is "0 0 0 Npx colour": no offset, no blur. Anything else is a drop shadow.
        const layers = shadow.split(/,(?![^(]*\))/);
        const dropShadow = layers.some((layer) => {
            const nums = layer.replace(/rgba?\([^)]*\)/g, '').trim().split(/\s+/).map(parseFloat).filter((n) => ! Number.isNaN(n));
            const [x = 0, y = 0, blur = 0] = nums;

            return x !== 0 || y !== 0 || blur !== 0;
        });
        if (dropShadow) add('shadow', el, 'drop shadow on in-page content (use a border)');
    }

    // tap targets (phone only)
    if (isPhone) {
        const interactive = all.filter((el) => el.matches('button, a[href], select, textarea, input:not([type=hidden]), [role=button]'));
        for (const el of interactive) {
            if (inOverlay(el) && ! el.closest('nav, header, footer')) continue; // closed-modal content is hidden anyway
            if (el.matches('input[type=checkbox], input[type=radio]')) {
                const label = el.closest('label');
                if (label && label.getBoundingClientRect().height >= 44) continue;
            }
            const rect = el.getBoundingClientRect();
            const inline = getComputedStyle(el).display === 'inline' && el.matches('a');
            const min = inline ? 24 : 44;
            if (rect.height < min) add('tap', el, `${Math.round(rect.height)}px tall, needs ${min}px on a phone`);
        }
    }

    // overflow
    const width = document.documentElement.clientWidth;
    if (document.documentElement.scrollWidth > width + 1) {
        const culprits = all.filter((el) => el.getBoundingClientRect().right > width + 1 && ! inOverlay(el))
            .filter((el) => ! [...el.children].some((c) => c.getBoundingClientRect().right > width + 1))
            .slice(0, 5);
        for (const el of culprits) add('overflow', el, `sticks out past the ${width}px screen`);
        if (culprits.length === 0) add('overflow', null, `page is ${document.documentElement.scrollWidth}px wide on a ${width}px screen`);
    }

    // font
    const families = new Map();
    for (const el of all) {
        if (! [...el.childNodes].some((n) => n.nodeType === 3 && n.textContent.trim())) continue;
        if (el.closest('code, pre, kbd, samp')) continue;
        const family = getComputedStyle(el).fontFamily.split(',')[0].trim().replace(/["']/g, '');
        if (family === monoFamily) continue; // reference numbers, by design
        if (! families.has(family)) families.set(family, el);
    }
    if (families.size > 1) {
        for (const [family, el] of families) add('font', el, `font "${family}" (${families.size} families on this page)`);
    }

    return findings;
}

/** Tab through the page and report stops with no visible focus indicator. */
async function checkFocus(page) {
    const findings = [];
    const seen = new Set();

    for (let i = 0; i < 60; i++) {
        await page.keyboard.press('Tab');
        const result = await page.evaluate(() => {
            const el = document.activeElement;
            if (! el || el === document.body) return null;
            if (el.closest('.glass-card, [data-design-check-exempt]')) return { skip: true };
            const s = getComputedStyle(el);
            const outline = s.outlineStyle !== 'none' && parseFloat(s.outlineWidth) > 0;
            const ring = s.boxShadow && s.boxShadow !== 'none';
            const cls = (typeof el.className === 'string' ? el.className : '').trim().split(/\s+/).slice(0, 4).join('.');
            const text = (el.innerText || el.value || el.getAttribute('aria-label') || '').trim().replace(/\s+/g, ' ').slice(0, 40);

            return { ok: outline || ring, where: `<${el.tagName.toLowerCase()}${cls ? '.' + cls : ''}>${text ? ' "' + text + '"' : ''}` };
        });
        if (! result || result.skip) continue;
        if (seen.has(result.where)) break; // wrapped around
        seen.add(result.where);
        if (! result.ok) findings.push({ rule: 'focus', where: result.where, message: 'no visible focus indicator when tabbed to' });
    }

    return findings;
}

// ---- driver -----------------------------------------------------------------------

function findBrowser() {
    const candidates = [
        process.env.CHROME_PATH,
        'C:/Program Files/Google/Chrome/Application/chrome.exe',
        `${process.env.LOCALAPPDATA}/Google/Chrome/Application/chrome.exe`,
        'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe',
        'C:/Program Files/Microsoft/Edge/Application/msedge.exe',
        '/usr/bin/google-chrome',
        '/usr/bin/chromium',
        '/usr/bin/chromium-browser',
        '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome',
    ].filter(Boolean);

    return candidates.find((p) => fs.existsSync(p));
}

async function logIn(page, email, password) {
    await page.goto(`${baseUrl}/login`, { waitUntil: 'networkidle2' });
    await page.type('input[name=email]', email);
    await page.type('input[name=password]', password);
    await Promise.all([
        page.waitForNavigation({ waitUntil: 'networkidle2' }),
        page.click('button[type=submit]'),
    ]);
    if (new URL(page.url()).pathname === '/login') {
        throw new Error('Login failed. Check DESIGN_CHECK_EMAIL / DESIGN_CHECK_PASSWORD (an owner account sees every page).');
    }
}

async function main() {
    const email = process.env.DESIGN_CHECK_EMAIL;
    const password = process.env.DESIGN_CHECK_PASSWORD;
    if (! email || ! password) {
        console.error('Set DESIGN_CHECK_EMAIL and DESIGN_CHECK_PASSWORD (an owner login) first. See the top of scripts/design-check.mjs.');
        process.exit(2);
    }

    const executablePath = findBrowser();
    if (! executablePath) {
        console.error('No Chrome or Edge found. Set CHROME_PATH to one.');
        process.exit(2);
    }

    const palette = allowedPalette();
    const monoFamily = String(resolveConfig(tailwindConfig).theme.fontFamily.mono[0]).replace(/["']/g, '');
    fs.rmSync(outDir, { recursive: true, force: true });

    const browser = await puppeteer.launch({ executablePath, headless: true });
    const findings = [];

    try {
        for (const guest of [true, false]) {
            const context = await browser.createBrowserContext();
            const page = await context.newPage();
            await page.evaluateOnNewDocument((theme) => localStorage.setItem('gtrack-theme', theme), dark ? 'dark' : 'light');
            if (! guest) await logIn(page, email, password);

            for (const target of PAGES.filter((p) => !! p.guest === guest)) {
                for (const size of WIDTHS) {
                    await page.setViewport({ width: size.width, height: size.height, isMobile: size.mobile, hasTouch: size.mobile });
                    const response = await page.goto(baseUrl + target.path, { waitUntil: 'networkidle2' });
                    const status = response?.status() ?? 0;
                    if (status !== (target.expectStatus ?? 200)) {
                        findings.push({ rule: 'page', page: target.name, width: size.name, where: target.path, message: `HTTP ${status}` });
                        continue;
                    }
                    // Let Alpine, x-cloak and entrance transitions settle.
                    await new Promise((r) => setTimeout(r, 400));

                    const dir = path.join(outDir, size.name);
                    fs.mkdirSync(dir, { recursive: true });
                    await page.screenshot({ path: path.join(dir, `${target.name}.png`), fullPage: true });

                    const pageFindings = await page.evaluate(inspectPage, { palette, isPhone: size.name === 'phone', monoFamily });
                    if (size.name === 'desktop') pageFindings.push(...await checkFocus(page));

                    for (const f of pageFindings) findings.push({ ...f, page: target.name, width: size.name });
                }
            }
            await context.close();
        }
    } finally {
        await browser.close();
    }

    writeReport(findings);
}

function writeReport(findings) {
    // The same problem at three widths is one problem: merge the widths.
    const merged = new Map();
    for (const f of findings) {
        const key = [f.rule, f.page, f.where, f.message].join('|');
        if (! merged.has(key)) merged.set(key, { ...f, widths: [] });
        merged.get(key).widths.push(f.width);
    }
    const rows = [...merged.values()];

    const rules = ['page', 'colour', 'shadow', 'tap', 'focus', 'overflow', 'font'];
    const lines = [`# GTrack design check${dark ? ' (dark)' : ''}`, '', `${rows.length} finding(s). Screenshots in storage/design-check/<width>/<page>.png.`, ''];

    for (const rule of rules) {
        const ofRule = rows.filter((r) => r.rule === rule);
        lines.push(`## ${rule} (${ofRule.length})`, '');
        for (const r of ofRule) lines.push(`- **${r.page}** [${r.widths.join(', ')}] ${r.where}: ${r.message}`);
        lines.push('');
    }

    fs.mkdirSync(outDir, { recursive: true });
    fs.writeFileSync(path.join(outDir, 'report.md'), lines.join('\n'));

    console.log(rules.map((rule) => `${rule}: ${rows.filter((r) => r.rule === rule).length}`).join('  ·  '));
    console.log(`Report: ${path.relative(root, path.join(outDir, 'report.md'))}`);
    process.exitCode = rows.length > 0 ? 1 : 0;
}

main().catch((error) => {
    console.error(error.message);
    process.exit(2);
});
