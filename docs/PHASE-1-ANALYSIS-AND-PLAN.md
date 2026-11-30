# PRS Management System — Phase 1: Analysis & Plan

Date: 29 Nov 2026 · Status: **awaiting approval before Phase 2**

---

## 1. Findings: Sistem Syarikat (SEMS)

Located at `C:\wamp64\www\SistemSyarikat`. Internally it is **SEMS — Smart Employee Management System** (final year project): attendance, payroll, leave, overtime, helpdesk, announcements, reports.

### 1.1 Architecture & stack

| Layer | What SEMS uses |
|---|---|
| Backend | Laravel 13, PHP 8.4+ (runs on WAMP PHP 8.5) |
| Frontend | Server-rendered Blade + Tailwind CSS + Alpine.js, built with Vite |
| Database | MySQL (InnoDB forced in config), Eloquent models + migrations + seeders |
| Auth | Laravel Breeze (session cookie), login / logout / forgot + reset password, email verification |
| Files | Uploads stored **inside the database** (`stored_files`, base64) so they survive redeploys on hosts with an ephemeral disk; served only through authorised routes |
| PWA | `manifest.webmanifest` + a no-cache service worker (only so phones offer "Install app") |
| Deploy | Nixpacks (Railway). Start command runs migrate, seed, cache config/routes/views, `artisan serve` |
| Tests | PHPUnit feature tests (attendance flow, roles, pages, payroll, etc.) |

Code layout: controllers grouped by role (`SuperAdmin/`, `HRAdmin/`, `Manager/`, `Employee/`, `Technician/`), business rules in `app/Services/*Service.php`, form validation in `app/Http/Requests/`, routes split per role in `routes/modules/*.php`.

### 1.2 Frontend ↔ backend communication
No separate API. Pages are rendered by Laravel; interactive parts are Alpine.js components that call Laravel routes with `fetch()` (JSON, same-origin session cookie + `X-CSRF-TOKEN`). Validation errors come back as Laravel's standard 422 JSON and are shown inline.

### 1.3 Authentication & registration
- Login, logout, password reset, email verification (Breeze).
- **No self-registration** — HR creates employee accounts. PRS needs a new public registration flow.
- `users.last_login_at`, avatar stored in DB, "forget this device" on the login page.

### 1.4 Roles & permissions
- A single `users.role` string: `super_admin`, `hr_admin`, `manager`, `technician`, `employee`.
- Route groups protected by a `role:` middleware (`EnsureUserHasRole`); checks happen server-side.
- Sidebar menu built per role in `app/Support/Navigation.php`.
- **Limitation for PRS:** there are no granular permissions. PRS needs "MT, but only Afrina/Adam/Nizarif get finance + Telegram", which a single role column cannot express cleanly.

### 1.5 Database (main relationships)
`users` 1–1 `employees` → `offices`, `departments`, `shifts` (via `employee_shifts`) · `employees` 1–N `attendance` (one row per employee per day, unique `employee_id + attendance_date`) · `attendance` 1–N `attendance_photos` (selfies in DB) · plus leave, overtime, payroll, tickets, announcements, `notifications`, `audit_logs`, `settings` (key/value), `stored_files`.

### 1.6 Punch card implementation (the part you asked about)

Flow on the phone (`employee/attendance/index.blade.php`, Alpine component):

1. Page polls `/attendance/status` to detect whether the phone is on the **office Wi-Fi** (public IP allow-list, joined by tapping an NFC tag).
2. User taps Clock In → `POST /attendance/begin`. Server issues a **single-use 64-char challenge**, stored hashed in the session, bound to the action and IP, expires in 180 s.
3. Phone opens the front camera for a **live selfie**, then calls `getCurrentPosition({ enableHighAccuracy: true, timeout: 15000, maximumAge: 0 })`.
4. `POST /attendance/clock-in` with challenge + latitude/longitude/accuracy + selfie.

