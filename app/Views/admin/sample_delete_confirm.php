<?php use App\Core\Csrf; use App\Core\View;
/** @var array $sample @var string $email */
$id = (int) $sample['id'];
?>

<div class="page-head">
    <div>
        <h1>Confirm sample deletion</h1>
        <p class="sub">Deleting a sample also removes its report, images and stored PDF. This cannot be undone.</p>
    </div>
    <div class="page-actions"><a href="/samples/<?= $id ?>" class="btn">Cancel</a></div>
</div>

<div class="card" style="max-width:460px;">
    <div class="card-body">
        <p>For security, we emailed a 6-digit confirmation code to
           <strong><?= View::e($email) ?></strong>. Enter it below to delete
           <strong>sample #<?= $id ?><?= !empty($sample['original_name']) ? ' (' . View::e($sample['original_name']) . ')' : '' ?></strong>.
        </p>

        <form method="post" action="/samples/<?= $id ?>/delete/confirm" autocomplete="off">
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
                <button type="submit" class="btn btn-danger">Delete sample</button>
                <a href="/samples/<?= $id ?>" class="btn">Cancel</a>
            </div>
        </form>

        <form method="post" action="/samples/<?= $id ?>/delete" class="mt-2">
            <?= Csrf::field() ?>
            <button type="submit" class="btn btn-sm btn-ghost">Send a new code</button>
        </form>
    </div>
</div>
