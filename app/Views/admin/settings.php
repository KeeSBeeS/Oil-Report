<?php use App\Core\Csrf; use App\Core\View; use App\Services\ReportLetterhead; use App\Services\Ai\AiSettings;
/** @var array $settings @var array $queue @var ?string $letterhead @var bool $customLetterhead */ ?>

<div class="page-head">
    <div>
        <h1>Settings</h1>
        <p class="sub">The report letterhead, the review policy, and system status.</p>
    </div>
    <div class="page-actions"><a href="/settings/updates" class="btn">Updates</a></div>
</div>

<form method="post" action="/settings" enctype="multipart/form-data">
    <?= Csrf::field() ?>

<div class="card" style="max-width:860px;">
    <div class="card-head">
        <h2>Report letterhead</h2>
        <a href="/settings/letterhead/preview" class="btn btn-sm" target="_blank" rel="noopener">Preview a sample report</a>
    </div>
    <div class="card-body">
        <p class="small mt-0">Reports are laid out like the RapidX ViscoPen reports: this letterhead across the top of the
            first page, and the company details and disclaimer in the footer of every page. Empty fields use the
            standard details shown in grey.</p>

        <div class="letterhead-preview">
            <img src="<?= View::e($letterhead) ?>" alt="The letterhead at the top of every report">
        </div>
        <div class="grid-2 mt-1">
            <div class="field">
                <label for="letterhead">Letterhead image</label>
                <input type="file" id="letterhead" name="letterhead" accept="image/png,image/jpeg">
                <p class="hint">PNG or JPG, under 5 MB. A wide banner of 2200 &times; 300 px, like the one above, fits best.
                    A client's logo is shown next to the report title on their reports.</p>
            </div>
            <div class="field">
                <?php if ($customLetterhead): ?>
                    <label class="checkbox mt-2">
                        <input type="checkbox" name="remove_letterhead" value="1">
                        <span>Go back to the standard letterhead</span>
                    </label>
                <?php else: ?>
                    <p class="hint mt-2">The standard letterhead is in use.</p>
                <?php endif; ?>
            </div>
        </div>

        <?php
        $field = static function (string $key, string $label, string $type = 'text') use ($settings): string {
            return '<div class="field"><label for="' . $key . '">' . View::e($label) . '</label>'
                . '<input type="' . $type . '" id="' . $key . '" name="' . $key . '" maxlength="' . ReportLetterhead::MAX_LENGTH[$key] . '"'
                . ' value="' . View::e($settings[$key] ?? '') . '" placeholder="' . View::e(ReportLetterhead::DEFAULTS[$key] !== '' ? ReportLetterhead::DEFAULTS[$key] : 'Not shown on reports') . '"></div>';
        };
        ?>
        <div class="grid-2">
            <?= $field('report_company', 'Company') ?>
            <?= $field('report_phone', 'Phone') ?>
            <?= $field('report_address', 'Address') ?>
            <?= $field('report_email', 'Email', 'email') ?>
            <?= $field('report_website', 'Website') ?>
            <?= $field('report_disclaimer', 'Disclaimer line') ?>
        </div>
    </div>
</div>

<?php
$provider = AiSettings::provider($settings);
$keySaved = static fn (string $key): bool => trim((string) ($settings[$key] ?? '')) !== '';
?>
<div class="card" style="max-width:860px;" id="ai">
    <div class="card-head"><h2>AI for reading lab reports</h2></div>
    <div class="card-body">
        <p class="small mt-0">New lab reports are read by the AI chosen here: it copies the measured values and writes the
            summary. The ratings themselves always come from your limits, never from the AI. Keys are stored on the
            server and never shown again.</p>

        <div class="field">
            <label>Provider</label>
            <?php foreach (AiSettings::PROVIDERS as $value => $label): ?>
                <label class="checkbox">
                    <input type="radio" name="ai_provider" value="<?= View::e($value) ?>" <?= $provider === $value ? 'checked' : '' ?>>
                    <span><?= View::e($label) ?><?= $value === 'anthropic' ? ': reads the PDF itself, including scanned reports' : ': reads the text of the PDF only' ?></span>
                </label>
            <?php endforeach; ?>
        </div>

        <div class="grid-2">
            <div class="field">
                <label for="anthropic_api_key">Claude API key</label>
                <input type="password" id="anthropic_api_key" name="anthropic_api_key" autocomplete="off" spellcheck="false"
                       placeholder="<?= $keySaved('anthropic_api_key') ? 'Saved. Leave empty to keep it.' : 'sk-ant-...' ?>">
                <p class="hint">Create one at console.anthropic.com → API keys.
                    <?php if ($keySaved('anthropic_api_key')): ?>
                        <label class="checkbox mt-1"><input type="checkbox" name="remove_anthropic_api_key" value="1"><span>Remove the saved key</span></label>
                    <?php endif; ?>
                </p>
            </div>
            <div class="field">
                <label for="anthropic_model">Claude model</label>
                <select id="anthropic_model" name="anthropic_model">
                    <?php foreach (AiSettings::CLAUDE_MODELS as $value => $label): ?>
                        <option value="<?= View::e($value) ?>" <?= AiSettings::claudeModel($settings) === $value ? 'selected' : '' ?>><?= View::e($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>

        <div class="grid-2">
            <div class="field">
                <label for="openai_api_key">OpenAI API key</label>
                <input type="password" id="openai_api_key" name="openai_api_key" autocomplete="off" spellcheck="false"
                       placeholder="<?= $keySaved('openai_api_key') ? 'Saved. Leave empty to keep it.' : (AiSettings::openAiKey($settings) !== '' ? 'Set in config.php. Enter one to replace it.' : 'sk-...') ?>">
                <?php if ($keySaved('openai_api_key')): ?>
                    <p class="hint"><label class="checkbox"><input type="checkbox" name="remove_openai_api_key" value="1"><span>Remove the saved key</span></label></p>
                <?php endif; ?>
            </div>
            <div class="field">
                <label for="ai_model">OpenAI model</label>
                <input type="text" id="ai_model" name="ai_model" value="<?= View::e(AiSettings::openAiModel($settings)) ?>">
                <p class="hint">Recorded on every report.</p>
            </div>
        </div>

        <div class="form-actions">
            <button type="submit" class="btn btn-primary">Save settings</button>
            <button type="submit" class="btn" formaction="/settings/ai/test">Save and test the connection</button>
        </div>
    </div>
</div>

<div class="card" style="max-width:860px;">
    <div class="card-head"><h2>Reports</h2></div>
    <div class="card-body">
            <div class="grid-2">
                <div class="field">
                    <label for="report_prefix">Report number prefix</label>
                    <input type="text" id="report_prefix" name="report_prefix" maxlength="10"
                           value="<?= View::e($settings['report_prefix'] ?? 'OA') ?>">
                    <p class="hint">Next number: <span class="mono"><?= View::e($settings['report_next_no'] ?? '1001') ?></span></p>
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
    </div>
</div>
</form>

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
