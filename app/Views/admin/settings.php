<?php use App\Core\Csrf; use App\Core\View;
/** @var array $settings @var array $queue */
$s = static fn(string $k, string $d = ''): string => View::e($settings[$k] ?? $d);
$provider = $settings['ai_provider'] ?? 'openai';
$method   = $settings['mail_method'] ?? 'mail';
$mailOn   = ($settings['mail_enabled'] ?? '1') === '1';
$hasKey   = static fn(string $k): bool => trim((string) ($settings[$k] ?? '')) !== '';
// A masked placeholder tells the admin a secret is already stored without leaking it.
$secretPh = static fn(bool $set): string => $set ? '•••••••• stored — leave blank to keep' : 'Not set';
$logoH    = (int) ($settings['report_logo_height'] ?? 40);
?>

<div class="page-head">
    <div>
        <h1>Settings</h1>
        <p class="sub">Branding, the AI provider and keys, email delivery and the review policy.</p>
    </div>
</div>

<form method="post" action="/settings" enctype="multipart/form-data" style="max-width:720px;">
    <?= Csrf::field() ?>

    <!-- ================= Company details ================= -->
    <div class="card">
        <div class="card-head"><h2>Company details</h2></div>
        <div class="card-body">
            <div class="field">
                <label for="company_name">Company name</label>
                <input type="text" id="company_name" name="company_name" value="<?= $s('company_name') ?>">
                <p class="hint">Shown on reports when a client has no letterhead image set.</p>
            </div>

            <div class="field">
                <label for="company_address1">Address</label>
                <input type="text" id="company_address1" name="company_address1"
                       value="<?= $s('company_address1') ?>" placeholder="Line 1 (street / unit)">
            </div>
            <div class="grid-2">
                <div class="field">
                    <input type="text" name="company_address2" aria-label="Address line 2"
                           value="<?= $s('company_address2') ?>" placeholder="Line 2 (suburb)">
                </div>
                <div class="field">
                    <input type="text" name="company_address3" aria-label="Address line 3"
                           value="<?= $s('company_address3') ?>" placeholder="Line 3 (city, code, country)">
                </div>
            </div>

            <div class="grid-2">
                <div class="field">
                    <label for="company_email">Email</label>
                    <input type="email" id="company_email" name="company_email" value="<?= $s('company_email') ?>">
                </div>
                <div class="field">
                    <label for="company_website">Website</label>
                    <input type="text" id="company_website" name="company_website" value="<?= $s('company_website') ?>">
                </div>
            </div>
            <div class="grid-2">
                <div class="field">
                    <label for="company_phone">Phone</label>
                    <input type="text" id="company_phone" name="company_phone" value="<?= $s('company_phone') ?>">
                </div>
                <div class="field">
                    <label for="company_phone2">Alternate phone</label>
                    <input type="text" id="company_phone2" name="company_phone2" value="<?= $s('company_phone2') ?>">
                </div>
            </div>
        </div>
    </div>

    <!-- ================= Report branding ================= -->
    <div class="card">
        <div class="card-head"><h2>Report branding</h2></div>
        <div class="card-body">
            <div class="field">
                <label>Platform logo</label>
                <?php $logo = $settings['platform_logo_path'] ?? ''; ?>
                <div style="display:flex;align-items:center;gap:1rem;margin-bottom:.5rem;flex-wrap:wrap;">
                    <div style="background:#fff;border:1px solid var(--line);border-radius:6px;padding:6px;min-width:96px;min-height:54px;display:flex;align-items:center;justify-content:center;">
                        <?php if ($logo !== ''): ?>
                            <img id="logoPreview" src="/settings/logo?v=<?= urlencode(substr($logo, -8)) ?>" alt="Logo preview"
                                 style="height:<?= $logoH ?>px;width:auto;max-width:260px;display:block;">
                        <?php else: ?>
                            <img id="logoPreview" alt="Logo preview" style="height:<?= $logoH ?>px;width:auto;max-width:260px;display:none;">
                            <span id="logoPreviewEmpty" class="tiny muted">No logo yet</span>
                        <?php endif; ?>
                    </div>
                    <?php if ($logo !== ''): ?>
                        <label class="checkbox" style="font-weight:400;">
                            <input type="checkbox" name="remove_platform_logo" value="1"><span>Remove</span>
                        </label>
                    <?php endif; ?>
                </div>
                <input type="file" id="platform_logo" name="platform_logo" accept="image/png,image/jpeg">
                <p class="hint">PNG or JPG, under 5&nbsp;MB. Shown in the report header. It is downscaled automatically; drag the slider to set its exact printed height — the preview updates live.</p>
            </div>

            <div class="grid-2">
                <div class="field">
                    <label for="report_logo_height">Logo height on report</label>
                    <div style="display:flex;align-items:center;gap:.6rem;">
                        <input type="range" id="report_logo_height" name="report_logo_height"
                               min="16" max="90" step="1" value="<?= $logoH ?>" style="flex:1;">
                        <span id="logoHV" class="mono tiny" style="min-width:46px;text-align:right;"><?= $logoH ?>px</span>
                    </div>
                    <p class="hint">≈36–44&nbsp;px keeps it neat. The preview above shows the real size.</p>
                </div>
                <div class="field">
                    <label for="report_prefix">Report number prefix</label>
                    <input type="text" id="report_prefix" name="report_prefix" maxlength="10" value="<?= $s('report_prefix', 'OA') ?>">
                    <p class="hint">Next number: <span class="mono"><?= $s('report_next_no', '1001') ?></span></p>
                </div>
            </div>

            <div class="field">
                <label for="report_footer">Report footer</label>
                <textarea id="report_footer" name="report_footer" rows="4"
                          placeholder="Leave blank to use the built-in disclaimer."><?= $s('report_footer') ?></textarea>
                <p class="hint">Printed at the bottom of every report PDF.</p>
            </div>
        </div>
    </div>

    <!-- ================= AI provider ================= -->
    <div class="card">
        <div class="card-head"><h2>AI provider &amp; model</h2></div>
        <div class="card-body">
            <div class="field">
                <label for="ai_provider">Provider used to read the lab PDFs</label>
                <select id="ai_provider" name="ai_provider" data-ai-provider>
                    <option value="openai"    <?= $provider === 'openai' ? 'selected' : '' ?>>OpenAI (GPT)</option>
                    <option value="anthropic" <?= $provider === 'anthropic' ? 'selected' : '' ?>>Anthropic (Claude)</option>
                </select>
                <p class="hint">The measured values, limits and severity are still calculated in PHP either way.</p>
            </div>

            <div data-ai-panel="openai" class="ai-panel">
                <div class="grid-2">
                    <div class="field">
                        <label for="openai_model">OpenAI model</label>
                        <input type="text" id="openai_model" name="openai_model"
                               value="<?= $s('openai_model') ?>" placeholder="gpt-4.1">
                        <p class="hint">Must accept PDF/image input, e.g. gpt-4.1 or gpt-4o.</p>
                    </div>
                    <div class="field">
                        <label for="openai_api_key">OpenAI API key</label>
                        <input type="password" id="openai_api_key" name="openai_api_key" autocomplete="off"
                               placeholder="<?= View::e($secretPh($hasKey('openai_api_key'))) ?>">
                        <p class="hint">From platform.openai.com. Stored in the database.</p>
                    </div>
                </div>
            </div>

            <div data-ai-panel="anthropic" class="ai-panel">
                <div class="grid-2">
                    <div class="field">
                        <label for="anthropic_model">Claude model</label>
                        <input type="text" id="anthropic_model" name="anthropic_model"
                               value="<?= $s('anthropic_model') ?>" placeholder="claude-opus-4-5">
                        <p class="hint">e.g. claude-opus-4-5 (best) or claude-haiku-4-5 (cheaper).</p>
                    </div>
                    <div class="field">
                        <label for="anthropic_api_key">Anthropic API key</label>
                        <input type="password" id="anthropic_api_key" name="anthropic_api_key" autocomplete="off"
                               placeholder="<?= View::e($secretPh($hasKey('anthropic_api_key'))) ?>">
                        <p class="hint">From console.anthropic.com. Stored in the database.</p>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- ================= Email ================= -->
    <div class="card">
        <div class="card-head"><h2>Email</h2></div>
        <div class="card-body">
            <div class="field">
                <label class="checkbox">
                    <input type="checkbox" name="mail_enabled" value="1" <?= $mailOn ? 'checked' : '' ?>>
                    <span>Enable email (required to confirm sample deletions)</span>
                </label>
            </div>

            <div class="grid-2">
                <div class="field">
                    <label for="mail_method">Delivery method</label>
                    <select id="mail_method" name="mail_method" data-mail-method>
                        <option value="mail" <?= $method === 'mail' ? 'selected' : '' ?>>PHP mail() — local server</option>
                        <option value="smtp" <?= $method === 'smtp' ? 'selected' : '' ?>>SMTP — external relay</option>
                    </select>
                    <p class="hint">Try PHP mail() first; use SMTP if it doesn't deliver.</p>
                </div>
                <div class="field">
                    <label for="mail_from_name">From name</label>
                    <input type="text" id="mail_from_name" name="mail_from_name" value="<?= $s('mail_from_name', 'Oil Analysis Reports') ?>">
                </div>
            </div>

            <div class="field">
                <label for="mail_from_email">From address</label>
                <input type="email" id="mail_from_email" name="mail_from_email" value="<?= $s('mail_from_email') ?>"
                       placeholder="reports@yourdomain.co.za">
                <p class="hint">Use an address on your own domain so it isn't treated as spam.</p>
            </div>

            <div data-mail-panel="smtp" class="ai-panel">
                <div class="grid-2">
                    <div class="field">
                        <label for="smtp_host">SMTP host</label>
                        <input type="text" id="smtp_host" name="smtp_host" value="<?= $s('smtp_host') ?>" placeholder="mail.yourdomain.co.za">
                    </div>
                    <div class="field">
                        <label for="smtp_port">Port</label>
                        <input type="number" id="smtp_port" name="smtp_port" value="<?= $s('smtp_port', '587') ?>" min="1" max="65535">
                    </div>
                </div>
                <div class="grid-2">
                    <div class="field">
                        <label for="smtp_user">SMTP username</label>
                        <input type="text" id="smtp_user" name="smtp_user" value="<?= $s('smtp_user') ?>" autocomplete="off">
                    </div>
                    <div class="field">
                        <label for="smtp_pass">SMTP password</label>
                        <input type="password" id="smtp_pass" name="smtp_pass" autocomplete="off"
                               placeholder="<?= View::e($secretPh($hasKey('smtp_pass'))) ?>">
                    </div>
                </div>
                <div class="field" style="max-width:220px;">
                    <label for="smtp_encryption">Encryption</label>
                    <select id="smtp_encryption" name="smtp_encryption">
                        <?php $enc = $settings['smtp_encryption'] ?? 'tls'; ?>
                        <option value="tls" <?= $enc === 'tls' ? 'selected' : '' ?>>STARTTLS (port 587)</option>
                        <option value="ssl" <?= $enc === 'ssl' ? 'selected' : '' ?>>SSL (port 465)</option>
                        <option value=""    <?= $enc === '' ? 'selected' : '' ?>>None</option>
                    </select>
                </div>
            </div>
        </div>
    </div>

    <!-- ================= Workflow ================= -->
    <div class="card">
        <div class="card-head"><h2>Review policy</h2></div>
        <div class="card-body">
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
        </div>
    </div>

    <div class="form-actions" style="position:sticky;bottom:0;background:var(--paper);padding:.75rem 0;">
        <button type="submit" class="btn btn-primary">Save settings</button>
    </div>
