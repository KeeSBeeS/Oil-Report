# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## What this is

Oil Analysis Reporting Platform: plain PHP 8.1+ and MySQL/MariaDB, no framework. Staff upload laboratory oil-analysis PDFs; the model transcribes values, PHP rates them against the `limits` table (`app/Services/AnalysisService.php`), and reviewed reports are released to client users. `README.md` describes the analysis pipeline, roles (`admin`, `analyst`, `client_user`) and tenancy rules. The version is in `VERSION`.

## Update workflow (required)

- **Every update bumps the version.** Each change shipped to sites must increase `VERSION` (semantic versioning) and add a `CHANGELOG.md` entry.
- **Database changes are migrations** in `database/migrations/NNNN_name.php`, each returning `function (App\Updates\Migrator $db): void`. They run in the new release during an update (`Updater::finish()`). A rollback restores a database backup instead of undoing them, so there are no down steps. Rules:
  - Work forwards from the previous release and be **idempotent**: guard with `$db->hasTable()`, `hasColumn()`, `hasIndex()`.
  - MySQL is production: give foreign keys and indexes short explicit names.
  - Never edit `database/schema.sql` or `seed.sql` for an existing table: they are the v1.0.0 baseline that `0001_initial_schema` loads into an empty database.
- **Code must tolerate a schema that is behind** where it can (check `hasTable` and fail gracefully), because the new code starts before its migrations run.
- **Releasing:** after merging to `main`, run the GitHub Action **Release** with `v<VERSION>`, or push that tag. It refuses a version that doesn't match `VERSION`, runs `php tests/run.php` on PHP 8.1 and MySQL 8, and publishes the release that sites install. The user guide is `docs/updates.md`.

## Deployment model (shapes everything)

The target is **DirectAdmin shared hosting with no SSH, Composer or console**. The Update Manager was ported from the ISO Command Centre (`KeeSBeeS/ISO-Command-Centre`, `app/Updates/`).

```
OAR_HOME/                  e.g. /home/<user>/oil-report (private)
  releases/<version>/      one unpacked release each (last 3 kept); v1.0.0 is the moved old site
  shared/config.php        settings; shared/storage/ uploads, reports, letterheads, logs, sessions
  backups/                 gzipped SQL backups (last 5 kept)
  current.php              the active release, e.g. 'v1.1.0'
  tools.php, cron.php      plain-PHP helpers; cron.php runs every minute
  update-pending.php, update-failed.php, update-history.php, update-check.php,
  maintenance.php, recovery-key.php
public_html/               index.php (front door), recovery.php, .htaccess, assets/
```

- **Releases are self-contained zips** built by `scripts/build-release.sh`: `app cron database installer public_html`, Composer files and `vendor/` (no-dev). A new runtime folder must be added to the script, or it won't reach sites. mPDF fonts other than DejaVu are deleted, so report HTML must only rely on DejaVu.
- **Requests:** the front door (`installer/stubs/index.php.stub`) defines `OAR_HOME`/`OAR_WEB` and requires `releases/<current>/app/http.php` (routes and dispatch). `public_html/index.php` in the repo is only for development checkouts. With `OAR_HOME` defined, `app/bootstrap.php` reads `shared/config.php` and forces every storage path into `shared/storage`.
- **Server files are generated from the newest installed release's stubs** (`installer/stubs/*.stub`, written by `oar_setup_publish()`), so they must keep working with any release, including v1.0.0 (started through its own `public_html/index.php`). Keep `tools.php.stub` and `installer/oil-report-setup.php` free of application classes and of PHP newer than 8.1: they run when the app can't.
- **An update is two requests.** `Updater::start()` runs in the old release: download and checksum, unpack, back up, write `update-pending.php`, maintenance on, switch, redirect to `/settings/updates/finish?token=`. `Updater::finish()` runs in the new release: migrations, `HealthCheck`, then keep it or restore the backup and switch back. Never assume the next request after a switch runs the new code (shared hosts cache PHP files): state files are read with `oar_read_php()`, and the finish step waits while `Version::current()` is still the old one.
- **Maintenance** (`maintenance.php`) is enforced by the front door; only `/settings/updates`, `/settings/updates/finish`, `/login`, `/logout` and `/account/password` get through, and `cron.php` skips the worker.
- **The Updates page** is `UpdateController` (admins only). The GitHub token is saved to `shared/github-token.php`; settings under `updates` in `config.php` are optional (`repository`, `api_url`, `keep_releases`, `keep_backups`, `window`).

## Reports

