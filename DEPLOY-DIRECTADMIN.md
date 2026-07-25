# Deploying to DirectAdmin — plain-language guide

This guide is written for **oilreport.keesadmin.co.za** on shared DirectAdmin
hosting with **no SSH access**. You only need the File Manager, MySQL Management,
phpMyAdmin and Cron Jobs — all inside the DirectAdmin control panel.

You do **not** need Composer or a command line. The ready-to-upload zip already
contains the `vendor/` folder (the PDF-reading and PDF-writing libraries), so you
skip that whole step.

> **Time needed:** about 20 minutes. Do the steps in order.

---

## What you were given

- `oilreport-deploy.zip` — the whole application **including `vendor/`**. This is
  the only file you upload.
- This guide.

---

## The golden rule of the folder layout

Only **one** folder is allowed to be reachable from the web: `public_html`.
Everything else — your code, your OpenAI key, the uploaded PDFs and the generated
reports — must sit **one level above** `public_html` so the public internet can
never read it.

When you extract the zip it creates exactly that layout for you:

```
(the subdomain folder)/
├── public_html/        ← the ONLY web-reachable folder
│   ├── index.php
│   ├── .htaccess
│   └── assets/
├── app/                ← code + your config (ABOVE the web root)
├── cron/               ← the background worker
├── database/           ← the SQL files you import
├── storage/            ← uploads, reports, logs (ABOVE the web root)
└── vendor/             ← the libraries (already included)
```

---

## Step 1 — Find your subdomain's folder

In DirectAdmin, subdomains are created in one of two layouts. Open **File Manager**
and look for whichever of these exists:

- **Layout A (most common for a subdomain):**
  `domains/oilreport.keesadmin.co.za/public_html/`
  → The folder you extract into is `domains/oilreport.keesadmin.co.za/`

- **Layout B (subdomain as a folder under the main domain):**
  `domains/keesadmin.co.za/public_html/oilreport/`
  → See the note at the very bottom of this guide — this layout needs one small
  edit. Layout A is strongly recommended; if you can, create the subdomain so it
  has its own `public_html`.

For the rest of this guide, **“the subdomain folder”** means the folder that
*contains* `public_html` (Layout A: `domains/oilreport.keesadmin.co.za/`).

---

## Step 2 — Upload and extract

1. **File Manager** → open **the subdomain folder** (the one containing
   `public_html`).
2. Upload `oilreport-deploy.zip` into it.
3. Select the zip → **Extract**.
4. When it asks where to extract, extract **into the current folder** (the
   subdomain folder), *not* into `public_html`.
5. After extracting you should see `app`, `cron`, `database`, `storage`, `vendor`
   sitting **next to** `public_html`, and `public_html` should now contain
   `index.php`. If everything landed inside a single extra sub-folder (e.g.
   `oilreport/`), move its contents up one level so the layout matches the diagram
   above.
6. Delete the zip when done.

---

## Step 3 — Create the database

1. DirectAdmin → **MySQL Management** → **Create new database**.
2. Give it a name and a user (DirectAdmin adds your account prefix automatically,
   so the real names look like `keesadm_oilreport` and `keesadm_oiluser`).
3. Set a strong password and **write all three down**: database name, user name,
   password. You need them in Step 4.

Now import the tables:

4. Open **phpMyAdmin** (link is on the MySQL Management page), select your new
   database on the left.
5. **Import** tab → choose file → `database/schema.sql` → **Go**.
6. **Import** again → choose file → `database/seed.sql` → **Go**.

You should now see 11 tables. The seed file adds a demo login and a starter set of
oil limits.

---

## Step 4 — Create your config file

1. In File Manager, go to the `app/` folder.
2. Find `config.sample.php`. **Copy** it and rename the copy to `config.php`
   (right-click → Copy, then rename). Keep the original sample too.
3. Edit `app/config.php` and fill in these values:

```php
'app' => [
    ...
    'url' => 'https://oilreport.keesadmin.co.za',
    'key' => '4aedd444f0808d9e08a3deaa01c1993be688fd742b45ac844d7206bb3dcb3db9',
],

'db' => [
    'host' => 'localhost',
    'name' => 'keesadm_oilreport',     // your real DB name from Step 3
    'user' => 'keesadm_oiluser',       // your real DB user
    'pass' => 'the-password-you-set',  // your real DB password
],

'openai' => [
    'api_key' => 'sk-...your OpenAI key...',
    ...
],
```

- The `key` value above was generated uniquely for you — you can paste it as-is.
- Leave everything else at its defaults for now.
- Save the file.

> `config.php` holds your secrets. It sits above `public_html`, so it is never
> web-reachable, and it is excluded from Git so it never gets committed.

---

## Step 5 — Folder permissions

The app writes uploaded PDFs, generated reports and logs into `storage/`. In File
Manager, set permissions (right-click → Permissions, or the “Set Permissions”
button):

