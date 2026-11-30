<?php use App\Core\Csrf; use App\Core\View;
/**
 * @var bool $available
 * @var string $version
 * @var string $current
 * @var ?array $last
 * @var ?\App\Updates\Release $update
 * @var bool $hasToken
 * @var string $repository
 * @var ?array $pending
 * @var ?array $failure
 * @var array $installed
 * @var array $history
 * @var ?string $newRecoveryKey
 * @var string $home
 */
$when = static fn (?int $time): string => $time ? date('Y-m-d H:i', $time) : 'never';
?>

<div class="page-head">
    <div>
        <h1>Updates</h1>
        <p class="sub">Install new versions from GitHub and switch between installed ones. The database is backed up before every change.</p>
    </div>
    <div class="page-actions"><a href="/settings" class="btn">Back to settings</a></div>
</div>

<?php if (!$available): ?>
<div class="card" style="max-width:720px;">
    <div class="card-body">
        <p class="mt-0">This copy is running <span class="mono"><?= View::e($version) ?></span>.</p>
        <div class="notice">
            Updates only work on the server, where the site was set up with <span class="mono">oil-report-setup.php</span>.
            See <span class="mono">docs/updates.md</span>.
        </div>
    </div>
</div>
<?php return; endif; ?>

<?php if ($newRecoveryKey): ?>
<div class="card updates-key">
    <div class="card-head"><h2>Save your recovery key</h2></div>
    <div class="card-body">
        <p class="mt-0">If Oil Analysis ever won't open, this key lets you switch back to a version that worked at
            <a href="/recovery.php" class="mono">/recovery.php</a>. It is shown <strong>only this once</strong>:
            put it in your password manager now.</p>
        <p class="recovery-key mono"><?= View::e($newRecoveryKey) ?></p>
    </div>
</div>
<?php endif; ?>

<?php if ($failure): ?>
<div class="alert alert-error" role="alert">
    <strong>The update to <?= View::e($failure['version']) ?> was undone<?= !empty($failure['database_restored']) ? ' and the database restored' : '' ?>.</strong>
    Nothing was lost. Reason: <span class="wrap-any"><?= View::e($failure['reason']) ?></span>
    <form method="post" action="/settings/updates/dismiss" class="mt-1">
        <?= Csrf::field() ?>
        <button type="submit" class="btn btn-sm">Dismiss</button>
    </form>
</div>
<?php endif; ?>

<?php if ($pending): ?>
<div class="alert alert-info" role="status">
    Finishing the update from <?= View::e($pending['from']) ?> to <?= View::e($pending['to']) ?>.
    The server can take up to a minute to start the new version; this page reloads by itself.
</div>
<?php endif; ?>

<div class="updates-grid">
    <div class="card">
        <div class="card-head"><h2>This site</h2></div>
        <div class="card-body">
            <div class="meta-grid">
                <div class="meta-item"><dt>Running</dt><dd class="mono"><?= View::e($current) ?></dd></div>
                <div class="meta-item"><dt>Newest on GitHub</dt><dd class="mono"><?= View::e($last['release']['version'] ?? 'not known yet') ?></dd></div>
                <div class="meta-item"><dt>Last checked</dt><dd><?= View::e($when($last['checked_at'] ?? null)) ?></dd></div>
                <div class="meta-item"><dt>Repository</dt><dd class="mono wrap-any"><?= View::e($repository) ?></dd></div>
            </div>

            <?php if (!empty($last['error'])): ?>
                <div class="alert alert-warning mt-2 mb-0"><span class="wrap-any"><?= View::e($last['error']) ?></span></div>
            <?php endif; ?>

            <?php if ($update): ?>
                <div class="notice mt-2">
                    <strong><?= View::e($update->version) ?> is available.</strong>
                    Installing backs up the database, makes the site unavailable for a few seconds, applies the
                    changes and checks the site works. If anything is wrong, it switches back by itself.
                    <?php if (trim($update->notes) !== ''): ?>
                        <details class="mt-1">
                            <summary>What's new</summary>
                            <div class="release-notes"><?= View::e(mb_substr($update->notes, 0, 4000)) ?></div>
                        </details>
                    <?php endif; ?>
                </div>
            <?php elseif (isset($last['release'])): ?>
                <p class="muted small mt-2 mb-0">This is the newest version.</p>
            <?php endif; ?>

            <div class="form-actions updates-actions">
                <?php if ($update && !$pending): ?>
                    <form method="post" action="/settings/updates/install"
                          data-confirm="Install <?= View::e($update->version) ?> now? The site is unavailable for a few seconds.">
                        <?= Csrf::field() ?>
                        <input type="hidden" name="version" value="<?= View::e($update->version) ?>">
                        <button type="submit" class="btn btn-accent">Install <?= View::e($update->version) ?></button>
                    </form>
                <?php endif; ?>
                <form method="post" action="/settings/updates/check">
                    <?= Csrf::field() ?>
                    <button type="submit" class="btn">Check for updates</button>
                </form>
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-head">
            <h2>GitHub token</h2>
            <span class="badge <?= $hasToken ? 'badge--ok' : 'badge--neutral' ?>"><?= $hasToken ? 'Saved' : 'None' ?></span>
        </div>
        <div class="card-body">
            <p class="small mt-0">
                <?php if ($hasToken): ?>
                    A token is saved. Replace it before it expires.
                <?php else: ?>
                    Recommended. Without one, GitHub allows only 60 checks an hour for every site on this server together,
                    and a private repository can't be read at all.
                <?php endif; ?>
            </p>
            <form method="post" action="/settings/updates/token" autocomplete="off">
                <?= Csrf::field() ?>
                <div class="field">
                    <label for="token"><?= $hasToken ? 'New token' : 'Token' ?></label>
                    <input type="password" id="token" name="token" required maxlength="255" spellcheck="false">
                </div>
                <div class="form-actions updates-actions">
                    <button type="submit" class="btn btn-primary">Save token</button>
                </div>
            </form>
            <?php if ($hasToken): ?>
                <form method="post" action="/settings/updates/token/delete" class="mt-1" data-confirm="Remove the saved GitHub token?">
                    <?= Csrf::field() ?>
                    <button type="submit" class="btn btn-sm btn-danger">Remove token</button>
                </form>
            <?php endif; ?>
            <details class="mt-2 small">
                <summary>How to create a token</summary>
                <ol class="updates-steps">
                    <li>On GitHub, open <strong>Settings → Developer settings → Personal access tokens → Fine-grained tokens</strong> and click <strong>Generate new token</strong>.</li>
                    <li>Name it "Oil Analysis updates". Set an expiry of up to a year, and put a reminder in your calendar to renew it.</li>
                    <li>Repository access: <strong>Only select repositories</strong> → <span class="mono wrap-any"><?= View::e($repository) ?></span>.</li>
                    <li>Permissions → Repository permissions → <strong>Contents: Read-only</strong>.</li>
                    <li>Generate the token, copy it, paste it above and click <strong>Save token</strong>.</li>
                </ol>
            </details>
        </div>
    </div>
