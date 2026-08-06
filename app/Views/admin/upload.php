<?php use App\Core\Csrf; use App\Core\View; use App\Services\ElementInfo;
/** @var array $clients @var array $assets */ ?>

<div class="page-head">
    <div>
        <h1>Upload a sample</h1>
        <p class="sub">The PDF is queued for analysis and usually completes within a couple of minutes.</p>
    </div>
</div>

<div class="card" style="max-width:760px;">
    <div class="card-body">
        <form method="post" action="/samples/upload" enctype="multipart/form-data">
            <?= Csrf::field() ?>

            <div class="grid-2">
                <div class="field">
                    <label for="client_id">Client</label>
                    <select id="client_id" name="client_id" required>
                        <option value="">Choose a client</option>
                        <?php foreach ($clients as $c): ?>
                            <option value="<?= (int) $c['id'] ?>"><?= View::e($c['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="field">
                    <label for="asset_id">Unit</label>
                    <select id="asset_id" name="asset_id" disabled>
                        <option value="">Choose a unit (optional)</option>
                        <?php foreach ($assets as $a): ?>
                            <option value="<?= (int) $a['id'] ?>" data-client="<?= (int) $a['client_id'] ?>">
                                <?= View::e($a['tag']) ?> — <?= View::e(ElementInfo::applicationLabel((string) $a['application'])) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <p class="hint">Linking a unit applies its application-specific limits. Strongly recommended.</p>
                </div>
            </div>

            <div class="grid-2">
                <div class="field">
                    <label for="application">Application for this sample</label>
                    <select id="application" name="application">
                        <option value="">Use the unit's application</option>
                        <?php foreach (($applications ?? []) as $code => $label): ?>
                            <option value="<?= View::e($code) ?>"><?= View::e($label) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <p class="hint">
                        This selects the limit set the results are judged against. One lab report
                        often covers several components &mdash; upload each as its own sample and
                        set the application here. It can still be corrected during review.
                    </p>
                </div>

                <div class="field">
                    <label for="component_label">Component label <span class="dim">(optional)</span></label>
                    <input type="text" id="component_label" name="component_label"
                           placeholder="e.g. Mill 2 Gearbox">
                    <p class="hint">
                        Useful when one PDF covers several components on the same unit, so each
                        report is identifiable.
                    </p>
                </div>
            </div>

            <div class="field">
                <label for="pdf">Laboratory report (PDF)</label>
                <input type="file" id="pdf" name="pdf" accept="application/pdf,.pdf" required>
                <p class="hint">
                    Must be a text-based PDF from the laboratory. Scanned or photographed reports
                    have no text layer and cannot be read.
                </p>
            </div>

            <div class="grid-2">
                <div class="field">
                    <label for="lab_name">Laboratory</label>
                    <input type="text" id="lab_name" name="lab_name" placeholder="e.g. WearCheck">
                </div>
                <div class="field">
                    <label for="lab_sample_no">Lab sample number</label>
                    <input type="text" id="lab_sample_no" name="lab_sample_no">
                </div>
            </div>

            <details class="field">
                <summary class="hint" style="cursor:pointer;">
                    Optional dates &mdash; only if the report does not carry them
                </summary>
                <p class="hint">
                    The sample date is read from the laboratory PDF, so you normally leave these
                    blank. Fill them in only when the report has no date on it.
                </p>
                <div class="grid-2">
                    <div class="field">
                        <label for="sample_date">Sampled on</label>
                        <input type="date" id="sample_date" name="sample_date">
                    </div>
                    <div class="field">
                        <label for="received_date">Received on</label>
                        <input type="date" id="received_date" name="received_date">
                    </div>
                </div>
            </details>

            <div class="form-actions">
                <button type="submit" class="btn btn-accent">Upload and analyse</button>
                <a href="/samples" class="btn">Cancel</a>
            </div>
        </form>
    </div>
</div>
