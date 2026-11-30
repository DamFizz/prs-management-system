# PRS Management System

Organization management for PRS: member accounts, GPS punch card with ponteng detection, orientation tentative, payments with receipt verification, and Telegram notifications for the finance team.

Built on the same stack as Sistem Syarikat (SEMS): **Laravel 13 · PHP 8.4+ · Blade + Tailwind CSS 4 + Alpine.js · Vite**, with `spatie/laravel-permission` for roles and permissions.

- Phase 1 analysis & design decisions: [docs/PHASE-1-ANALYSIS-AND-PLAN.md](docs/PHASE-1-ANALYSIS-AND-PLAN.md)
- Free deployment guide (Render + Neon + cron-job.org): [docs/DEPLOYMENT.md](docs/DEPLOYMENT.md)
- Weekly encrypted database backups & restore: [docs/BACKUP.md](docs/BACKUP.md)

## Modules

| Module | Who | What |
|---|---|---|
| Accounts | Everyone | Self-registration (always Facilitator), login, logout, password reset by email, forced password change for seeded/reset accounts |
| Members | Admin manages; Teachers/MT view | Approve, suspend, deactivate, reset passwords, change roles, grant extra permissions |
| Roles & permissions | Admin | Edit what each role can do; per-person extra permissions; rank protection |
| Punch card | Facilitators clock in/out; Admin/Teacher/MT activate | GPS geofence, accuracy check, live monitor, roll call, cumulative ponteng threshold, signal-loss handling, spoofing flags, incident review, CSV reports |
| Tentative | Everyone views; Teachers/Admin manage | Programs, day-by-day timeline, drag/up-down reorder, Now/Next highlight |
| Payments | Facilitators pay; finance team verifies | Categories, QR display + Save QR, receipt upload (JPG/PNG/PDF), approve/reject with reason, remarks, summaries, CSV export |
| Telegram | Admin + MT finance team (Afrina, Adam, Nizarif) | One-time-code linking, payment notifications |
| Notifications | Everyone | In-app, phone push (PWA), Telegram — channels per event configurable in Settings |

## Initial accounts

Created by the seeder (safe to run repeatedly — it never overwrites changes):

- Admin: `ADMIN_EMAIL` / `ADMIN_PASSWORD` from the environment
- Teachers: Cikgu Amzar, Cikgu Fatin, Cikgu Izzati
- MT: Afrina, Aina, Amnan, Adam, Nizarif, Halisha, Aiman — **Afrina, Adam and Nizarif** also get the finance + Telegram permissions

Emails are `<name>@prs.local` placeholders (e.g. `afrina@prs.local`). In production they get random passwords: the admin opens **Members → person → Reset password** to give each one a temporary password, and changes their email to the real one. Everyone must set their own password at first login.

## Local development (WAMP / Windows)

Requirements: PHP 8.4+ (WAMP's PHP 8.5 works), Composer, Node 20+.

```powershell
composer install
npm install
copy .env.example .env
php artisan key:generate
php artisan migrate --seed
php artisan db:seed --class=DemoSeeder   # optional sample data
npm run build
php artisan serve
```

The default `.env` uses SQLite (`database/database.sqlite`), so no database server is needed. Set `SEED_DEFAULT_PASSWORD` in `.env` *before* seeding to give every seeded account a known local password.

Useful commands:

| Command | Purpose |
|---|---|
| `php artisan test` | Run the test suite (49 feature tests) |
| `php artisan prs:secrets` | Generate APP_KEY, CRON_TOKEN, Telegram webhook secret, VAPID keys for production |
| `php artisan prs:tick` | Run the attendance sweep / payment reminder / cleanup once |
| `php artisan schedule:work` | Run that every minute locally |
| `php artisan prs:telegram-poll` | Receive Telegram messages locally without a public URL |
| `php artisan prs:telegram-webhook` | Register the Telegram webhook (production) |

> On Windows, generating VAPID keys needs OpenSSL's config: `$env:OPENSSL_CONF="C:\wamp64\bin\php\php8.5.11\extras\ssl\openssl.cnf"` before `php artisan prs:vapid`.

## How GPS attendance works (and its limits)

- GPS is computed by the phone (satellites) — **no Wi-Fi verification is used anywhere**. Internet (mobile data or any Wi-Fi) is only needed to send readings; offline readings are queued on the phone and sent later.
- Clock-in requires location permission, GPS accuracy better than the location's limit (default ±50 m) and being inside the geofence (default 50 m).
- While clocked in, the open punch card page sends a location heartbeat every 60 s. A reading counts as **outside** only when it is outside even after allowing for its GPS error, or when two "probably outside" readings come in a row — so GPS drift doesn't create false absences.
- Absences **add up** over the session. Only when the total reaches the threshold (default 20 min) is a *suspected ponteng* incident created and teachers/MT notified. Leaving briefly never notifies anyone.
- **A web app cannot read GPS while the phone is locked or the browser is in the background** (this is a browser/OS restriction, also true for installed PWAs). PRS therefore treats silence as **"signal lost"**, never as ponteng; long gaps are shown for review, and staff can send a **roll call** (push notification asking everyone to confirm location within 5 min). If the last known position was outside, the absence keeps counting while the phone is silent.
- Suspicious data (impossible speed, frozen coordinates, unrealistic accuracy, device change, one phone used by two people) is flagged for review. A browser cannot fully prove a location is genuine, so these are flags, not automatic penalties.
- For true background geofencing, the next step is wrapping this app with Capacitor for Android and adding a native background-location plugin — the server API stays the same.

## Security notes

- All permissions are checked on the server (route middleware + controller checks); the menu only hides what you can't use.
- Passwords are hashed (bcrypt); login and registration are rate-limited; sessions are regenerated on login.
- Receipts and QR images are stored privately in the database and only streamed to authorised users (never public URLs); images are re-encoded on upload, PDFs are validated.
- Telegram bot token, webhook secret, VAPID keys and the cron token live only in environment variables.
- Every important action is written to the audit log.
