# GTrack — Implementation Plan

The plan for finishing GTrack, phase by phase. This is the main reference: what's done, what's missing, what order to build it in, and how to know each piece is finished.

Companion docs:
- [database.md](database.md): every table, the invariants it protects, and the schema gaps.
- [security.md](security.md): what's protected today, the gaps ranked, and the go-live checklist.
- [../CLAUDE.md](../CLAUDE.md): the money model and the rules the code already follows. Read it before touching `Transaction.php`.

_Last reviewed: 2026-12-09, on branch `staging`. 202 tests passing._

---

## How to use this doc

- Work **one phase at a time, in order**. Each phase leaves the app shippable.
- Tick a task (`- [x]`) when it's merged **and** its acceptance check passes.
- A task marked **❓ DECISION** has a business question that needs an answer from the owner before anyone builds it. The code has gotten the business wrong before, so don't guess. Answers go in [Open decisions](#open-decisions), then the task gets built.
- Every phase ends with: `php artisan test` green, `npm run build`, and a check in the browser on a phone-width window.

---

## Where we are

**Done and tested:**

| Area | State |
|---|---|
| Cash in / cash out recording, the four fee scenarios | ✅ Done, locked by `TransactionRulesTest` |
| Live balances (cash + GCash), single shared till | ✅ |
| Start Day / End Day, one open day at a time (`active_guard`) | ✅ |
| Auto-close of forgotten days (scheduler) | ✅ Needs Task Scheduler on the PC |
| Editing a transaction's mobile / reference afterwards | ✅ |
| History with filters, Balance page, PDF exports | ✅ |
| Store sales paid with GCash | ✅ |
| Capital / utang ledger (owner only) | ✅ |
| Owner settings: rates, quick amounts, auto-close hours | ✅ |
| User management: create account, reset password | ✅ |
| Backups: nightly SQL + download from Settings | ✅ |
| Branded emails (account created, forgot password) | ✅ |

**Missing.** Each item is covered by a phase below.

| # | Gap | Why it matters | Phase |
|---|---|---|---|
| 1 ✅ | `/profile` (leftover Breeze page) is still live and lets any user **delete their own account**, the owner included | Owner deletes self → nobody can manage accounts. Staff deletes self → their transactions lose who recorded them | 1 |
| 2 ✅ | No error pages: 403, 404, 419, 429, 500, 503 show Laravel's defaults | Off-brand, and **419 (page expired)** hits a phone left open past 2 hours. Staff see "Page Expired" and the transaction is lost | 1 |
| 3 ✅ | `/` shows the Laravel welcome page | First thing anyone sees is not GTrack | 1 |
| 4 ✅ | A stuck database = **blank white page that loads forever** | Happened 2026-12-09 (MySQL hung). Nobody can tell it's broken vs slow | 1 |
| 5 | `APP_DEBUG=true` | Any 500 error shows code, paths and config values to whoever is looking at the phone | 1 (go-live) |
| 6 ✅ | A transaction with the **wrong amount or type** can't be fixed | Only mobile/reference are editable. A typo stays in the balances, earnings and PDFs forever | 2 ❓ |
| 7 ✅ | End Day doesn't ask "how much cash is actually in the drawer?" | No kulang/sobra (short/over) check, which is the whole point of reconciliation | 2 ❓ |
| 8 ✅ | `BalanceAdjustment` table exists but nothing uses it | Done 2026-12-13 (2.3) | 2 |
| 9 ✅ | Staff can't be **deactivated**, roles can't be changed | Done 2026-12-13 | 3 |
| 10 | Nothing stops removing / demoting the **last owner** | Locks the shop out of its own owner pages | 3 |
| 11 ✅ | `verified` middleware is on routes but email verification is off | Dead code that looks like protection | 1 |
| 12 | Missing indexes / foreign key on `transactions` | Fine today, slow in a year | 4 |
| 13 | No deployment guide: how the phones reach the PC, HTTPS, Apache, Task Scheduler | The app only runs on a dev machine today | 5 ❓ |
| 14 | Restore from backup has never been rehearsed | An untested backup is a hope, not a backup | 5 |

---

## Phase 1: Close the holes and polish the edges

