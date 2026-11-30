# Oil Analysis Reporting Platform

A password-protected platform that accepts laboratory oil-analysis PDFs, evaluates them
against configurable industry limits, and produces reviewed reports on a letterhead, laid out like the RapidX
ViscoPen web portal's reports.

Built for **shared DirectAdmin hosting**: plain PHP 8.1+, MySQL/MariaDB, no daemons,
no root, no Docker.

---

## How the analysis works

The pipeline deliberately splits judgement from transcription:

| Stage | What happens | Who decides |
|---|---|---|
| 1. Extraction | Model transcribes measured values from the PDF into strict JSON | Model (transcription only) |
| 2. Evaluation | Every value compared against your `limits` table | **PHP, deterministically** |
| 3. Narration | Model writes interpretation given the flags already calculated | Model (prose only) |

**Status flags and the overall severity are calculated in code, never by the model.**
This means two identical samples always produce identical ratings, you can change a
limit without touching a prompt, and when a client disputes a report you can point at
a database row rather than a model output.

Every report stores the model used, prompt version, raw response, token counts and a
hash of the extracted text.

---

## Deployment on DirectAdmin

Built for shared hosting with no SSH: everything is done from the browser, DirectAdmin's
File Manager and its Cron Jobs page. From v1.1.0 the site **updates itself from GitHub
releases** (Settings → Updates), the same way the ISO Command Centre does: it backs up the
database first, applies the changes, checks itself, and switches back by itself if anything
is wrong. The full guide is [`docs/updates.md`](docs/updates.md).

### New installation

1. DirectAdmin → **MySQL Management**: create an empty database and its user.
2. From the latest GitHub release, download `oil-report-setup.php`,
   `oil-report-vX.Y.Z.zip` and `oil-report-vX.Y.Z.zip.sha256`, and upload all three into
   `public_html` with File Manager. Don't extract the zip.
3. Open `https://yourdomain.com/oil-report-setup.php`, enter the database details, the
   first administrator and (optionally) the OpenAI key, and click **Install**. The tables
   are created for you; there is nothing to import.
4. Add the cron job it shows (DirectAdmin → **Cron Jobs**, every minute). Nothing is
   analysed until it runs:

   ```
   /usr/local/bin/php /home/USERNAME/oil-report/cron.php >> /home/USERNAME/oil-report/shared/storage/logs/worker.log 2>&1
   ```

   Confirm the PHP path first. Common alternatives are `/usr/local/bin/php83` or `/usr/bin/php`.
5. Sign in, open **Settings → Updates** and save the recovery key it shows once.

The code, settings and stored files live in a private folder outside the web folder
(`/home/USERNAME/oil-report`). Settings are in `oil-report/shared/config.php`; edit it in
File Manager to change the OpenAI key or model, upload limits or mail settings.

### Moving a v1.0.0 site

Sites installed by hand before v1.1.0 (with `app/`, `cron/` and `storage/` next to
`public_html`) move once with the same setup file: upload it with the zip, open it, and
click **Move and upgrade**. All data, accounts, uploads and reports are kept, and v1.0.0
stays installed so it can be switched back to. See [`docs/updates.md`](docs/updates.md).

### Updating

Administrators see a notice on every page when a new version is published. Open
**Settings → Updates** and click **Install**. Earlier versions can be switched back to from
the same page (with or without the database as that version left it), and
`/recovery.php` switches versions with the recovery key if the site won't open at all.

### Development checkout

A plain checkout still runs as before: copy `app/config.sample.php` to `app/config.php`,
run `composer install`, import `database/schema.sql` and `database/seed.sql` (or let the
migrations do it), and serve `public_html/`. The seeded login is `admin@example.com` /
`ChangeMe!2026`, which must be changed on first sign-in. The Updates page only works on a
server set up with the setup file.

---

## First-run checklist

1. Settings → Updates: save the recovery key (shown once). On a development checkout, change
   the seeded admin password (forced).
2. Settings → Report letterhead: check the company details and the letterhead, and open **Preview a sample report**.
   Set the report number prefix.
3. Clients → add a real client. Only upload a letterhead for a client whose reports should carry their own
   letterhead instead of yours.
