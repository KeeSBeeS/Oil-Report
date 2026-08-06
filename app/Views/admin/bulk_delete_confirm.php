<?php use App\Core\Csrf; use App\Core\View;
/** @var string $kind @var int $count @var string $action @var string $cancel @var string $email */
$noun = $kind === 'report' ? 'report' : 'sample';
?>

<div class="page-head">
    <div>
        <h1>Confirm deletion</h1>
        <p class="sub">You are about to delete <strong><?= (int) $count ?></strong> <?= View::e($noun) ?>(s). This cannot be undone.</p>
    </div>
    <div class="page-actions"><a href="<?= View::e($cancel) ?>" class="btn">Cancel</a></div>
</div>

<div class="card" style="max-width:460px;">
    <div class="card-body">
        <p>For security, we emailed a 6-digit confirmation code to
           <strong><?= View::e($email) ?></strong>. Enter it below to delete the selected
           <?= View::e($noun) ?>(s).
           <?php if ($kind === 'report'): ?><br><span class="tiny muted">The samples they came from are kept.</span><?php endif; ?>
        </p>

        <form method="post" action="<?= View::e($action) ?>" autocomplete="off">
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
                <button type="submit" class="btn btn-danger">Delete <?= (int) $count ?> <?= View::e($noun) ?>(s)</button>
                <a href="<?= View::e($cancel) ?>" class="btn">Cancel</a>
            </div>
        </form>
    </div>
</div>
