# GTrack — Security

What GTrack protects, how, what's still open, and what must be true before it runs at the shop. Plan and phases: [implementation.md](implementation.md). Schema: [database.md](database.md).

_Last reviewed: 2026-12-09._

---

## Threat model: who we're actually defending against

GTrack is a money ledger for one shop. Being realistic about who could cause harm keeps effort in the right place:

| Who | Realistic risk | Main defence |
|---|---|---|
| **A staff member** | Records a fake or wrong transaction, deletes evidence, opens owner pages | Server-side role checks; money fields locked after recording; every row records `user_id`; (planned) voids instead of deletes |
| **Someone holding a phone left signed in** | Records transactions, sees balances | Session expiry; owner can reset the password, which signs that user out everywhere; "sign out other devices" |
| **Someone on the shop Wi-Fi** | Reads passwords and session cookies off plain HTTP | HTTPS (open gap, Phase 5) |
| **Someone with the PC or a backup file** | Reads all data, cracks password hashes | Backups owner-only; bcrypt; (planned) MySQL password, off-PC backup handling |
| **The internet** | Nothing, *as long as the app is only on the LAN*. Changes completely if D5 = cloud | Don't port-forward the PC |

Not in scope: nation-state attackers, GCash's own systems.

---

## What's in place

### Authentication
- Laravel Breeze login, **public registration removed**. Only the owner creates accounts (User Management).
- Passwords: bcrypt (`BCRYPT_ROUNDS=12`) via the `hashed` cast; minimum 8 characters (`Password::defaults()`). The strength bar is advice only.
- **Login throttle:** 5 failed attempts per email+IP, then a wait (`LoginRequest`).
- Forgot-password emails: one per email per 60s (`config/auth.php` throttle). Tokens expire in 60 min.
- Account-created email sends a reset link, so new staff choose their own password.
- **No password in the code.** The seeder reads `GTRACK_ADMIN_PASSWORD` or generates a random one and prints it once. The repo is on GitHub.

### Sessions
- Stored in the database, which makes these possible:
  - Owner resets a password → that user's sessions are deleted and `remember_token` rotated (signed out everywhere).
  - Settings → "Sign out other devices" (asks for the current password).
- Session ID regenerated on login; invalidated on logout.

### Authorization
- Two roles: `super_admin` (owner) and `admin` (staff).
- **Owner-only pages are enforced on the server** by the `owner` middleware (`EnsureOwner`, 403), not by hiding the nav link: Capital, User Management, shop settings, backup download, capital entries.
- An owner can't reset their own password from User Management (must use Settings, which asks for the current one).

### Money integrity
- The server recomputes the service charge. `StoreTransactionRequest` doesn't even accept one from the browser.
- All balance writes inside `DB::transaction()` with row locks; one open day enforced by a unique index.
- GCash reference numbers are unique (DB index + cross-table validation), so one transfer can't be recorded twice. A race past validation is caught (`UniqueConstraintViolationException`).
- After recording, only mobile / reference are editable. Type, amount, fee and `charge_paid_in` are not accepted by the update request.
- The record button disables while submitting (double tap).

### Web basics (Laravel defaults, keep them on)
- CSRF tokens on every form.
- Blade `{{ }}` escapes output. The only raw `{!! !!}` outside PDFs is in the email templates: the HTML one escapes with `e()` first, the text one is plain text.
- Eloquent / query builder with bindings everywhere. Search uses `like` with a bound value, capped at 50 characters.

### Data
- Backups include password hashes, so they're owner-only (route behind `owner`) and stored under `storage/app/private`, which isn't web-reachable.

---

## Gaps, ranked

### Blockers: fix before go-live

| # | Gap | Fix | Where |
|---|---|---|---|
| S1 ✅ | `/profile` let any user delete their own account, including the only owner. **Fixed 2026-12-09**: routes, controller and views removed | Removed | implementation 1.1 |
| S2 | **`APP_DEBUG=true`**. Any error shows a stack trace with file paths and config values | `APP_DEBUG=false`, `APP_ENV=production` on the shop PC | 5.1 |
| S3 | **Plain HTTP on the Wi-Fi.** Passwords and session cookies cross the network readable | HTTPS (below) + `SESSION_SECURE_COOKIE=true` | 5.1 |
| S4 | **MySQL `root` has no password** (XAMPP default) and may listen on the network | Set a root password; dedicated `gtrack` user; bind to `127.0.0.1` | 5.1 |
| S5 ✅ | **Nothing stops removing the last owner** (via deactivate/demote). **Fixed 2026-12-13**: self-removal refused, last-owner count checked under a lock | Guard in the controller + `AccountAccessTest` | 3.3 |

