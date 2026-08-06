<?php use App\Core\Csrf; use App\Core\View;
/** @var array $report @var string $email */
$id = (int) $report['id'];
$label = $report['report_no'] ?: ('#' . $id);
?>

<div class="page-head">
    <div>
        <h1>Confirm report deletion</h1>
        <p class="sub">This removes the report and its PDF. The sample it was generated from is kept.</p>
    </div>
    <div class="page-actions"><a href="/reports/<?= $id ?>" class="btn">Cancel</a></div>
</div>

<div class="card" style="max-width:460px;">
    <div class="card-body">
        <p>For security, we emailed a 6-digit confirmation code to
           <strong><?= View::e($email) ?></strong>. Enter it below to delete report
           <strong><?= View::e($label) ?></strong><?= !empty($report['tag']) ? ' (unit ' . View::e($report['tag']) . ')' : '' ?>.
        </p>

        <form method="post" action="/reports/<?= $id ?>/delete/confirm" autocomplete="off">
            <?= Csrf::field() ?>
            <div class="field">
                <label for="code">Confirmation code</label>
                <input type="text" id="code" name="code" inputmode="numeric" pattern="[0-9]*"
                       maxlength="6" required autofocus
                       style="font-size:1.4rem;letter-spacing:.4em;font-family:var(--mono);max-width:200px;"
                       placeholder="------">
                <p class="hint">The code expires 15 minutes after it was sent.</p>
            </div>

            <div class="form-actions">
                <button type="submit" class="btn btn-danger">Delete report</button>
                <a href="/reports/<?= $id ?>" class="btn">Cancel</a>
            </div>
        </form>

        <form method="post" action="/reports/<?= $id ?>/delete" class="mt-2">
            <?= Csrf::field() ?>
            <button type="submit" class="btn btn-sm btn-ghost">Send a new code</button>
        </form>
    </div>
</div>