</form>

<!-- ================= Queue status ================= -->
<div class="card" style="max-width:720px;">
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

<script>
// Show only the panel(s) relevant to the chosen AI provider and mail method.
(function () {
    function toggle(selectSel, panelAttr, valueMap) {
        var sel = document.querySelector(selectSel);
        if (!sel) return;
        function sync() {
            document.querySelectorAll('[' + panelAttr + ']').forEach(function (p) {
                var want = p.getAttribute(panelAttr);
                p.style.display = valueMap(sel.value, want) ? '' : 'none';
            });
        }
        sel.addEventListener('change', sync);
        sync();
    }
    // AI: show the matching provider panel only.
    toggle('[data-ai-provider]', 'data-ai-panel', function (v, want) { return v === want; });
    // Mail: SMTP panel only when method = smtp.
    toggle('[data-mail-method]', 'data-mail-panel', function (v, want) { return v === want; });

    // Live logo sizing: the slider updates the px label AND the preview height.
    var slider  = document.getElementById('report_logo_height');
    var label   = document.getElementById('logoHV');
    var preview = document.getElementById('logoPreview');
    if (slider) {
        var applyH = function () {
            var v = slider.value;
            if (label)   { label.textContent = v + 'px'; }
            if (preview) { preview.style.height = v + 'px'; }
        };
        slider.addEventListener('input', applyH);
        slider.addEventListener('change', applyH);
        applyH();
    }

    // Preview a freshly chosen logo file immediately, at the current height.
    var file  = document.getElementById('platform_logo');
    var empty = document.getElementById('logoPreviewEmpty');
    if (file && preview) {
        file.addEventListener('change', function () {
            var f = file.files && file.files[0];
            if (!f) { return; }
            var reader = new FileReader();
            reader.onload = function (e) {
                preview.src = e.target.result;
                preview.style.display = 'block';
                if (slider) { preview.style.height = slider.value + 'px'; }
                if (empty)  { empty.style.display = 'none'; }
            };
            reader.readAsDataURL(f);
        });
    }
})();
</script>