Goal: nothing a user can reach looks broken, unbranded, or lets them do damage. Small tasks, mostly independent.

### 1.1 Remove the leftover Breeze profile page — **blocker**

The Settings page replaced `/profile`, but the old routes and views are still there. `layouts/navigation.blade.php` isn't used by `layouts/app.blade.php`, so nothing links to `/profile` anymore, but anyone who types the URL gets a working **Delete Account** button.

- [x] Remove the `profile.edit`, `profile.update` and `profile.destroy` routes ([routes/web.php](../routes/web.php)).
- [x] Delete `ProfileController` and the whole `resources/views/profile/` folder. Only `profile/edit.blade.php` includes those partials; Settings has its own forms.
- [x] Delete `layouts/navigation.blade.php` if nothing includes it.
- [x] Update or remove `tests/Feature/ProfileTest.php`. Add a test that `GET /profile` is 404.

**Done when:** `/profile` returns 404, no test references it, and Settings still changes name, email and password.

### 1.2 Error pages

Laravel uses `resources/views/errors/{code}.blade.php` automatically when one exists. None exist yet.

- [x] Create one shared layout, `errors/layout.blade.php`. Make it **standalone**: no sidebar, no tab bar, no Alpine, no database calls. An error page must render even when the database is the thing that's broken. Use the built CSS, the canvas background, the logo, a title, one sentence, and one button.
- [x] `404.blade.php`: "Page not found" → button to Dashboard (or Login if signed out).
- [x] `403.blade.php`: "This page is for the owner only" → back to Dashboard. Use the exception message if one was given (`EnsureOwner` passes one).
- [x] `419.blade.php`: **the important one.** "Your session expired — log in again. Nothing was recorded." The wording must make clear the transaction did *not* go through, so staff re-enter it instead of assuming it saved.
- [x] `429.blade.php`: "Too many attempts. Wait a minute and try again."
- [x] `500.blade.php`: "Something went wrong. Nothing was recorded. Try again; if it keeps happening, tell the owner."
- [x] `503.blade.php`: "GTrack is being updated, back in a few minutes" (shown during `php artisan down`).
- [x] Mobile-first: test at 375px wide. Respect `.pb-safe`. Gray and blue only (red is for destructive actions, not for "you got lost").
- [x] Tests: one per code, asserting status and that the page contains its message (e.g. `$this->get('/nope')->assertNotFound()->assertSee('Page not found')`).

**Done when:** every code above shows a GTrack page in both light and dark themes, at phone and laptop widths.

### 1.3 Stop losing transactions to 419

A phone sits on the Dashboard; the session (120 min) expires; staff record a transaction → 419. The error page (1.2) explains it, but it's better to not hit it.

- [x] Picked **A** (D7). `GET /keep-alive` + ping in `resources/js/app.js`; it also pings when a locked phone wakes, and reloads to Login if the session already died.
- Options were:
  - **A.** Keep the session alive while the Dashboard is open: a tiny `GET` ping every 10 minutes from the layout (only when signed in). Simple, and matches how the counter actually works: the app stays open all day.
  - **B.** Raise `SESSION_LIFETIME` to a full shift (e.g. 720). Simpler, but a lost phone stays logged in longer.
- [x] Either way, keep the 419 page from 1.2 as the fallback.

**Done when:** a Dashboard left open for 3 hours still records a transaction.

### 1.4 Home page