- The report is `app/Views/reports/document.php`, rendered by `App\Services\ReportRenderer` with mPDF (PDF) or in the browser (print view). Its layout follows the RapidX ViscoPen web portal's report (`KeeSBeeS/RapidX-Viscopen-Webplatform`, `src/Services/ReportPdf.php`): letterhead image and navy/blue rules, title and report number, result band with a status rail, two fact columns, tables with the assessment coloured in the last column, findings and "What to do next", footer with the company details and "Page n of m" on every page, "(continued)" header after page 1. Keep its colours (navy `#0f2a55`, blue `#1f6fd1`, ink `#14223a`, muted `#5a6880`, lines `#d9e1ec`).
- The report never judges anything itself: statuses and the severity come from `AnalysisService` and the limits.
- Letterhead details: `App\Services\ReportLetterhead` (Settings `report_*`, empty = `DEFAULTS`; letterhead image = the one uploaded in Settings, else `app/Services/Report/letterhead.jpg`, 2200 × 300 px). A client's images never replace the letterhead: their logo, else their letterhead image, goes next to the title. Every report image is sized with `ReportLetterhead::fit()` (letterhead 182 × 32 mm, client image 45 × 14 mm), because a square client logo once filled most of page 1.
- The letterhead is **ISO-Reliability Partners'** (the owner's decision): their shield logo (`design/letterhead/iso-reliability-logo.jpg`), the same address and phone as their Yateks Africa division, email info@iiso.co.za, no website yet. Rebuild the image with `php design/letterhead/make-letterhead.php` (needs `composer install` for the DejaVu fonts).
- mPDF quirks: any `@media` rule in the PDF's CSS produces thousands of blank pages, so browser-only CSS is only output when `$mpdf` is false; descendant selectors on blocks inside table cells are ignored, so those blocks get one class each; the running header and footer are named in `@page` / `@page :first`.
- Cached PDFs are named by `ReportRenderer::fileName()` (report, letterhead, layout and version). Bump `ReportRenderer::LAYOUT` when the layout changes.

## AI for reading lab reports

- `App\Services\Ai`: `AiSettings` (Settings `ai_provider` anthropic|openai, `anthropic_api_key`, `anthropic_model`, `openai_api_key`, `ai_model`; keys never shown back; an OpenAI key in `config.php` is the fallback) builds a `JsonModel`: `ClaudeJsonModel` (official `anthropic-ai/sdk` with Guzzle, beta messages, `output_config.format` json_schema, `fallbacks: "default"` with beta `server-side-fallback-2026-07-01`, the PDF sent as a base64 document, no temperature) or `OpenAiJsonModel` (`OpenAiClient`, Chat Completions).
- `AnalysisService` takes a `JsonModel` (tests inject one). Claude's structured outputs don't take type lists, so `ClaudeJsonModel::schema()` turns `["string","null"]` into `anyOf`. With a model that reads PDFs, the worker analyses scanned PDFs (`extract_method` vision).
- Tests run the real SDK against a fake Anthropic API (`tests/cases/AiTest.php`; config `anthropic.base_url` is test-only). This SDK version sends the key as `Authorization: Bearer` and API version `2026-10-21`.

## Commands

```bash
composer install
```

```bash
php tests/run.php
```

```bash
OAR_TEST_MYSQL_HOST=127.0.0.1 OAR_TEST_MYSQL_DATABASE=oar_test OAR_TEST_MYSQL_USERNAME=root OAR_TEST_MYSQL_PASSWORD=secret php tests/run.php
```

```bash
scripts/build-release.sh v1.1.0
```

Production and the release workflow use **MySQL 8**, which differs from MariaDB in ways that matter here (for example `SHOW COLUMNS` labels `DEFAULT CURRENT_TIMESTAMP` columns `DEFAULT_GENERATED`), so test database code on MySQL 8 too. In a cloud session, MySQL 8 can run next to MariaDB: `apt-get download mysql-server-core-8.0 mysql-client-core-8.0`, `dpkg -x` them into a folder, install `libevent-pthreads-2.1-7t64 libprotobuf-lite32t64 libaio1t64`, then start `mysqld --no-defaults --initialize-insecure` and `mysqld --no-defaults --port=3307 ...` with its own data folder and `--secure-file-priv`.

`php tests/run.php <filter>` runs matching tests only. Database tests create and drop databases named `<OAR_TEST_MYSQL_DATABASE>_<suffix>`. The end-to-end test (`tests/cases/EndToEndTest.php`) takes v1.0.0 from git history, so it needs a full clone. `php -l` checks syntax; stubs with `{{OAR_HOME}}` only parse once it's filled in.

## Design

Pages use the existing stylesheet, `public_html/assets/app.css` (`.card`, `.card-head`, `.card-body`, `.btn` and `.btn-primary`/`-accent`/`-danger`/`-sm`, `.alert-*`, `.badge--*`, `.meta-grid`, `.table-wrap` with `table.data`, `.field`, `.form-actions`, `.notice`). Every page must work at phone width (about 390px) with no sideways scrolling of the page: wide tables go in `.table-wrap`.
