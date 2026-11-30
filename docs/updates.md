# Updating Oil Analysis

From v1.1.0, Oil Analysis updates itself from **Settings → Updates** (`/settings/updates`). It downloads new versions from GitHub, backs up the database first, and switches back by itself if anything goes wrong. There's no more uploading changed files or importing SQL by hand.

It works like the ISO Command Centre's Update Manager, rebuilt for this plain-PHP app.

## One time only: moving a v1.0.0 site to v1.1.0

A v1.0.0 site keeps its code next to the web folder: `app/`, `cron/`, `database/`, `storage/` and `vendor/` in your home folder, with only `index.php` and `assets/` in `public_html`. v1.1.0 moves the code, settings and stored files into a private folder of their own. This one upgrade uses a setup file. Your data, accounts, uploads, reports and letterheads are kept.

1. **Back up first.** In DirectAdmin, back up the site files and the database.
2. From the **latest release on GitHub** (`KeeSBeeS/Oil-Report` → Releases), download `oil-report-setup.php`, `oil-report-vX.Y.Z.zip` and `oil-report-vX.Y.Z.zip.sha256`.
3. In DirectAdmin's **File Manager**, upload all three into `public_html`, next to the existing `index.php`. **Don't extract the zip.**
4. Open `https://<your site>/oil-report-setup.php`. It says which version is installed and where. Leave the suggested private folder (for example `/home/<user>/oil-report`) unless you have a reason to change it, and click **Move and upgrade**.
5. Click **Sign in and finish the update** and sign in as an **administrator**. The database is backed up, the database changes are applied and the site checks itself. If anything is wrong, it switches back to the old version by itself.

You land on the new **Updates** page.

What the move does:

- The old version becomes `oil-report/releases/v1.0.0/`. The safety nets and the recovery page can still switch back to it.
- `app/config.php` is copied, and `storage/` (uploads, reports, letterheads, logs, sessions) is moved, to `oil-report/shared/`. Every version uses them from there.
- `public_html` now holds a small `index.php` that starts whichever version is current, plus `recovery.php`, `.htaccess` and `assets/`.
- Anything else in your home folder is left where it is.

### After the move: change the cron job

In DirectAdmin → **Cron Jobs**, replace the old `cron/worker.php` job with the one shown on the Updates page under **Background tasks and recovery**:

```text
/usr/local/bin/php /home/<user>/oil-report/cron.php >> /home/<user>/oil-report/shared/storage/logs/worker.log 2>&1
```

It analyses uploaded samples (as before), checks for updates every hour, and undoes an update that was never finished. The old job keeps working until you change it: the move leaves a small `cron/worker.php` behind that runs the new one.

## New installation

1. In DirectAdmin → **MySQL Management**, create an empty database and its user.
2. Upload `oil-report-setup.php`, `oil-report-vX.Y.Z.zip` and its `.sha256` file into `public_html`.
3. Open `https://<your site>/oil-report-setup.php`. Enter the database details, the first administrator's name, email and password (at least 12 characters) and, if you have it, the OpenAI API key. Click **Install**.
4. Add the cron job it shows, then sign in.

Other settings (OpenAI model, upload limits, mail) are in `oil-report/shared/config.php`, which every version shares. Edit it in File Manager.

## First visit to the Updates page

1. **Save the recovery key** shown at the top. It's shown only once. Keep it in your password manager.
2. **Connect GitHub (recommended).** While the repository is public, updates work without a token. But GitHub allows only 60 requests an hour without one, shared by every site on the same server, and a private repository can't be read at all. The page has the steps:
   - On GitHub, go to **Settings → Developer settings → Personal access tokens → Fine-grained tokens → Generate new token**.
   - **Name:** Oil Analysis updates. **Expiry:** up to a year. Put a reminder in your calendar to renew it.
   - **Repository access:** Only select repositories → `KeeSBeeS/Oil-Report`.
   - **Permissions → Repository permissions → Contents:** Read-only.
   - Click **Generate token**, copy it, paste it on the Updates page and click **Save token**.

   The token is stored in `oil-report/shared/github-token.php`, never in the database or its backups.

## Who can update

Administrators (the `admin` role). Analysts and client users can't see the Updates page.

## Installing an update

The site checks GitHub every hour. When there's a new version, administrators see a notice at the top of every page. Open **Updates** and click **Install**:

- The database is backed up first.
- The site is unavailable for a few seconds while it switches. You may briefly see "Finishing the update" or "Oil Analysis is being updated". Both reload by themselves: the hosting can take up to a minute to start serving the new version. Just wait. If you closed the page, opening **Updates** again finishes the update.
- If the new version has a problem, the site switches back by itself and shows you why. Nothing is lost.

## Switching back (rollback)

Under **Installed versions**:

- **With database:** go back to that version, with the database exactly as that version left it. Anything changed since then is lost.
- **Code only:** go back to that version but keep the database as it is.

The last 3 versions and the last 5 backups are kept. v1.0.0 has no Update Manager, so you can't switch to it from this page (you couldn't update again afterwards). The recovery page can, in an emergency.

## If the site won't open at all

Go to `https://<your site>/recovery.php` and enter your recovery key. Choose a version that worked and, if needed, tick **restore the latest database backup**.

After 5 wrong keys, the page locks for 15 minutes.

Lost the key? On the Updates page, click **Create a new recovery key**. The old one stops working.

## On the server

```text
/home/<user>/oil-report/          the private folder (OAR_HOME)
  releases/<version>/             one unpacked version each (the last 3 are kept)
  shared/config.php               settings, kept across versions
  shared/github-token.php         the GitHub token, if saved
  shared/storage/                 uploads, reports, letterheads, logs, sessions
  backups/                        gzipped SQL backups taken before each update and switch (last 5 kept)
  current.php                     the version that runs, e.g. 'v1.1.0'
  tools.php, cron.php             plain-PHP helpers; cron.php runs every minute
  update-pending.php              only while an update is being finished
  update-failed.php               why the last update was undone, until dismissed
  update-history.php              updates and switches (a file, so database restores don't erase it)
  update-check.php                what GitHub said at the last check
  maintenance.php                 only while the site is switching
  recovery-key.php                hash of the recovery key
/home/<user>/public_html/         the web folder
  index.php                       front door: loads releases/<current>/
  recovery.php, .htaccess, assets/
```

The Update Manager writes its own log to `shared/storage/logs/updates.log`, and also records each step in the audit log.

## Publishing a new version (for whoever builds Oil Analysis)

1. Bump `VERSION` (for example `1.1.1`), add the `CHANGELOG.md` entry and merge to `main`. If the database changes, add a migration in `database/migrations/` (see `CLAUDE.md`).
2. On GitHub, open **Actions → Release → Run workflow** on `main` and enter the version, for example `v1.1.1`. Alternatively, push the tag `v1.1.1`.
3. The workflow runs the tests on PHP 8.1 and MySQL 8, builds `oil-report-v1.1.1.zip` (with `vendor/` included, because the hosting has no Composer) and publishes the GitHub release, with `oil-report-setup.php` attached. Within an hour the site shows the update.

To build a release zip locally: `scripts/build-release.sh v1.1.1` (output in `dist/`).