4. Units → add the equipment, setting the **application** correctly — this selects the limit set.
5. Limits → **review every value** before relying on a report commercially (see below).
6. Upload one real lab PDF and check the **Extracted text** panel on the sample page
   before looking at the report. If extraction is clean, everything downstream tends to be.
7. Users → add client logins, each linked to their client.

---

## About the seeded limits

The 60 seeded limit rows are **generic industry baselines, not authoritative condemning
limits for your equipment.**

Per **ASTM D7720**, limits should be derived statistically from your own fleet
population, or taken from the OEM manual. Treat the seeds as a starting point and
override them per client under **Limits**. Client-specific rows always beat the global
default.

Direction matters:

- `upper` — flag when the value **rises** (wear metals, silicon, water)
- `lower` — flag when the value **falls** (TBN, breakdown voltage, RPVOT)
- `band` — flag outside a range

---

## Security notes

- Only `public_html/index.php` (the front door) and `recovery.php` are web-reachable PHP;
  all code, config, uploads, generated reports and database backups sit in the private
  folder outside the web root and are served through authenticated PHP handlers.
  `recovery.php` only acts with the recovery key (stored as a hash) and locks for 15
  minutes after 5 wrong keys.
- Updates are only installed from the GitHub repository's releases, and each zip is checked
  against its SHA-256 checksum and for unsafe paths before it is unpacked. The GitHub
  token is never sent to the host GitHub redirects downloads to.
- Passwords use `password_hash()` with bcrypt cost 12 and are rehashed on login when
  PHP's default cost changes.
- Login failures lock an account for 15 minutes after 5 attempts, and a uniform-timing
  dummy hash prevents user enumeration.
- Sessions use a private save path (not `/tmp`, which other accounts on a shared box can
  sometimes read), idle and absolute timeouts, and regenerate on privilege change.
- CSRF tokens on every state-changing request; CSP, HSTS and anti-framing headers on
  every response.
- Uploads are validated by magic bytes, not extension or Content-Type, and renamed to a
  UUID so the original filename never touches a filesystem path.
- **Tenancy is enforced in the repository layer, not in controllers.** A client user is
  pinned to one `client_id` and can only ever see that client's **released** reports.
  A `client_user` row with no `client_id` is denied everything rather than failing open.

---

## Operations

**Jobs stuck in "queued"** — cron is not running or the PHP path is wrong. Check
`oil-report/shared/storage/logs/worker.log`. Jobs also wait while an update is being
finished.

**An update was undone** — the Updates page says why. The database was restored if it had
been changed. The Update Manager's own log is `oil-report/shared/storage/logs/updates.log`.

**"No PDF engine installed"** — `mpdf` is missing from `vendor/`. Use the Print view
(Ctrl+P → Save as PDF) until Composer runs.

**"This PDF has no readable text layer"** — the file is a scan. The platform expects
text-based PDFs from the laboratory.

**Re-running an analysis** costs another API call. Do it after fixing a unit link or its
limits, from the sample detail page.

---

## Verification performed

Before release this build was tested against PHP 8.3 and MariaDB 10.11:

- 57 PHP files pass syntax checking
- 45 routes and 18 view targets resolve to real handlers
- 20 assertions on limit evaluation (boundaries, both directions, severity escalation)
- 18 database assertions (seeded password verifies, timing hash does not authenticate,
  client overrides beat globals, upsert does not duplicate)
- 22 tenancy isolation assertions (cross-client access denied, unreleased reports hidden
  from clients, staff see all, broken scope denies rather than fails open)
- 18 report rendering assertions (no warnings, no unescaped output, balanced markup)

From v1.1.0, `php tests/run.php` runs the Update Manager's tests, and the release workflow
runs them on PHP 8.1 and MySQL 8 before publishing. With `OAR_TEST_MYSQL_*` set they
include an end-to-end run through real HTTP requests: a v1.0.0 site is moved by the setup
file, updated from a fake GitHub, switched back with its database, given a release whose
migration fails and one that crashes on start (both undone by themselves), recovered with
the recovery key, and upgraded with the setup file; plus a first installation.

---

## Important limitation

Oil analysis indicates trends and probable conditions. It does not replace physical
inspection, and no single sample should be the sole basis for a major maintenance
decision. The review step exists for a reason — **keep "Require analyst review" enabled**
so a qualified person checks the numbers against the source PDF before a client sees them.
