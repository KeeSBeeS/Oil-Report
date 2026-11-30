# Changelog

## v1.3.0

Claude for reading lab reports.

- **Settings → AI for reading lab reports:** choose Anthropic (Claude) or OpenAI (GPT), enter each provider's API key
  and choose the model. Keys are stored on the server and never shown again; leaving a key field empty keeps the saved
  key. **Save and test the connection** checks the key and model without analysing anything.
- With Claude (Claude Opus 5.5 by default; Sonnet 5.5 and Haiku 5.5 can be chosen), new lab reports are read from the
  PDF itself as well as its text, so tables are read as printed and **scanned reports without a text layer** can be
  analysed. Answers come back in the fixed JSON shape the analysis expects (structured outputs), and if a model
  declines a request the API retries it on a substitute model (server-side fallback).
- The ratings still come only from your limits: the AI copies the values and writes the summary.
- OpenAI keeps working as before. Sites keep OpenAI until Claude is chosen; an OpenAI key in `config.php` is still used
  when none is saved in Settings. The OpenAI model field (which was not used before) now takes effect.
- Uses the official Anthropic PHP SDK (`anthropic-ai/sdk`, with Guzzle), shipped in the release's `vendor/`; the
  release zip is about 14 MB.

## v1.2.2

Report fixes, from the first real report on oil.iiso.co.za.

- The letterhead across the top is always the company's (Settings, or the standard ISO-Reliability Partners one). A
  client's letterhead image no longer replaces it: a square client logo uploaded as a letterhead filled most of page 1
  and pushed the report onto page 2. The client's logo, or without one their letterhead image, is shown small next to
  the report title.
- Every report image is sized to fit a fixed box (letterhead: page width by at most 32 mm; client image: 45 x 14 mm),
  so no upload can take over the page.
- The result band no longer says "All results within limits" when no limits are set: it says "No limits set", or how
  many results are within limits and how many have none.
- Cached PDFs are made again (layout v3).

## v1.2.1

The report letterhead is ISO-Reliability Partners'.

- The standard letterhead has the ISO-Reliability Partners shield and name on the right, in place of the Yateks
  Africa logo (`design/letterhead/make-letterhead.php` builds it from the owner's logo file).
- Footer defaults: ISO-Reliability Partners, Unit C7 & C8 MotorCity Germiston, Germiston West, Gauteng, 1401,
  Tel 010 449 6414, info@iiso.co.za. There is no standard website; a website entered in Settings → Report
  letterhead is shown after the email.
- The footer leaves out an empty address, phone, email or website instead of showing a blank.
- Fix: on MySQL 8, database backups left out every `DEFAULT CURRENT_TIMESTAMP` column (MySQL 8 labels them
  `DEFAULT_GENERATED`), so restoring one, or switching back with the database, reset those times to the moment of the
  restore. Only computed columns are left out now. MariaDB was not affected. Found by the release workflow's tests on
  MySQL 8.

## v1.2.0

Oil analysis reports on a letterhead, laid out like the RapidX ViscoPen web portal's reports.

- **The report** (PDF and print view): the letterhead across the top of the first page with a navy and blue rule,
  the title and report number, a coloured result band (Normal, Monitor, Caution, Critical) with the reason and the
  number of results outside their limits, the sample and laboratory details in two columns, tables of measured
  values with the assessment in colour, findings, "What to do next", the review, and the company's contact details
  and disclaimer in the footer of every page with "Page n of m". Pages after the first start with a short
  "(continued)" header; table headings stay with their tables.
- **Settings → Report letterhead**: company, address, phone, email, website and disclaimer (empty fields use the
  standard details), an uploaded letterhead image, and **Preview a sample report**. The standard letterhead is the
  ViscoPen one with an "Oil Analysis" mark in place of the RapidX ViscoPen logo. A client's own letterhead (Clients)
  still replaces it on that client's reports; the client's logo now sits next to the report title.
- Company details entered under the old "Company details" carry over (migration `0002_report_letterhead`).
- A cached PDF is made again when the report, the letterhead or the layout changes, so reports already rendered
  show the new layout the next time they are downloaded.

## v1.1.0

The Update Manager from the ISO Command Centre, rebuilt for this plain-PHP app. The site now
updates itself from GitHub releases instead of by uploading files. See `docs/updates.md`.

- **Settings → Updates** (administrators): check GitHub for new versions, install them, and
  switch back to an installed version with or without its database. Administrators see
  "update available" on every page.
- Every update backs up the database first (plain PHP, no `mysqldump` needed), applies
  database changes, checks the site works, and switches back by itself, restoring the
  database, if anything fails. The front door also switches back if a new version can't
  start, and the cron job undoes an update that was never finished.
- **Recovery page** (`/recovery.php`): switch versions and restore the latest backup with
  a recovery key when the site won't open at all.
- **Setup file** (`oil-report-setup.php`, attached to every release): installs a new site
  (creating the tables and the first administrator, so there's no default password), moves a
  v1.0.0 site into the new layout once, or upgrades when the Updates page can't be used.
- New server layout: each version in `oil-report/releases/<version>`, with settings and
  stored files in `oil-report/shared` and a small front door in `public_html`.
- Database changes are now migrations (`database/migrations/`); the first one creates the
  v1.0.0 tables on an empty database and leaves existing ones alone.
- New cron job, `oil-report/cron.php`, which runs the worker as before and checks for updates
  hourly. The old `cron/worker.php` job keeps working after the move.
- Signing in returns you to the page you asked for.
- The version is shown in the footer, and the stylesheet and script reload after each update.
- Release builds (`scripts/build-release.sh`, `.github/workflows/release.yml`) include
  `vendor/`, keep only the DejaVu fonts mPDF needs and drop package test files (7.5 MB zip).
  `composer.lock` is now committed.
- Tests: `php tests/run.php`, including an end-to-end run on MySQL.

## v1.0.0

First version, installed by hand (see the README in that version).
