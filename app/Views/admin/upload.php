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

            <div class="grid-3">
                <div class="field">
                    <label for="machine_hours">Machine hours</label>
                    <input type="number" id="machine_hours" name="machine_hours" min="0" step="1">
                </div>
                <div class="field">
                    <label for="oil_hours">Oil hours</label>
                    <input type="number" id="oil_hours" name="oil_hours" min="0" step="1">
                </div>
                <div class="field">
                    <label>&nbsp;</label>
                    <label class="checkbox">
                        <input type="checkbox" name="oil_changed" value="1">
                        <span>Oil was changed at this sample</span>
                    </label>
                </div>
            </div>

            <div class="form-actions">
                <button type="submit" class="btn btn-accent">Upload and analyse</button>
                <a href="/samples" class="btn">Cancel</a>
            </div>
        </form>
    </div>
</div>