### Should fix

| # | Gap | Fix | Where |
|---|---|---|---|
| S6 | Leaving staff can only be hard-deleted, which erases who recorded what | Deactivate instead | 3.1 |
| S7 | No void trail: a wrong transaction can't be corrected openly, so the pressure is to fix it in the DB by hand, with no record | Void with reason + who + when | 2.1 |
| S8 ✅ | Session expires mid-shift → 419 → lost transaction. A usability problem, but it pushes people toward "remember me" forever | Keep-alive + clear 419 page | 1.2, 1.3 |
| S9 ✅ | `verified` middleware gives a false sense of protection (verification is off) | Remove it | 1.7 |
| S10 | Settings changes record only the last editor, not a history | Optional: a `settings_history` table, or a log line per change | later |
| S11 ✅ | Default 500 page can leak details while debug is on, and is off-brand when off | Custom error pages | 1.2 |

### Nice to have

- Security headers (`X-Frame-Options: DENY`, `X-Content-Type-Options: nosniff`, `Referrer-Policy: same-origin`) via a small middleware or Apache config.
- SweetAlert2 loads from a CDN. Pin the version and add an SRI `integrity` hash, or bundle it through Vite so the counter works without internet.
- Log failed logins and owner actions (password reset, settings change) to a dedicated log channel.

---

## Network and HTTPS

Assuming D5 = the shop PC on the shop Wi-Fi:

- The phones reach the PC by its LAN IP (e.g. `https://192.168.1.50`). Reserve that IP in the router.
- **Don't port-forward** the PC to the internet. If the owner needs access from outside, that's D5 (cloud), or a VPN like Tailscale, not an open port.
- HTTPS on a LAN: the simplest path that phones trust is **Tailscale** (gives a real certificate via `tailscale cert`) or **mkcert** (a local certificate authority you install once on each phone). Either way, configure Apache's SSL vhost in XAMPP to use it, then set `APP_URL=https://…` and `SESSION_SECURE_COOKIE=true`.
- Guest Wi-Fi for customers, if the router supports it, keeps customers' phones off the PC's network entirely.

---

## Secrets

| Secret | Lives in | Never |
|---|---|---|
| `APP_KEY` | `.env` | Committed. Rotating it logs everyone out and breaks encrypted data |
| DB password | `.env` | Committed |
| Gmail app password (`MAIL_PASSWORD`) | `.env` | Committed or pasted in chat. Use a Gmail **app password**, not the account password |
| `GTRACK_ADMIN_PASSWORD` | `.env`, only while seeding | Left there after the owner changes it. Remove it once used |
| Backup `.sql` files | `storage/app/private/backups`, owner's download | Emailed, committed, or left in Downloads on a shared PC |

`.env` is git-ignored. Check before every commit that it isn't staged.

A password that's ever been typed into a chat, a screenshot or a shared terminal counts as **known**. Change it before go-live.

---

## Go-live checklist

- [x] S1 fixed: `/profile` returns 404.
- [ ] `.env`: `APP_ENV=production`, `APP_DEBUG=false`, `LOG_LEVEL=warning`, real `APP_URL` with `https://`.
- [ ] `SESSION_SECURE_COOKIE=true`, HTTPS works on every staff phone without a warning.
- [ ] MySQL: root password set, app uses a `gtrack`-only user, MySQL not reachable from other devices (`bind-address=127.0.0.1`).
- [ ] phpMyAdmin restricted to localhost (XAMPP `httpd-xampp.conf` → `Require local`).
- [ ] Owner password changed and known only to the owner. `GTRACK_ADMIN_PASSWORD` removed from `.env`.
- [ ] Every staff account created by the owner; nobody shares an account (that's what makes `user_id` meaningful).
- [ ] No test or demo accounts left (`User Management` list reviewed).
- [ ] Router: no port forwarding to the PC.
- [ ] Backup downloaded and **restored once** on another database (implementation 5.2).
- [ ] Windows: the PC has a login password and locks when idle. Anyone at an unlocked PC has phpMyAdmin.

---

## When something goes wrong

- **A phone is lost / a staff member leaves:** User Management → reset their password (signs them out everywhere). If they've left for good: deactivate (signs them out on their next request, keeps their name on their records).
- **Owner password leaked:** change it in Settings, then "Sign out other devices".
- **Suspect a fake transaction:** History shows who recorded it and when. Check the GCash app for the reference number. Void it once Phase 2 exists, never edit the database by hand.
- **Backup file leaked:** treat every password in it as known. Reset all accounts' passwords.
