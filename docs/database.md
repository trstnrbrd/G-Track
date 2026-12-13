# GTrack — Database

Every table, what it's for, and the rules it must never break. For the plan that changes it, see [implementation.md](implementation.md). For the money model behind these tables, see [CLAUDE.md](../CLAUDE.md).

- **Production:** MySQL / MariaDB via XAMPP, database `gtrack`, timezone `Asia/Manila`.
- **Tests:** in-memory SQLite (`phpunit.xml`). Every migration must run on both.

---

## Map

```
users ─┬─< transactions >── daily_sessions (no FK yet, see gaps)
       ├─< daily_sessions
       ├─< store_sales >──── daily_sessions
       ├─< capital_entries >─ daily_sessions (nullable)
       ├─< balance_adjustments >── daily_sessions (nullable)
       └─< settings.updated_by

balances        single row: the live till
```

`─<` = one-to-many. Every `user_id` is `nullOnDelete`: deleting a user keeps their rows but forgets who recorded them. That's why the app never deletes users: leaving staff are deactivated (`deactivated_at`, Phase 3).

---

## Business tables

### `balances`

The live till. **Exactly one row**, created by the seeder (`Balance::current()`).

| Column | Type | Notes |
|---|---|---|
| `gcash_balance` | decimal(14,2) | The shop's GCash wallet |
| `cash_balance` | decimal(14,2) | Physical cash in the GCash drawer |

Invariants:
- Only written inside `DB::transaction()` after `Balance::locked()` (`lockForUpdate`). Two phones recording at once must queue, not overwrite each other.
- Never negative: recording, store sales and capital moves are refused when the balance can't cover them.
- Start Day **overwrites** both with the counted opening amounts. End Day zeroes cash (config `end_day_resets`); GCash carries over.

### `daily_sessions`

One business day. Everything that moves money needs an open one.

| Column | Type | Notes |
|---|---|---|
| `user_id` | FK users | Who started the day |
| `opening_gcash_balance`, `opening_cash_balance` | decimal(14,2) | Typed in at Start Day |
| `closing_gcash_balance`, `closing_cash_balance` | decimal(14,2) null | System's expected figures at End Day |
| `counted_cash` | decimal(14,2) null | The drawer as counted at End Day. NULL = not counted (auto-closed / before 2026-12-09) |
| `count_note` | string(150) null | Optional explanation of a difference |
| `status` | enum active/closed | |
| `active_guard` | tinyint null, **unique** | `1` while open, `NULL` once closed |
| `auto_closed` | bool | Closed by the scheduler, never counted by hand |
| `started_at`, `ended_at` | **dateTime** | Not `timestamp`: MySQL adds `ON UPDATE` to the first NOT NULL timestamp |

Invariants:
- **At most one open day**, enforced by the unique `active_guard`. Row locks can't do it alone: before the first session exists there's no row to lock.
- Always close through `DailySession::close()`, which releases the guard. Setting `status = closed` directly leaves the guard held and blocks every future Start Day.

### `transactions`

One cash in or cash out at the counter.

| Column | Type | Notes |
|---|---|---|
| `daily_session_id` | FK daily_sessions (restrict) | Indexed with `type` as `(daily_session_id, type)` |
| `user_id` | FK users, nullOnDelete | Who recorded it |
| `type` | enum cash_in / cash_out | |
| `amount` | decimal(12,2), CHECK > 0 | Never shown with a +/− sign |
| `service_charge` | decimal(8,2), CHECK ≥ 0 | Computed by the server from the brackets **at the time**. Stored, so rate changes don't rewrite history |
| `charge_paid_in` | enum cash / gcash | Which balance the fee landed in. See the four-scenario table in CLAUDE.md |
| `reference_number` | string null, **unique** | One GCash reference = one real transfer. Also unique against `store_sales` (checked in validation) |
| `mobile_number` | string null | |
| `voided_at`, `voided_by`, `void_reason` | null unless voided | Who voided it, when, why (owner only, open day only) |
| `voided_reference` | string null | A voided row's reference moves here, freeing it for the corrected transaction |

