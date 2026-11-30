# Database backups

Every **Monday 2:00 AM (Malaysia time)** a GitHub Action dumps the production database (Neon) and stores it as a private artifact in this repository. Each backup is kept for **35 days** (about 5 weekly copies). It costs nothing: it runs on GitHub Actions' free minutes.

What's inside: everything — accounts, attendance records, tentative, payments **and the receipt/QR images** (they're stored in the database).

## One-time setup (5 minutes)

1. Open the repository on GitHub → **Settings** → **Secrets and variables** → **Actions** → **New repository secret**.
2. Add `BACKUP_DATABASE_URL` = your Neon connection string (the same value as `DB_URL` on Render).
3. Add `BACKUP_PASSPHRASE` = a long password that **you keep somewhere safe** (e.g. your password manager). Backups are encrypted with it. Without it a backup cannot be opened — that's the point.
4. Go to **Actions** → **Database backup** → **Run workflow** to take the first backup now and check it works (green tick).

If the secret isn't set, the weekly run just skips with a warning — nothing breaks.

GitHub emails you automatically if a backup ever fails.

## Download a backup

**Actions** → **Database backup** → open a run → **Artifacts** → download `prs-db-backup-N` (a zip containing `prs-YYYYMMDD-HHMMSS.dump.gpg` and `RESTORE-WITH.txt`, which says which PostgreSQL version to restore with).

To keep a copy longer than 35 days, just save the downloaded file to Google Drive.

## Restore

Restoring needs Docker (or the PostgreSQL client tools) and GPG on any computer.

```bash
# 1. Decrypt
gpg --decrypt --output prs.dump prs-20270104-180000.dump.gpg

# 2. Restore into an EMPTY database (e.g. a new Neon project or branch)
#    Use the image named in RESTORE-WITH.txt (e.g. postgres:17), into a database of that version or newer.
docker run --rm -v "$PWD:/w" postgres:17 \
  pg_restore --no-owner --no-acl -d "postgresql://USER:PASS@HOST/DB?sslmode=require" /w/prs.dump
```

Then point Render's `DB_URL` to that database and redeploy.

Tip: Neon can create a **branch** of your database instantly — restore into a branch first if you only want to look at old data without touching the live system.

## Self-test

**Actions** → **Database backup** → **Run workflow** → tick *Self-test only*. It builds a throwaway PRS database, backs it up encrypted, restores it into a second database and checks the data matches. It doesn't touch your real database.