Server side (`AttendanceService`):
- Consumes the challenge (prevents replay/forged requests).
- Wi-Fi IP check, work-hour law checks (consecutive days, weekly limit, rest day).
- **Geofence**: Haversine distance to the office, compare with `allowed_radius_meters`. Rejects GPS accuracy worse than **±500 m**, flags worse than **±100 m**.
- Selfie validation (real image, minimum size, SHA-256 hash must never have been used before).
- **Device fingerprint**: random long-lived cookie, stored hashed. First device gets registered; flags *unrecognised device*, *same device used by another employee today* (buddy punching), *clock-out from a different device*.
- Saves the record with `is_flagged` + `flag_reasons` (JSON list). HR reviews flagged records. Everything audited (`AuditLog::record`). Routes are rate-limited.

Important observation: **SEMS only checks location at the moment of clock-in/clock-out.** It has no continuous monitoring, no "punch card on/off" switch and no absence/ponteng logic. Those are new for PRS.

### 1.7 UI/UX
Sidebar (desktop) + topbar + bottom tab dock (phone), shared Blade components (`stat-card`, `status-badge`, `status-tabs`, `modal`, `icon`, `lightbox`), custom error pages, role-specific dashboards.

### 1.8 Reuse decision

| Reuse almost as-is | Adapt | Drop |
|---|---|---|
| Laravel 13 + Blade + Tailwind + Alpine + Vite stack | Attendance service → session-based, adds continuous monitoring | Office Wi-Fi / IP / NFC verification (you asked for GPS only) |
| Breeze auth (login, logout, reset) | Navigation per **permission** instead of per role | Payroll, leave, overtime, shifts, helpdesk, work-hour law rules |
| Challenge-nonce clock-in flow | Device fingerprint + buddy-punch flags | Selfie (optional later, see §9) |
| Haversine geofence + GPS accuracy limits | Dashboards per PRS role | Departments / offices |
| `stored_files` (files in DB, private routes) | Notifications → Laravel notifications + Telegram channel | |
| `AuditLog`, `Setting`, role middleware, PWA files, error pages, deploy recipe | Layout + components restyled to the PRS palette | |

---

## 2. Proposed stack & FREE hosting

**Stack (same as SEMS for consistency):** Laravel 13 · PHP 8.4+ · Blade + Tailwind + Alpine · Vite · `spatie/laravel-permission` for roles + granular permissions · timezone `Asia/Kuala_Lumpur`.

### Free hosting recommendation

| Need | Free option | Notes |
|---|---|---|
| App server | **Render — Free Web Service (Docker)** | HTTPS included (required for GPS + camera). Sleeps after 15 min with no traffic, ~1 min to wake. 750 free instance-hours/month (enough for one app 24/7). Disk is wiped on restart → files go in the DB (SEMS pattern). |
| Database | **Neon Postgres — Free** | Always free, no card: 1 GB storage per project, 100 compute-hours/month, scales to zero after 5 min idle. Laravel supports Postgres natively. |
| Alt. database | TiDB Cloud Starter (MySQL-compatible) | Free tier, more storage. Pick this if you prefer MySQL. *Aiven's free MySQL is being shut down (Dec 2026) — avoid.* |
| Keep-awake + timed checks | **cron-job.org** (free) | Pings `/up` (no DB hit) during daytime so users don't wait for wake-up; calls a secret `/cron/tick` every 1–2 min **only during program hours** to run the ponteng sweep. |
| Email (password reset) | Gmail SMTP with an App Password, or Brevo free | Needed only for "forgot password". Admin can also reset passwords manually. |
| Telegram | Bot API | Free. |
| Web push (PWA alerts) | VAPID keys | Free, generated once. |

Realistic limits of the free setup: first visit after idle waits ~1 minute; 1 GB DB means receipts must be compressed (images resized in the browser to ~1600 px JPEG; PDFs capped at 2 MB) — that fits several thousand receipts. No background queue worker on free Render, so Telegram messages are sent right after the HTTP response (with logging + retry on the next tick). If PRS grows, upgrade is a config change, not a rewrite.