Invariants:
- Balance effect = `Transaction::deltasFor()`, mirrored in JS in `partials/transaction-modal.blade.php`. Change both or neither.
- After recording, **only `mobile_number` and `reference_number` may change.** Money fields decided how the balances moved.
- Multiple `NULL` references are allowed by the unique index (cash-ins often have none).
- **Every sum / count goes through `Transaction::counted()`** (excludes voided). Lists show voided rows struck through.

### `store_sales`

A store item paid with GCash: wallet +amount, drawer cash −amount, no fee. Kept apart so it never touches cash in/out totals, earnings, History or PDFs.

| Column | Type | Notes |
|---|---|---|
| `daily_session_id` | FK daily_sessions | Required: needs an open day |
| `user_id` | FK users, nullOnDelete | |
| `amount` | decimal(12,2) | |
| `reference_number` | string(50) null, unique | |
| `note` | string(100) null | |

### `capital_entries`

The puhunan / utang ledger. Owner only.

| Column | Type | Notes |
|---|---|---|
| `daily_session_id` | FK null | Null for bookkeeping entries written after End Day |
| `user_id` | FK users, nullOnDelete | |
| `kind` | string(10), indexed | `borrow` / `repay` / `capital` (model constants, not a DB enum) |
| `amount` | decimal(12,2) | |
| `balance` | string(10) null | Which balance physically moved: `cash`, `gcash`, or `NULL` = nothing moved |
| `purpose` | string(20) null | `grocery` / `kuryente` / `tubig` / `iba` |
| `note` | string(100) null | |

Derived, never stored: puhunan = Σ capital; utang = Σ borrow − Σ repay. Can't repay more than is owed.

### `balance_adjustments`

Owner-only corrections to one balance (found / missing money, a GCash fee, a miscount), always with a reason. Written by `BalanceAdjustmentController`, shown per day on the Balance page and in the Daily Balance PDF. Never earnings. Top-ups and loans are `capital_entries`, not this.

| Column | Type |
|---|---|
| `daily_session_id` | FK daily_sessions, nullable (rows before 2026-12-13 have none) |
| `user_id` | FK users, nullOnDelete |
| `account` | enum gcash / cash |
| `direction` | enum add / subtract |
| `amount` | decimal(12,2) |
| `reason` | string, required |

### `settings`

The owner's overrides of `config/gtrack.php`. Key/value, `value` is JSON.

| Key | Meaning |
|---|---|
| `service_charge_brackets` | Fee table |
| `quick_amounts` | Amount buttons in the modal |
| `auto_close_after_hours` | Scheduler cutoff |
| `last_backup` | When the last backup ran |

- **Deleting a row restores the default.** Read only through `App\Support\ShopSettings`, which also ignores a stored value that fails validation.
- `updated_by` records who changed it last (not a full history).

### `users`

| Column | Notes |
|---|---|
| `role` | enum `super_admin` (owner) / `admin` (staff). Constants `User::ROLE_OWNER` / `ROLE_STAFF` |
| `password` | bcrypt, via the `hashed` cast |
| `email_verified_at` | Unused: verification is off (implementation.md 1.7) |
| `deactivated_at` | dateTime null. Set = can't log in, signed out on next request. Never delete a user; deactivate (D3). `User::active()` scope |

---

## Framework tables

`sessions` (login sessions; `SESSION_DRIVER=database`, which is what makes "sign out other devices" and "reset password signs them out" possible), `password_reset_tokens`, `cache` / `cache_locks` (`CACHE_STORE=database`; also used by the login rate limiter), `jobs` / `job_batches` / `failed_jobs`.

