<?php use App\Core\Csrf; use App\Core\View;
/** @var array $settings @var array $queue */ ?>

<div class="page-head">
    <div>
        <h1>Settings</h1>
        <p class="sub">Company details for reports, the review policy, and system status.</p>
    </div>
</div>

<div class="card" style="max-width:620px;">
    <div class="card-head"><h2>Company details</h2></div>
    <div class="card-body">
        <form method="post" action="/settings" enctype="multipart/form-data">
            <?= Csrf::field() ?>

            <!-- Platform logo -->
            <div class="field">
                <label>Platform logo</label>
                <?php $logo = $settings['platform_logo_path'] ?? ''; ?>
                <?php if ($logo !== ''): ?>
                    <div style="display:flex;align-items:center;gap:1rem;margin-bottom:.5rem;">
                        <img src="/settings/logo?v=<?= urlencode(substr($logo, -8)) ?>" alt="Current logo"
                             style="max-height:56px;max-width:220px;background:#fff;border:1px solid var(--border,#d7dbe0);border-radius:6px;padding:4px;">
                        <label class="checkbox" style="font-weight:400;">
                            <input type="checkbox" name="remove_platform_logo" value="1"><span>Remove</span>
                        </label>
                    </div>
                <?php endif; ?>
                <input type="file" id="platform_logo" name="platform_logo" accept="image/png,image/jpeg">
                <p class="hint">PNG or JPG, under 5&nbsp;MB. Appears on the header of generated report PDFs.</p>
            </div>

            <div class="field">
                <label for="company_name">Company name</label>
                <input type="text" id="company_name" name="company_name"
                       value="<?= View::e($settings['company_name'] ?? '') ?>">
                <p class="hint">Shown on reports when a client has no letterhead image set.</p>
            </div>

            <!-- Address -->
            <div class="field">
                <label for="company_address1">Address</label>
                <input type="text" id="company_address1" name="company_address1"
                       value="<?= View::e($settings['company_address1'] ?? '') ?>" placeholder="Line 1 (street / unit)">
            </div>
            <div class="grid-2">
                <div class="field">
                    <input type="text" name="company_address2" aria-label="Address line 2"
                           value="<?= View::e($settings['company_address2'] ?? '') ?>" placeholder="Line 2 (suburb)">
                </div>
                <div class="field">
                    <input type="text" name="company_address3" aria-label="Address line 3"
                           value="<?= View::e($settings['company_address3'] ?? '') ?>" placeholder="Line 3 (city, code, country)">
                </div>
            </div>

            <div class="grid-2">
                <div class="field">
                    <label for="company_email">Email</label>
                    <input type="email" id="company_email" name="company_email"
                           value="<?= View::e($settings['company_email'] ?? '') ?>">
                </div>
                <div class="field">
                    <label for="company_website">Website</label>
                    <input type="text" id="company_website" name="company_website"
                           value="<?= View::e($settings['company_website'] ?? '') ?>">
                </div>
            </div>

            <div class="grid-2">
                <div class="field">
                    <label for="company_phone">Phone</label>
                    <input type="text" id="company_phone" name="company_phone"
                           value="<?= View::e($settings['company_phone'] ?? '') ?>">
                </div>
                <div class="field">
                    <label for="company_phone2">Alternate phone</label>
                    <input type="text" id="company_phone2" name="company_phone2"
                           value="<?= View::e($settings['company_phone2'] ?? '') ?>">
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

            <!-- Report footer -->
            <div class="field">
                <label for="report_footer">Report footer</label>
                <textarea id="report_footer" name="report_footer" rows="4"
                          placeholder="Leave blank to use the built-in disclaimer."><?= View::e($settings['report_footer'] ?? '') ?></textarea>
                <p class="hint">Printed at the bottom of every report PDF. Leave blank to use the standard "how to read this report" disclaimer.</p>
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
                * * * * * /usr/local/bin/php /home/USERNAME/cron/worker.php &gt;&gt; /home/USERNAME/storage/logs/worker.log 2&gt;&amp;1
            </div>
        </div>
    </div>
</div>