Local development stays on your WAMP machine. The code will be kept database-neutral and tested against both MySQL (local) and Postgres (production).

---

## 3. Roles & permissions

Roles: `admin`, `teacher`, `mt`, `facilitator`. Permissions are strings attached to roles; **extra permissions can be granted to individual users** (this is how Afrina, Adam and Nizarif get finance access — by permission, never by hard-coded names). Every check runs on the server (route middleware + policies); the menu only hides what you can't use.

| Permission | Admin | Teacher | MT | MT-Finance (Afrina, Adam, Nizarif) | Facilitator |
|---|:-:|:-:|:-:|:-:|:-:|
| dashboard.view | ✔ | ✔ | ✔ | ✔ | ✔ (own) |
| users.view (member info) | ✔ | ✔ | ✔ | ✔ | — |
| users.manage (approve/suspend/deactivate facilitators) | ✔ | — | — | — | — |
| users.manage_staff (teachers, MT, roles, permissions) | ✔ | — | — | — | — |
| attendance.toggle (activate / end punch card) | ✔ | ✔ | ✔ | ✔ | — |
| attendance.punch (clock in/out) | — | — | — | — | ✔ |
| attendance.monitor (live board, records, history) | ✔ | ✔ | ✔ | ✔ | — |
| attendance.incidents.view | ✔ | ✔ | ✔ | ✔ | — |
| attendance.incidents.review (confirm/dismiss) | ✔ | ✔ | — | — | — |
| attendance.locations.manage (set hall + radius) | ✔ | ✔ | — | — | — |
| tentative.view | ✔ | ✔ | ✔ | ✔ | ✔ |
| tentative.manage (add/edit/reorder/delete) | ✔ | ✔ | — | — | — |
| payments.submit | — | — | — | — | ✔ |
| payments.view (records + proofs) | ✔ | ✔ | ✔ | ✔ | own only |
| payments.verify (approve/reject + remarks) | ✔ | ✔ | — | ✔ | — |
| payments.manage (categories, amounts, QR, export) | ✔ | ✔ | — | ✔ | — |
| telegram.link (receive bot notifications) | ✔ | ✔ | — | ✔ | — |
| reports.view | ✔ | ✔ | ✔ (attendance/program) | ✔ (+finance) | — |
| settings.manage, audit.view | ✔ | — | — | — | — |

Rules enforced in code:
- Registration always creates `facilitator`; the role field is never read from the request.
- **Rank protection:** each role has a level (admin 100, teacher 80, mt 50, facilitator 10). A decision (payment verification, incident review) records the verifier's level; a lower level cannot overturn it. So MT-Finance can't override a teacher's decision.
- MT can't edit teachers/admins or system settings; nobody below admin can hard-delete records (soft deletes + audit log).

---

## 4. Database schema (initial)

