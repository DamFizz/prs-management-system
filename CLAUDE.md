# PRS Management System — notes for AI assistants

- Stack: Laravel 13, PHP 8.4+, Blade + Tailwind 4 + Alpine.js, spatie/laravel-permission.
- Run tests: `php artisan test` (SQLite in memory). Format: `vendor/bin/pint`.
- Permissions are the source of truth (app/Support/Access.php); never check role names for features — use `$user->can('permission')` and route `permission:` middleware.
- Attendance engine: app/Services/Attendance (AttendanceService, AbsenceTracker). Silence must never be counted as ponteng.
- Uploads are stored in the DB (StoredFile) because the free host's disk is ephemeral.
- Production: Docker (FrankenPHP) on Render free + Neon Postgres. Keep queries database-neutral (use whereLike, not 'like').
- Design docs: docs/PHASE-1-ANALYSIS-AND-PLAN.md, docs/DEPLOYMENT.md.
