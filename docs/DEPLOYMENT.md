# Free deployment: Render + Neon + cron-job.org

Total cost: **RM 0**. Free tiers change over time — check the providers' pages if something below no longer matches.

| Piece | Service | Free tier notes |
|---|---|---|
| App | Render — Free Web Service (Docker) | HTTPS included. Sleeps after 15 min without visitors (~1 min to wake). 750 instance-hours/month. Disk is wiped on restart, so PRS stores uploads in the database. |
| Database | Neon — Free Postgres | 1 GB storage, scales to zero when idle. |
| Timed checks | cron-job.org | Free HTTP cron. |
| Email (password reset) | Gmail SMTP with an App Password | ~500 emails/day. Optional — the admin can always reset passwords manually. |
| Telegram | Bot API | Free. |

---

## 1. Generate secrets (on your PC)

```powershell
php artisan prs:secrets
```

Keep the output private. You'll paste `APP_KEY`, `CRON_TOKEN`, `TELEGRAM_WEBHOOK_SECRET`, `VAPID_PUBLIC_KEY`, `VAPID_PRIVATE_KEY` into Render. (On Windows, run `$env:OPENSSL_CONF="C:\wamp64\bin\php\php8.5.11\extras\ssl\openssl.cnf"` first so the VAPID keys can be created.)

## 2. Database — Neon

1. Sign up at neon.com → **Create project** → region **Singapore (ap-southeast-1)**.
2. Copy the **connection string** (`postgresql://…?sslmode=require`). This is `DB_URL`.

## 3. App — Render

1. Sign up at render.com with your GitHub account.
2. **New → Blueprint** → choose the `sistemprskvbp` repository. Render reads `render.yaml`.
3. Fill in the values it asks for:
   - `APP_URL` — leave blank for now, fill it after the first deploy with the `https://….onrender.com` address.
   - `APP_KEY`, `CRON_TOKEN`, `TELEGRAM_WEBHOOK_SECRET`, `VAPID_*` — from step 1.
   - `VAPID_SUBJECT` — `mailto:` + your email.
   - `DB_URL` — from step 2.
   - `ADMIN_EMAIL`, `ADMIN_PASSWORD` — your admin login (use a strong password).
   - `TELEGRAM_BOT_TOKEN`, `TELEGRAM_BOT_USERNAME` — from step 5 (can be added later).
   - `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_FROM_ADDRESS` — from step 6 (can be added later).
4. Deploy. The first build takes a few minutes. On start the container runs migrations and creates the roles and initial accounts automatically.
5. Copy the service URL, set it as `APP_URL`, and save (Render redeploys).
6. Open the URL and log in with `ADMIN_EMAIL` / `ADMIN_PASSWORD`.

## 4. Timed checks — cron-job.org

The ponteng sweep normally runs whenever a phone sends a reading or a teacher/MT has the live monitor open. The cron job makes sure it also runs when every phone is asleep.

1. Sign up at cron-job.org → **Create cronjob**.
2. URL: `https://YOUR-APP.onrender.com/cron/tick`
3. Advanced → Headers → add `X-Cron-Token` = your `CRON_TOKEN`.
4. Schedule: **every 2 minutes**, ideally only during program hours (e.g. 07:00–23:00) to stay within the free database compute.
5. Optional second job to avoid the 1-minute wake-up delay: `https://YOUR-APP.onrender.com/up` every 10 minutes, 07:00–23:00.

## 5. Telegram bot

1. In Telegram open **@BotFather** → `/newbot` → choose a name and a username ending in `bot`.
2. BotFather gives you a token → set `TELEGRAM_BOT_TOKEN`. Set `TELEGRAM_BOT_USERNAME` to the bot's username (without @).
3. After Render redeploys: PRS → **Settings** → **Register webhook**.
4. Afrina, Adam and Nizarif each open PRS → **Telegram** → **Generate code** → **Open Telegram** and press Start. Done.

## 6. Email for "Forgot password" (optional)

1. Google account → Security → 2-Step Verification on → **App passwords** → create one for "PRS".
2. Set `MAIL_USERNAME` (the Gmail address), `MAIL_PASSWORD` (the 16-character app password), `MAIL_FROM_ADDRESS` (same Gmail).

## 7. First-time setup inside PRS

1. **Members** → for each teacher and MT member: Edit → put their real email → **Reset password** → send them the temporary password privately.
2. **Attendance → Locations** → stand in the hall with your phone → **Use my current location** → set radius (40–80 m) → Save.
3. **Tentative** → New program → add activities → set to *Published*.
4. **Payment Categories** (finance team) → add each payment with its amount and upload the bank / DuitNow QR image.
5. Share the site link with facilitators so they can register. Ask them to open it in Chrome (Android) or Safari (iPhone), **Add to Home Screen**, and turn on notifications on the Punch Card page.

## 8. Backups

Add the `BACKUP_DATABASE_URL` and `BACKUP_PASSPHRASE` secrets in GitHub so the database is backed up every week — see [BACKUP.md](BACKUP.md).

## 9. Online payment with Billplz (optional)

With Billplz set up, payers see **"Pay online — FPX / DuitNow"**. A paid bill is approved automatically (no receipt, no manual approval). Receipt upload stays available as a fallback. PRS never trusts the browser or the callback alone: every bill is re-checked with Billplz using the secret API key before it is approved, and the amount must match exactly.

1. **Test first (no real money):** sign up at <https://www.billplz-sandbox.com>.
   - Billing → Collections → create a collection, e.g. "PRS". Copy its **Collection ID**.
   - Settings → Keys & Integration: copy the **API Secret Key** and the **X Signature Key**. Turn X Signature on.
2. In Render → Environment, add:
   - `BILLPLZ_API_KEY` = the API Secret Key
   - `BILLPLZ_COLLECTION_ID` = the Collection ID
   - `BILLPLZ_X_SIGNATURE` = the X Signature Key
   - `BILLPLZ_SANDBOX` = `true`
3. Save → Render redeploys. In PRS → Settings, "Online payment (Billplz) — test mode" turns green. Pay a category with the sandbox bank to see it approve itself.
4. **Go live:** register at <https://www.billplz.com> (use the organisation's bank account), create a collection and keys there, put the live values in the same four variables, and set `BILLPLZ_SANDBOX` = `false`.

Leave `BILLPLZ_API_KEY` empty to hide the online button.

## Updating

Push to the `main` branch → Render rebuilds and redeploys automatically. Data stays in Neon.

## Troubleshooting

- **Site takes ~1 minute to open** — the free instance was asleep; add the `/up` cron job.
- **"APP_KEY is not set" in logs** — add it in Render → Environment.
- **Telegram webhook refused** — `APP_URL` must be the public `https://` address; register again after changing it.
- **GPS says permission blocked** — the user must allow Location for the site in browser settings. GPS only works on HTTPS (Render provides it).