```
users                 id, name, email (unique), password (bcrypt), status [active|pending|suspended|deactivated],
                      phone?, must_change_password, last_login_at, device_hash?, timestamps, deleted_at
roles / permissions / model_has_roles / model_has_permissions / role_has_permissions   (spatie)

attendance_locations  id, name, latitude, longitude, radius_m (default 50), max_accuracy_m (default 50),
                      created_by, timestamps
attendance_sessions   id, title, location_id, program_id?, status [active|ended], started_by, started_at,
                      ended_by?, ended_at?, absence_threshold_min (snapshot, default 20),
                      heartbeat_interval_s (default 60), signal_grace_min (default 5), timestamps
attendance_records    id, session_id, user_id (unique per session), clock_in_at, clock_in_lat/lng/accuracy/distance,
                      clock_out_at?, clock_out_lat/lng/accuracy/distance, state [present|outside|temporary_absence|
                      suspected_ponteng|returned|signal_lost|clocked_out], last_ping_at, last_inside_at,
                      outside_seconds_total, unverified_seconds_total, device_hash, is_flagged, flag_reasons(json)
location_pings        id, record_id, device_time, received_at, lat, lng, accuracy_m, distance_m,
                      zone [inside|outside|uncertain], source [clock_in|heartbeat|roll_call|clock_out], flags(json)
absence_periods       id, record_id, kind [outside|signal_lost], started_at, ended_at?, seconds,
                      start_ping_id, end_ping_id?
attendance_incidents  id, session_id, record_id, user_id, type [suspected_ponteng|suspicious_gps|long_signal_loss],
                      detected_at, absence_seconds, status [open|confirmed|dismissed], reviewed_by?, reviewer_level?,
                      reviewed_at?, review_note?
roll_calls            id, session_id, issued_by, issued_at, deadline_at
roll_call_responses   id, roll_call_id, record_id, ping_id?, responded_at?, result [inside|outside|no_response]

programs              id, title, description?, start_date, end_date, venue, status [draft|published], created_by
program_activities    id, program_id, date, start_time, end_time, name, description?, venue?, person_in_charge,
                      notes?, sort_order, timestamps

payment_categories    id, name, description?, amount (decimal 10,2), qr_file_id?, is_active, due_date?, created_by
payment_submissions   id, user_id, category_id, amount (snapshot), reference?, receipt_file_id, submitted_at,
                      status [pending|approved|rejected], verified_by?, verifier_level?, verified_at?,
                      rejection_reason?, internal_remarks?, timestamps
                      ("Unpaid" = no pending/approved submission for an active category — derived, not stored)

telegram_links        id, user_id (unique), chat_id, telegram_username?, linked_at
telegram_link_codes   id, user_id, code_hash, expires_at, used_at?
notification_settings id, event_key, channel [database|telegram|push], enabled      (new events = new rows, no code change)
push_subscriptions    id, user_id, endpoint, keys(json)

notifications (Laravel database notifications) · audit_logs · settings · stored_files · sessions · cache · jobs
```

---

## 5. Attendance design (GPS, monitoring, ponteng)

### 5.1 What a web app can and cannot do — honest version

| Situation | Web app (browser / PWA) |
|---|---|
| Page open, screen on | ✅ `watchPosition` works, can send GPS every ~60 s |
| User switches to another app / tab hidden | ⚠️ Android Chrome throttles then stops; iOS stops |
| Phone locked | ❌ No GPS from a web page on iOS or Android |
| Service worker (PWA) in background | ❌ Service workers have **no access to geolocation** |
| Push notification to the phone | ✅ Works (Android; iOS 16.4+ when installed to Home Screen) — can ask the user to reopen and confirm |
| True background geofencing | Only a **native app** (e.g. Capacitor wrapper with a background-geolocation plugin). Android APK can be shared free; iOS needs Apple's paid developer account. |

So: **continuous background monitoring is not reliable on a normal web app.** The design below works within those limits instead of pretending.

Internet vs GPS: GPS location is computed by the phone itself (satellites — no Wi-Fi needed). Internet (mobile data or any Wi-Fi) is only needed to **send** the reading to the server. No Wi-Fi SSID/IP checks are used anywhere.

### 5.2 Punch card on/off
- Default **Inactive**. Admin/Teacher/MT press "Activate punch card", choose the location (hall) and optional program → creates an `attendance_session`.
- Status banner for everyone: **Inactive** · **Active – clock in now** · **Monitoring (N present, N outside)**.
- "End session" auto-clocks-out anyone still in (marked *auto clock-out*). Location is only collected while a session is active and the user is clocked in.

### 5.3 Clock in / out (adapted from SEMS)
`begin` → single-use challenge (SEMS) → GPS with high accuracy → server checks: session active, permission granted, accuracy ≤ location's `max_accuracy_m` (default 50 m; worse = "move to open area and retry"), distance ≤ radius (+ accuracy buffer rule below), device fingerprint flags (SEMS). Permission denied → cannot clock in, with instructions to enable location.