- `storage` and every folder inside it → **755** (or 775 if 755 doesn't work).
- `app/config.php` → **600** (owner read/write only).

If uploads later fail with a “could not write” error, bump the `storage` folders
to **775**.

---

## Step 6 — Turn on the background worker (cron) — REQUIRED

Nothing gets analysed until this runs. The worker is what actually reads each PDF
and calls OpenAI.

1. DirectAdmin → **Cron Jobs**.
2. Add a job that runs **every minute**:

```
* * * * * /usr/local/bin/php /home/keesadm/domains/oilreport.keesadmin.co.za/cron/worker.php >> /home/keesadm/domains/oilreport.keesadmin.co.za/storage/logs/worker.log 2>&1
```

- Replace `keesadm` with your real DirectAdmin username, and adjust the path so it
  matches where you extracted the files.
- The PHP path is usually `/usr/local/bin/php`. If the worker never runs, ask your
  host for the correct PHP CLI path (common alternatives: `/usr/local/bin/php83`,
  `/usr/bin/php`).

If DirectAdmin only lets you pick an interval, choose **every 1 minute**.

---

## Step 7 — First sign-in

1. Visit **https://oilreport.keesadmin.co.za**
2. Sign in with the demo account:
   - Email: `admin@example.com`
   - Password: `ChangeMe!2026`
3. You will be **forced to change the password** immediately. Do it.

---

## Step 8 — Set it up for real (first-run checklist)

1. **Settings** → your company name, email, phone, report prefix.
2. **Clients** → add a real client and upload their letterhead image (PNG/JPG, full
   page width). Delete the demo client afterwards.
3. **Units / Assets** → add the equipment. **Set the application correctly**
   (engine, hydraulic, gearbox, transformer, etc.) — this decides which limit set
   is used.
4. **Limits** → review the seeded values. They are **generic industry baselines,
   not condemning limits for your equipment**. Adjust per client where you have OEM
   or fleet data (see the note below).
5. **Users** → create logins for staff and for client users (a client user only
   ever sees their own released reports).

---

## Using it day to day

1. **Samples → Upload** a lab PDF (text-based, not a scan).
2. Within a minute the cron worker extracts the values, evaluates them against your
   limits, and drafts the interpretation.
3. Open the sample and check the **Extracted text** panel — if that looks right,
   everything downstream is trustworthy.
4. **Review** the report, then **Release** it. Only released reports are visible to
   client logins.
5. Download the letterheaded PDF, or use Print → Save as PDF.

---

## How the analysis stays trustworthy

The grading is **not** left to the AI. The pipeline splits the work on purpose:

1. The AI only **transcribes** the numbers it can see in the PDF.
2. **Your server** compares each number to the limits table and decides
   normal / caution / critical — the same numbers always give the same rating.
3. The AI only **writes the wording** of the interpretation, using the flags your
   server already decided. It cannot overrule a rating.

That means a client dispute points at a database row you control, not at a
black-box AI answer. Every report also stores which model was used, the exact
prompt version, token counts and a fingerprint of the source text.

---

## A note on the seeded limits

Per **ASTM D7720**, proper condemning limits come from your own fleet history or the
OEM manual. The 60 seeded rows are a **starting point only**. Under **Limits** you
can override any value, and a client-specific limit always beats the global default.
Direction matters: `upper` flags when a value rises (wear metals, silicon, water),
`lower` flags when it falls (TBN, breakdown voltage), `band` flags outside a range.

Oil analysis shows trends and probabilities — it does not replace physical
inspection. Keep **“Require analyst review”** on so a person checks the numbers
against the source PDF before a client sees the report.

---

## If something goes wrong

| Symptom | Cause / fix |
|---|---|
| Samples stay stuck on “queued” | Cron isn't running or the PHP path is wrong. Check `storage/logs/worker.log`. |
| “Configuration missing” on every page | You haven't created `app/config.php` (Step 4). |
| Database connection error | The DB name/user/pass in `config.php` don't match Step 3, or you forgot the account prefix. |
| “This PDF has no readable text layer” | The file is a scan (image). Use a text-based PDF from the lab. |
| Uploads fail to save | Bump `storage/` folders to **775** (Step 5). |
| “OpenAI API key is not configured” | Fill `openai.api_key` in `config.php`. |
| A page is blank / 500 error | Look at `storage/logs/php-error.log`. To see errors on screen **temporarily**, set `'debug' => true` in `config.php`, then turn it back to `false`. |

---

## Layout B only (subdomain folder under the main domain)

If your subdomain lives at `domains/keesadmin.co.za/public_html/oilreport/` and you
**cannot** give it its own `public_html`, then `app/`, `storage/`, `cron/` and
`vendor/` must still go **one level above** the web-reachable `oilreport/` folder —
i.e. into `domains/keesadmin.co.za/public_html/` — and you must edit the first
`require` line of `public_html/oilreport/index.php` so it points at wherever you put
`app/bootstrap.php`. This is fiddlier and less secure; prefer Layout A. If you're
unsure, ask your host to recreate `oilreport` as a subdomain with its own document
root.