</div>

<div class="card">
    <div class="card-head"><h2>Installed versions</h2></div>
    <div class="table-wrap">
        <table class="data">
            <thead>
                <tr><th>Version</th><th>Status</th><th class="right">Switch to it</th></tr>
            </thead>
            <tbody>
            <?php foreach ($installed as $row): ?>
                <tr>
                    <td class="mono"><strong><?= View::e($row['version']) ?></strong></td>
                    <td>
                        <?php if ($row['current']): ?>
                            <span class="badge badge--ok">Running now</span>
                        <?php elseif (!$row['can_switch']): ?>
                            <span class="badge badge--neutral">No Update Manager</span>
                        <?php else: ?>
                            <span class="badge badge--neutral">Installed</span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <?php if ($row['can_switch'] && !$pending): ?>
                            <div class="row-actions updates-switch">
                                <?php if ($row['has_backup']): ?>
                                    <form method="post" action="/settings/updates/rollback"
                                          data-confirm="Switch to <?= View::e($row['version']) ?> and put the database back as that version left it? Everything changed since then is lost.">
                                        <?= Csrf::field() ?>
                                        <input type="hidden" name="version" value="<?= View::e($row['version']) ?>">
                                        <input type="hidden" name="mode" value="database">
                                        <button type="submit" class="btn btn-sm btn-danger">With database</button>
                                    </form>
                                <?php endif; ?>
                                <form method="post" action="/settings/updates/rollback"
                                      data-confirm="Switch to <?= View::e($row['version']) ?>, keeping the database as it is now?">
                                    <?= Csrf::field() ?>
                                    <input type="hidden" name="version" value="<?= View::e($row['version']) ?>">
                                    <input type="hidden" name="mode" value="code">
                                    <button type="submit" class="btn btn-sm">Code only</button>
                                </form>
                            </div>
                        <?php elseif (!$row['current'] && !$row['can_switch']): ?>
                            <span class="tiny muted">Only from the recovery page</span>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <div class="card-body">
        <p class="tiny muted mt-0 mb-0">
            <strong>With database</strong> puts the database back exactly as that version left it: anything changed since then is lost.
            <strong>Code only</strong> keeps the database as it is. The last 3 versions and 5 database backups are kept.
        </p>
    </div>
</div>

<div class="card">
    <div class="card-head"><h2>History</h2></div>
    <?php if (!$history): ?>
        <div class="empty"><strong>No updates yet</strong>Updates and switches are listed here.</div>
    <?php else: ?>
    <div class="table-wrap">
        <table class="data">
            <thead><tr><th>When</th><th>What</th><th>From</th><th>To</th><th>By</th></tr></thead>
            <tbody>
            <?php foreach ($history as $entry): ?>
                <tr>
                    <td class="nowrap"><?= View::e($when((int) $entry['at'])) ?></td>
                    <td><?= $entry['type'] === 'update' ? 'Update' : 'Switch back' ?></td>
                    <td class="mono"><?= View::e($entry['from']) ?></td>
                    <td class="mono"><?= View::e($entry['to']) ?></td>
                    <td class="nowrap"><?= View::e($entry['user'] ?? '') ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</div>

<div class="card">
    <div class="card-head"><h2>Background tasks and recovery</h2></div>
    <div class="card-body">
        <p class="small mt-0">This cron job must run every minute (DirectAdmin → Cron Jobs). It analyses uploaded samples,
            checks for updates every hour, and undoes an update that was never finished.</p>
        <div class="mono tiny cron-line">/usr/local/bin/php <?= View::e($home) ?>/cron.php &gt;&gt; <?= View::e($home) ?>/shared/storage/logs/worker.log 2&gt;&amp;1</div>

        <p class="small mt-2">If the site won't open at all, go to <a href="/recovery.php" class="mono">/recovery.php</a> and enter the recovery key.
            Lost the key? Create a new one; the old one stops working.</p>
        <form method="post" action="/settings/updates/recovery-key" data-confirm="Create a new recovery key? The old one stops working.">
            <?= Csrf::field() ?>
            <button type="submit" class="btn btn-sm">Create a new recovery key</button>
        </form>
    </div>
</div>