Zone rule per reading (avoids false alarms from GPS drift):
- **inside**: distance ≤ radius
- **outside**: distance − accuracy > radius (definitely out, even counting the error margin)
- **uncertain**: everything else, or accuracy worse than the limit → never counted as absence

### 5.4 Monitoring loop
While clocked in, the punch card page uses `watchPosition` + a 60 s heartbeat; a **Screen Wake Lock** keeps the screen on when the phone is placed on the table (optional toggle). Each heartbeat is stored in `location_pings` (the verification log).

Server state machine per facilitator:

```
present ──outside reading──▶ outside (absence period opens at first confirmed-outside reading)
outside ──inside reading───▶ returned ─▶ present (period closes, seconds added to outside_seconds_total)
present/outside ──no ping for signal_grace (5 min)──▶ signal_lost (tracked separately, NOT ponteng)
any ──outside_seconds_total ≥ threshold (20 min)──▶ suspected_ponteng → incident + notify teachers & MT
clock out / session end ─▶ clocked_out
```
- "Temporary absence" = outside but total still under the threshold.
- **Accumulation:** threshold is checked against the **sum** of all outside periods in the session, so 15 min + 10 min = 25 min → violation (your scenario 3). Scenario 1 (25 min) → violation. Scenario 2 (10 min, back) → no violation.
- **No notification on leaving.** Only when the threshold is crossed: in-app + web push to teachers & MT (Telegram is reserved for finance per your spec; can be enabled for attendance later via `notification_settings`).
- The sweep runs on every heartbeat, every time a monitor's live board refreshes (every 15 s), and on the cron tick — so an open absence that keeps growing is caught even if the facilitator's phone goes silent while outside.

### 5.5 Closing the "lock the phone and walk away" loophole
Because silence ≠ ponteng, someone could lock their phone and leave. Counter-measures:
1. **Signal-lost time is shown** to reviewers per facilitator (e.g. "38 min unverified"); above a configurable limit (default 30 min) it creates a *long signal loss* incident for **review** (not labelled ponteng).
2. **Roll call (Semakan Kehadiran):** Teacher/MT taps one button → every clocked-in facilitator gets a push notification + banner and must confirm location within 5 min. No response or outside → recorded on the record and visible in review.
3. Optional **random roll calls** during the session (setting, off by default).
4. If a phone goes silent while **outside** and comes back still outside, the whole gap counts as outside.

### 5.6 Safeguards
| Risk | Handling |
|---|---|
| GPS signal loss | `signal_lost` state, never auto-ponteng |
| Poor accuracy | Rejected for clock-in; heartbeats classed *uncertain* |
| Internet down | Readings queued in the browser (IndexedDB) with device timestamp; sent when back online; server accepts readings up to 15 min old and flags larger clock differences |
| Battery saver / background | Wake Lock option, clear on-screen notice "keep this page open", roll calls as fallback |
| Permission revoked mid-session | Detected via Permissions API → user warned, monitors see "location off" |
| Spoofing / fake GPS | Flags: impossible speed between readings (> 50 m/s), identical coordinates repeated exactly, accuracy exactly 0 or perfectly constant, device time far from server time, same device used by two accounts, account switching device mid-session (SEMS checks). Flags create *suspicious GPS* incidents for review; a browser cannot fully prove a location is real — stated in the UI. |
| Privacy | Notice shown before first clock-in (what is collected, when, who sees it, retention). Tracking only between clock-in and clock-out of an active session. Raw pings purged after a configurable period (default 90 days); summaries kept. |

### 5.7 Future upgrade path (not in v1)
Wrap the same web app with **Capacitor** for Android and add a background-geolocation plugin + native geofence; same server API (`/attendance/ping`) — no backend rewrite.

---

