<?php use App\Core\Auth; use App\Core\Config; use App\Core\Csrf; ?>
<div class="page-head">
    <div>
        <h1>Change your password</h1>
        <p class="sub">
            <?php if ((int) (Auth::user()['must_change_pw'] ?? 0) === 1): ?>
                Choose a new password before you continue.
            <?php else: ?>
                Pick something long and unique to this platform.
            <?php endif; ?>
        </p>
    </div>
</div>

<div class="card" style="max-width:480px;">
    <div class="card-body">
        <form method="post" action="/account/password">
            <?= Csrf::field() ?>

            <div class="field">
                <label for="current_password">Current password</label>
                <input type="password" id="current_password" name="current_password"
                       required autocomplete="current-password">
            </div>

            <div class="field">
                <label for="new_password">New password</label>
                <input type="password" id="new_password" name="new_password"
                       required autocomplete="new-password"
                       minlength="<?= (int) Config::get('security.password_min_length', 12) ?>">
                <p class="hint">
                    At least <?= (int) Config::get('security.password_min_length', 12) ?> characters.
                    A passphrase of three or four unrelated words works well.
                </p>
            </div>

            <div class="field">
                <label for="confirm_password">Confirm new password</label>
                <input type="password" id="confirm_password" name="confirm_password"
                       required autocomplete="new-password">
            </div>

            <div class="form-actions">
                <button type="submit" class="btn btn-primary">Change password</button>
            </div>
        </form>
    </div>
</div>
