<?php use App\Core\Csrf; use App\Core\View;
/** @var array $settings @var array $queue */ ?>

<div class="page-head">
    <div>
        <h1>Settings</h1>
        <p class="sub">Company details for reports, the review policy, and system status.</p>
    </div>
    <div class="page-actions"><a href="/settings/updates" class="btn">Updates</a></div>
</div>

<div class="card" style="max-width:620px;">
    <div class="card-head"><h2>Company details</h2></div>
    <div class="card-body">
        <form method="post" action="/settings">
            <?= Csrf::field() ?>

            <div class="field">
                <label for="company_name">Company name</label>
                <input type="text" id="company_name" name="company_name"
                       value="<?= View::e($settings['company_name'] ?? '') ?>">
                <p class="hint">Shown on reports when a client has no letterhead image set.</p>
            </div>

            <div class="grid-2">
                <div class="field">
                    <label for="company_email">Email</label>
                    <input type="email" id="company_email" name="company_email"
                           value="<?= View::e($settings['company_email'] ?? '') ?>">
                </div>
                <div class="field">
                    <label for="company_phone">Phone</label>
                    <input type="text" id="company_phone" name="company_phone"
                           value="<?= View::e($settings['company_phone'] ?? '') ?>">
                </div>
            </div>

            <div class="grid-2">
                <div class="field">
                    <label for="report_prefix">Report number prefix</label>
                    <input type="text" id="report_prefix" name="report_prefix" maxlength="10"
                           value="<?= View::e($settings['report_prefix'] ?? 'OA') ?>">
                    <p class="hint">Next number: <span class="mono"><?= View::e($settings['report_next_no'] ?? '1001') ?></span></p>
                </div>
                <div class="field">
                    <label for="ai_model">Model</label>
                    <input type="text" id="ai_model" name="ai_model"
                           value="<?= View::e($settings['ai_model'] ?? 'gpt-4o') ?>">
                    <p class="hint">Must be a vision-capable model. Recorded on every report.</p>
                </div>
            </div>

            <div class="field">
                <label class="checkbox">
                    <input type="checkbox" name="require_review" value="1"
                        <?= ($settings['require_review'] ?? '1') === '1' ? 'checked' : '' ?>>
                    <span>Require analyst review before a report can be released</span>
                </label>
                <p class="hint">
                    Strongly recommended. With this off, reports go straight to approved and
                    can be released without anyone checking the numbers.
                </p>
            </div>

            <div class="form-actions">
                <button type="submit" class="btn btn-primary">Save settings</button>
            </div>
        </form>
    </div>
</div>

<div class="card" style="max-width:620px;">
    <div class="card-head">
        <h2>Queue status</h2>
        <a href="/audit" class="btn btn-sm">Audit log</a>
    </div>
    <div class="card-body">
        <div class="meta-grid">
            <div class="meta-item"><dt>Queued</dt><dd class="mono"><?= (int) $queue['queued'] ?></dd></div>
            <div class="meta-item"><dt>Running</dt><dd class="mono"><?= (int) $queue['running'] ?></dd></div>
            <div class="meta-item"><dt>Completed</dt><dd class="mono"><?= (int) $queue['done'] ?></dd></div>
            <div class="meta-item">
                <dt>Failed</dt>
                <dd class="mono" style="<?= (int) $queue['failed'] > 0 ? 'color:var(--critical);' : '' ?>">
                    <?= (int) $queue['failed'] ?>
                </dd>
            </div>
        </div>

        <div class="notice mt-2">
            <strong>Cron must be running for analysis to happen.</strong>
            If jobs stay queued, the cron entry is missing or the PHP path is wrong. Set it in
            DirectAdmin under Advanced Features &rarr; Cron Jobs:
            <div class="mono tiny mt-1" style="word-break:break-all;">
                <?php if (defined('OAR_HOME')): ?>
                    * * * * * /usr/local/bin/php <?= View::e(OAR_HOME) ?>/cron.php &gt;&gt; <?= View::e(OAR_HOME) ?>/shared/storage/logs/worker.log 2&gt;&amp;1
                <?php else: ?>
                    * * * * * /usr/local/bin/php /home/USERNAME/cron/worker.php &gt;&gt; /home/USERNAME/storage/logs/worker.log 2&gt;&amp;1
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>