## 6. Orientation tentative
Program (title, dates, venue) → activities (date, start/end, name, description, venue, person/committee in charge, notes). Timeline view grouped by day with a **"Now / Next"** highlight. Teachers/Admin: add, edit, drag-to-reorder (persisted `sort_order`), delete. Facilitators/MT: read-only. Built small, ready for your extra requirements later.

## 7. Payments
- Categories are configurable (name, amount, QR image, active, due date).
- Facilitator: Payment page lists categories with status **Unpaid / Pending Verification / Approved / Rejected** → Pay Now → shows QR → **Save QR** (real file download) → upload receipt (JPG/JPEG/PNG/PDF, MIME checked server-side, images re-encoded, max size) + optional reference → `pending`.
- Uploading never marks as paid. Only `payments.verify` users can Approve/Reject (reason required for reject) + internal remarks. Rejected → user can resubmit.
- Finance dashboard: pending, approved, rejected counts, total verified collection, per-category summary; CSV export (and PDF summary).
- Receipts stored in DB, streamed only to the owner and authorised staff; never public URLs.

## 8. Telegram
- Bot token + webhook secret only in `.env` (never in frontend).
- Linking: user with `telegram.link` clicks "Connect Telegram" → system creates a one-time code (10 min, stored hashed) → deep link `t.me/<bot>?start=<code>` → bot webhook verifies the code, stores `chat_id` for that user. Unlink anytime. Names are never used to match accounts.
- Events (configurable): new submission, still pending reminder, approved, rejected. Message format as in your brief. Multiple recipients supported. Implemented as a Laravel notification channel, so new event types are small additions.

## 9. UI direction
Palette: white `#FFFFFF` background, `#35145C` primary, `#512477` hover/deep, `#B34C91` accent, `#E8C7E1` soft highlight, `#F5F5F7` surfaces. Inter font, flat surfaces with thin borders, small radii, one primary action per screen, sidebar with 3–4 groups max, bottom tab bar on phones, subtle transitions only. Dashboards show 3–4 key numbers + one list each — no chart walls.

## 10. Initial accounts (seeded)
- 1 Admin (you set email/password at install).
- Teachers: Cikgu Amzar, Cikgu Fatin, Cikgu Izzati.
- MT: Afrina, Aina, Amnan, Adam, Nizarif, Halisha, Aiman — Afrina, Adam, Nizarif additionally granted finance + Telegram permissions.
- Seeded accounts get placeholder emails (e.g. `afrina@prs.local`) + random temporary passwords printed once by the seeder, with **forced password change at first login**. Replace emails with real ones when you have them.

## 11. Implementation phases
1. ✅ Analysis & plan (this document)
2. Core: project setup, auth, registration, roles/permissions, user management, layout, role dashboards, audit log
3. Attendance: locations, sessions on/off, clock in/out, monitoring, ponteng engine, roll call, incidents, reports
4. Tentative module
5. Payments
6. Telegram
7. Testing (feature tests per rule above), Docker + Render + Neon deployment guide

## 12. What I need from you (not blocking Phase 2)
- Real emails for teachers/MT (placeholders until then).
- Telegram: create a bot with @BotFather and keep the token for Phase 6 (I'll explain where it goes).
- The payment QR image(s) from the PRS bank account (Phase 5).
- Hall coordinates — or set them in the app by standing in the hall and pressing "Use my current location".
- Accounts on Render, Neon, cron-job.org (free) when we reach deployment.

## 13. Decisions taken by default (change any time)
- Facilitator accounts are **active immediately** after registration; admin can suspend. (A "require approval" setting will exist, off by default.)
- **No selfie** at clock-in in v1 (keeps it simple); the SEMS selfie code can be switched on later as a setting.
- Geofence radius default **50 m**, accuracy limit **50 m**, absence threshold **20 min (cumulative)**, signal grace **5 min** — all editable per session/location.
- Hosting: Render + Neon Postgres.