- [x] Replace the `/` closure in [routes/web.php:17](../routes/web.php#L17) with a redirect: signed in → `dashboard`, signed out → `login`.
- [x] Delete `resources/views/welcome.blade.php`. Update `tests/Feature/ExampleTest.php`.

### 1.5 The "blank page that loads forever"

On 2026-12-09 MySQL froze (InnoDB stuck on an internal lock) and every page sat white for 15 minutes. The fix was restarting MySQL. The app should **fail fast and say so** instead of hanging.

- [x] Add PDO timeouts to the `mysql` connection in `config/database.php` (`PDO::ATTR_TIMEOUT` for connecting). Note: this doesn't cover a query that hangs after connecting. That's what the next item is for.
- [x] A stuck request becomes a 500 (→ the page from 1.2) instead of an endless spinner (the read timeout above; `max_execution_time` alone can't do it).
- [x] Root cause found: `mysqlnd.net_read_timeout` defaults to **86400s (a day)**, and `max_execution_time` can't interrupt a blocked read. Now capped at 30s for web requests (`DB_READ_TIMEOUT`, applied in `AppServiceProvider::register`); console commands keep the default.
- [ ] Note: `php artisan serve` handles **one request at a time** (`PHP_CLI_SERVER_WORKERS` doesn't work on Windows), so one stuck request still blocks every phone for up to 30s. Real fix is Apache in Phase 5.
- [x] Add "Page loads forever / blank white page" to README → Troubleshooting: check MySQL in XAMPP, restart it, check `C:\xampp\mysql\data\mysql_error.log`.

**Done when:** with MySQL stopped, opening the app shows the 500 page within ~30 seconds, not a blank screen.

### 1.6 Empty states

"Blank page" also covers lists with nothing in them. Check every list and give it one line of guidance instead of an empty box:

- [x] Dashboard before Start Day: says to start the day, with the button.
- [x] Dashboard, day started, no transactions yet.
- [x] History with no results for the current filters: say so, offer "Clear filters".
- [x] Balance page with no days yet.
- [x] Store, Capital, User Management with no rows.

(Several may already be done. Tick what's there; fix what isn't. Check both the desktop and mobile blocks.)

### 1.7 Remove dead email-verification wiring

`User` does not implement `MustVerifyEmail`, so the `verified` middleware never blocks anyone, and the `verify-email` routes can never be reached meaningfully.

- [x] Remove `'verified'` from the route groups in `routes/web.php`.
- [x] Remove the verification routes, controllers, `auth/verify-email.blade.php` and `EmailVerificationTest.php`.
- [x] Rationale for the record: the owner creates every account by hand, so there's no stranger to verify.

---

## Phase 2: Fixing money mistakes

Goal: when staff make a mistake, there's a correct, audited way to fix it, and End Day actually reconciles.

2.1 and 2.2 done 2026-12-09, 2.3 done 2026-12-13. Phase 2 is complete.

### 2.1 Void a transaction ✅ (D1: owner only, open day only)

The right fix for a wrong amount or type is **void + re-record**, never editing the money fields in place. Voiding reverses exactly the deltas the original applied (`Transaction::deltasFor()`), inside the same `DB::transaction()` + `Balance::locked()` pattern as recording.

- [x] Migration: `voided_at` (nullable dateTime), `voided_by` (FK users, nullOnDelete), `void_reason` (string 150) on `transactions`.
- [x] `TransactionController::void()`: lock the balance, reverse the deltas, set the void columns. Refuse if already voided. Refuse if the reversal would make a balance negative (same shortfall rule as recording).
- [x] A voided transaction **stays in History**, struck through with a "Voided" badge, and is **excluded** from totals, earnings, stat cards and PDF totals. Find every `sum(`/`count(` on transactions and add the filter. A `scopeCounted()` on the model is the clean way.
- [x] Its reference moves to `voided_reference`, so the corrected transaction can reuse it.
- [x] Tests: void each of the four scenarios returns both balances to where they were; double-void refused; voided rows excluded from every total.

### 2.2 End Day cash count (kulang / sobra) ✅ (D2: cash only, note optional)

- [x] End Day modal asks "Cash in drawer (counted)". Shows expected vs counted live, and the difference in amber if non-zero.
- [x] Migration: `counted_cash` (nullable decimal 14,2) on `daily_sessions`. Store expected (already `closing_cash_balance`) and counted side by side; the variance is derived, not stored.
- [x] Balance page and the sessions PDF show the variance per day. Auto-closed days have no count, so they show "not counted".
- [x] ~~GCash count~~: decided against (D2 = cash only).

### 2.3 Balance adjustments (owner only) ✅ (done 2026-12-13)

Corrections that aren't a transaction: a found ₱100, money missing, a fee GCash itself charged, a miscount. **Not** for top-ups or loans: those are capital entries, or puhunan / utang stop adding up, and the modal says so.

- [x] Owner-only route (`balance.adjustments.store`) + modal on the Balance page: account (cash/gcash), add/subtract, amount, **required reason**, live "₱3,000 → ₱3,100" preview.
- [x] Applies inside `DB::transaction()` with `Balance::locked()`; needs an open day; can't take a balance below zero.
- [x] `daily_session_id` on the table, so an adjustment belongs to a day and shows on that day's Balance row and in the Daily Balance PDF.
- [x] Never counted as earnings. `BalanceAdjustmentTest`.

---

### 2.4 Global search ✅ (added 2026-12-09)

- [x] Topbar search (desktop box, `/` to focus; phone icon → `/search`). `SearchController`.
- [x] Transactions by reference (voided too), mobile number typed any way, or amount, across every day; edit modal works from results.
- [x] Store sales by reference or note. Accounts by name / email, owner only.
- [x] `GlobalSearchTest`.

---

## Phase 3: Accounts and roles ✅ (done 2026-12-13)

### 3.1 Deactivate instead of delete ✅ (D3: deactivate)

- [x] Migration: `deactivated_at` (nullable dateTime) on `users`.
- [x] Login refuses a deactivated user with a clear message (only after the right password, so a guesser learns nothing). Deactivating deletes their sessions and rotates `remember_token`; `EnsureUserIsActive` (web middleware) signs out anyone still holding a session on their next request.
- [x] User Management: Deactivate / Reactivate (confirmed first); deactivated users shown greyed with a badge, Status filter. Global search labels them too.
- [x] History still shows their name on old transactions. That's the point of not deleting.

### 3.2 Change role ✅

- [x] Owner can promote staff → owner and demote owner → staff ("Make owner" / "Make staff", confirmed first).

### 3.3 Never zero owners ✅

- [x] Deactivating or demoting is refused if it would leave **no active owner**. The count and the write happen in one transaction with the owner rows locked, so two owners removing each other at once can't both succeed. `AccountAccessTest`.
- [x] An owner can't deactivate or demote themselves.

---

## Phase 4: Database hardening ✅ (done 2026-12-14)

Details and reasoning in [database.md → Gaps](database.md#gaps-and-planned-changes).

- [x] Index `transactions(created_at)`, and `(daily_session_id, type)` (replaces the old single-column index).
- [x] Foreign key `transactions.daily_session_id → daily_sessions.id`. No orphans in the live data first; restrict on delete.
- [x] Day filters are ranges (`FiltersByDay` trait: `createdOnDay` / `createdFromDay` / `createdUpToDay`), so the index is used. History and its PDF now share one scope, `Transaction::matchingFilters()`, instead of two copies.
- [x] D4: CHECK constraints on MySQL / MariaDB (amounts > 0, balances ≥ 0, capital kind / balance in list). Probed by hand on MariaDB: every bad row refused.
- [x] Server-side validation audit: every money field is now `decimal:0,2` (no `1e3`, no `100.555` rounded silently), mirrored live in each modal and in Start / End Day. Profile email stored lowercase. Unused `ProfileUpdateRequest` removed. `DatabaseHardeningTest`.
- [x] Export memory: not re-measured. The queries changed only in their date `where`, not in what they load.

---

## Phase 5: Go live

Everything needed to run GTrack for real at the shop, not on a dev laptop.

**D5 decided (2026-12-14): Oracle Cloud Always Free, never upgraded.** No card charge is possible on an un-upgraded account. The shop PC was ruled out because it isn't on all the time; paid VPS ruled out (no budget). The known risk is that Oracle reclaims an idle Always Free VM (CPU p95 < 20% over 7 days, and GTrack will look idle), so the plan is built to survive losing the server:

- [ ] Oracle account, home region **Singapore** (permanent). VM: Ubuntu 24.04, `VM.Standard.A1.Flex`, 1 OCPU / 6 GB (free cap is now 2 OCPU / 12 GB). SSH key auth only.
- [ ] **One setup script** (`deploy/setup.sh`): Nginx or Caddy (HTTPS), PHP-FPM 8.2, MariaDB, Composer, the app, cron for `schedule:run`. Goal: a fresh VM → working GTrack in ~30 minutes.
- [ ] **Nightly backup off the server** (Google Drive or similar), on top of the local `gtrack:backup`. A reclaimed VM must never mean lost data.
- [ ] **Restore drill:** build a second VM from the script + last backup once, before go-live, and time it.
- [ ] Public internet login: HTTPS only, `APP_DEBUG=false`, change the owner password that was shared in chat, strong passwords for every account.

The 5.1 notes below were written for the shop-PC option; keep the `.env` / optimize / DB-user items, replace the XAMPP / Task Scheduler items with their Linux equivalents.

### 5.1 Production setup (assuming D5 = shop PC on the shop Wi-Fi)

- [ ] Serve through **XAMPP Apache** (DocumentRoot → `public/`), not `php artisan serve`.
- [ ] `.env`: `APP_ENV=production`, `APP_DEBUG=false`, real `APP_URL`, `LOG_LEVEL=warning`, `SESSION_SECURE_COOKIE=true` once HTTPS is on.
- [ ] `composer install --no-dev --optimize-autoloader`, `npm run build`, `php artisan optimize`.
- [ ] Give MySQL `root` a password, and create a dedicated `gtrack` DB user with rights on the `gtrack` database only.
- [ ] Windows Task Scheduler → `php artisan schedule:run` every minute (README → Daily sessions has one line on it; expand it into step-by-step instructions there). Verify with a forgotten day: it auto-closes.
- [ ] Stop MySQL from being reachable from the network (bind to `127.0.0.1`). Only Apache needs it.
- [ ] Static IP / DHCP reservation for the PC so the phones' bookmark doesn't break.
- [ ] HTTPS on the LAN (see [security.md → Network](security.md#network-and-https)).

### 5.2 Backup drill

- [ ] Download a backup from Settings. On a second machine (or a fresh database), `migrate:fresh` without `--seed`, import, log in, and check balances and History match.
- [ ] Write the steps into README → Backup & restore, with the date it was last tested.
- [ ] Decide where off-PC copies live (USB / Google Drive) and how often. The nightly copy is on the same disk.

### 5.3 Go-live checklist

- [ ] [security.md → Go-live checklist](security.md#go-live-checklist) all ticked.
- [ ] Owner password changed from anything ever typed in a chat or a terminal.
- [ ] Opening balances entered on the first Start Day match the real wallet and drawer.
- [ ] One full real day recorded on paper **and** in GTrack in parallel, totals compared at End Day.

---

## Phase 6: Deferred (don't build unprompted)

- Installable iOS PWA. `viewport-fit=cover` and safe-area utilities are already in place.
- Per-staff tills (scoping `balances` and `daily_sessions` by user).
- Tindahan balance (cash sales).

---

## Open decisions

Fill in the answer and the date. Until a decision has an answer, its phase stays blocked.

| # | Question | Blocks | Answer |
|---|---|---|---|
| D1 | **Voiding.** Who can void: owner only, or staff for the current day only? After End Day, can a past day's transaction still be voided? Can the voided reference number be used again? | 2.1 | Owner (mama) only; open day only; reference reusable (2026-12-09) |
| D2 | **End Day count.** Does staff count the drawer at closing every day? Count GCash too (read from the app)? Is a variance just shown, or must staff type a note when it's not zero? | 2.2 | Counted every day; cash only; note optional (2026-12-09) |
| D3 | **Leaving staff.** Deactivate (recommended: keeps history) or allow real delete? | 3.1 | Deactivate (2026-12-13) |
| D4 | **DB CHECK constraints** (amount > 0, kind in list): add them, or rely on validation only? Recommended: add. | 4 | Add, plus a server-side validation audit (2026-12-14) |
| D5 | **Hosting.** Shop PC + Wi-Fi (current assumption), or a cloud host so the owner can check from anywhere? Cloud changes the security and backup sections a lot. | 5 | Oracle Always Free, not upgraded; off-server backups + setup script for the reclaim risk (2026-12-14) |
| D6 | **Fee at exactly ₱500.** Config charges ₱10; the owner's examples said ₱15. (Carried over from CLAUDE.md.) | — | ₱10, config already right (2026-12-13) |
| D7 | **Session length / keep-alive** (1.3). A or B? | 1.3 | A: keep-alive ping (2026-12-09) |