Because sessions and cache live in MySQL, **if MySQL hangs, every page hangs**, even the login page. See [Troubleshooting](#troubleshooting-mysql).

---

## Rules for writing migrations

1. **Never edit a migration that has run on the shop's database.** Add a new one.
2. NOT NULL date columns: `dateTime()`, never `timestamp()`.
3. MySQL-only SQL must check `DB::getDriverName() === 'mysql'`, or the SQLite test suite breaks.
4. Money is `decimal`, never `float`/`double`. In PHP, `decimal` casts come back as **strings**: `(float)` and `round(..., 2)` before arithmetic.
5. Every new `user_id` is `nullOnDelete`. Every new money-moving table gets `daily_session_id`.
6. A new unique GCash reference column must also be checked against the other tables that hold references (`transactions`, `store_sales`).
7. Write `down()` so `migrate:rollback` works, and run the full suite before committing.
8. Test fixtures need unique references: `'REF-'.uniqid()`.

---

## Gaps and planned changes

Ranked. Phase numbers refer to [implementation.md](implementation.md).

| # | Gap | Risk | Fix | Phase |
|---|---|---|---|---|
| 1 ✅ | No way to void a wrong transaction | Done 2026-12-09 | void columns on `transactions` | 2.1 |
| 2 ✅ | No hand count at End Day | Done 2026-12-09 | `counted_cash`, `count_note` on `daily_sessions` | 2.2 |
| 3 ✅ | `balance_adjustments` unused, no `daily_session_id` | Done 2026-12-13 | `daily_session_id` + UI | 2.3 |
| 4 ✅ | Users can only be hard-deleted | Done 2026-12-13 | `deactivated_at` on `users` | 3.1 |
| 5 ✅ | `transactions.daily_session_id` has no FK | Done 2026-12-14 | FK, restrict | 4 |
| 6 ✅ | No index on `transactions.created_at`; History uses `whereDate()` | Done 2026-12-14 | Index + `FiltersByDay` ranges | 4 |
| 7 ✅ | `capital_entries.kind/balance/purpose` are free strings; no CHECK on `amount > 0` | Done 2026-12-14 (purpose left out on purpose) | CHECK constraints (D4) | 4 |

### CHECK constraints (D4)

Added by `2026_12_14_000002_add_check_constraints`, **MySQL / MariaDB only**. SQLite can't add a CHECK to an existing table, so the test suite runs without them. Validation is still the first line and gives the friendly message; a CHECK violation is a 500, meaning a bug or a bypass.

| Table | Rule |
|---|---|
| `transactions` | `amount > 0`, `service_charge >= 0` |
| `store_sales`, `balance_adjustments` | `amount > 0` |
| `capital_entries` | `amount > 0`; `kind` in borrow / repay / capital; `balance` null or cash / gcash. **Not** `purpose`: it's a label, and a CHECK would need a migration every time a purpose is added |
| `balances` | both balances `>= 0` (every write path already refuses a shortfall) |
| `daily_sessions` | opening, closing and `counted_cash` `>= 0` (or null) |

Adding a value to `capital_entries.kind` or a new balance name means a migration that drops and re-adds that constraint.
| 8 | `balances` single-row isn't enforced by the schema | A second row would split the till | Low risk; `Balance::current()` always uses the first. Leave it, documented here | — |

---

## Backup and restore

- **Nightly:** `gtrack:backup` at 23:30, plain SQL written by PHP (`App\Support\DatabaseBackup`, no `mysqldump` needed), newest 14 kept in `storage/app/private/backups`.
- **On demand:** Settings → Backup (owner only) downloads the same SQL.
- **Contains `users` with password hashes.** Treat every backup file like a password list: owner only, never email it, never commit it.
- **Restore:** `php artisan migrate:fresh` (**without** `--seed`), then import the file (phpMyAdmin → Import, or `mysql -u root gtrack < file.sql`). Then log in and check balances and the last day in History.
- The nightly copy is on the same disk as the database. It survives a broken database, not a dead PC. Off-PC copies are a Phase 5.2 decision.

---

## Troubleshooting MySQL

**Every page loads forever / white screen.** Seen 2026-12-09: MariaDB's InnoDB stuck on an internal lock (`DICT_SYS` in `mysql_error.log`), and every query sat at "Opening tables".

1. Check with `C:\xampp\mysql\bin\mysql.exe -u root -e "SHOW FULL PROCESSLIST;"`. Many queries with large `Time` values in "Opening tables" = this problem.
2. XAMPP → MySQL → **Stop**. If it won't stop in ~30s, Task Manager → `mysqld.exe` → End task.
3. **Start** it again and refresh.
4. Anything typed during the hang (a tinker command, a form) didn't save. Redo it.
5. If it happens again soon after, read `C:\xampp\mysql\data\mysql_error.log` from the top of the last start, and take a backup before anything else.

**"Table doesn't exist" after a XAMPP update:** XAMPP replaced the `data` folder. Restore from the newest backup.
