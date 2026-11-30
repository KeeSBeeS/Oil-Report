# Changelog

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
