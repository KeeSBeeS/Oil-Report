# Oil Analysis Reporting Platform

A password-protected platform that accepts laboratory oil-analysis PDFs, evaluates them
against configurable industry limits, and produces reviewed reports on client letterhead.

Built for **shared DirectAdmin hosting**: plain PHP 8.1+, MySQL/MariaDB, no daemons,
no root, no Docker.

---

## How the analysis works

The pipeline deliberately splits judgement from transcription:

| Stage | What happens | Who decides |
|---|---|---|
| 1. Extraction | The original PDF is sent to the model, which transcribes the measured values into strict JSON | Model (transcription only) |
| 2. Evaluation | Every value compared against your `limits` table | **PHP, deterministically** |
| 3. Narration | Model writes interpretation given the flags already calculated | Model (prose only) |

Extraction sends the **PDF itself** to the model (a `gpt-4o`-class model reads
PDF files natively). This is what makes the platform work with real laboratory
reports, which are usually graphical — trend charts, vector tables, and
embedded/subset fonts that a plain text layer renders as gibberish. No Imagick,
Ghostscript or OCR is required, so it runs on plain shared hosting. A text layer,
when the PDF has a clean one, is still extracted and passed along as a hint and
stored for the audit panel. Controlled by `openai.extract_pdf_native` (default on).

**Status flags and the overall severity are calculated in code, never by the model.**
This means two identical samples always produce identical ratings, you can change a
limit without touching a prompt, and when a client disputes a report you can point at
a database row rather than a model output.

Every report stores the model used, prompt version, raw response, token counts and a
hash of the extracted text.

---

## Deployment on DirectAdmin

### 1. Upload the files

Your DirectAdmin home is typically `/home/USERNAME`. The layout must be:

```
/home/USERNAME/
├── public_html/          ← web root (only this is web-reachable)
│   ├── index.php
│   ├── .htaccess
│   └── assets/
├── app/                  ← ABOVE the web root
├── cron/
├── database/
├── storage/
└── vendor/               ← created by composer
```

Upload the zip via File Manager and extract at your home directory, **not** inside
`public_html`. If your account uses `domains/yourdomain.com/public_html` instead, put
`app/`, `storage/`, `cron/` and `vendor/` one level above that folder and adjust the
`require` path at the top of `public_html/index.php`.

### 2. Create the database

In DirectAdmin → **MySQL Management** → Create new database. Note the full names
(DirectAdmin prefixes them, e.g. `dauser_oilreport` and `dauser_oilrep`).

Then in **phpMyAdmin**, select the database and import in this order:

1. `database/schema.sql`
2. `database/seed.sql`

### 3. Configure

```bash
cp app/config.sample.php app/config.php
```

Edit `app/config.php` and set:

- `app.url` — your https URL
- `app.key` — generate with `php -r "echo bin2hex(random_bytes(32));"`
- `db.*` — the prefixed database name, user and password
- `openai.api_key` — your key

`app/config.php` is gitignored and lives above the web root. Never commit it.

### 4. Permissions

```bash
chmod 750 storage storage/*
chmod 640 app/config.php
```

The `storage/` subfolders must be writable by the web user.

### 5. Install dependencies

If your host has Composer via SSH:

```bash
cd /home/USERNAME && composer install --no-dev --optimize-autoloader
```

**No SSH?** Run `composer install` on your own machine and upload the resulting
`vendor/` folder. The app degrades gracefully without it — PDF text extraction falls
back to a built-in parser, and reports stay available through the Print view — but
`mpdf` is needed for direct PDF download.

### 6. Set up cron — required

Nothing is analysed until this runs. DirectAdmin → **Cron Jobs**:

```
* * * * * /usr/local/bin/php /home/USERNAME/cron/worker.php >> /home/USERNAME/storage/logs/worker.log 2>&1
```

Confirm the PHP path first with `which php`. Common alternatives are
`/usr/local/bin/php83` or `/usr/bin/php`.

### 7. First sign-in

Go to `https://yourdomain.com/` and sign in with:

```
admin@example.com
ChangeMe!2026
```

**You will be forced to change this immediately.** Then delete or rename the demo
client under Clients.

---

## First-run checklist

1. Change the admin password (forced).
2. Settings → set your company name, email, phone and report prefix.
3. Clients → add a real client, upload their letterhead (PNG/JPG, full page width).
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

- Only `public_html/index.php` is web-reachable; all code, config, uploads and generated
  reports sit above the web root and are served through authenticated PHP handlers.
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
`storage/logs/worker.log`.

**"No PDF engine installed"** — `mpdf` is missing from `vendor/`. Use the Print view
(Ctrl+P → Save as PDF) until Composer runs.

**Extraction looks wrong or empty** — open the sample page and check the report
against the source PDF before releasing it. Graphical and scanned PDFs are read
by sending the file to the model directly; if results look off, confirm
`openai.extract_pdf_native` is `true` and that `openai.model` is a model that
accepts PDF input (`gpt-4o` or newer). Keep analyst review enabled so a person
verifies the numbers.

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

---

## Important limitation

Oil analysis indicates trends and probable conditions. It does not replace physical
inspection, and no single sample should be the sole basis for a major maintenance
decision. The review step exists for a reason — **keep "Require analyst review" enabled**
so a qualified person checks the numbers against the source PDF before a client sees them.
