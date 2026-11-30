<?php use App\Core\Auth; use App\Core\Config; use App\Core\Csrf; use App\Core\View;
/** @var ?array $user @var array $clients */
$isNew  = $user === null;
$action = $isNew ? '/users' : '/users/' . (int) $user['id'];
$min    = (int) Config::get('security.password_min_length', 12);
$isSelf = !$isNew && (int) $user['id'] === (int) Auth::id();
?>

<div class="page-head">
    <div>
        <h1><?= $isNew ? 'Add a user' : View::e($user['full_name']) ?></h1>
        <p class="sub">
            <?= $isNew
                ? 'Set a temporary password and share it over a secure channel, not email.'
                : 'Leave the password blank to keep the current one.' ?>
        </p>
    </div>
    <div class="page-actions"><a href="/users" class="btn">Back to users</a></div>
</div>

<div class="card" style="max-width:620px;">
    <div class="card-body">
        <form method="post" action="<?= $action ?>" autocomplete="off">
            <?= Csrf::field() ?>

            <div class="field">
                <label for="full_name">Full name</label>
                <input type="text" id="full_name" name="full_name" required
                       value="<?= View::e($user['full_name'] ?? '') ?>">
            </div>

            <div class="field">
                <label for="email">Email address</label>
                <input type="email" id="email" name="email" required
                       value="<?= View::e($user['email'] ?? '') ?>">
                <p class="hint">This is their sign-in username.</p>
            </div>

            <div class="grid-2">
                <div class="field">
                    <label for="role">Role</label>
                    <select id="role" name="role" required <?= $isSelf ? 'disabled' : '' ?>>
                        <option value="client_user" <?= ($user['role'] ?? 'client_user') === 'client_user' ? 'selected' : '' ?>>
                            Client user — sees only released reports for one client
                        </option>
                        <option value="analyst" <?= ($user['role'] ?? '') === 'analyst' ? 'selected' : '' ?>>
                            Analyst — uploads, reviews and releases for all clients
                        </option>
                        <option value="admin" <?= ($user['role'] ?? '') === 'admin' ? 'selected' : '' ?>>
                            Administrator — full access including users and settings
                        </option>
                    </select>
                    <?php if ($isSelf): ?>
                        <input type="hidden" name="role" value="<?= View::e($user['role']) ?>">
                        <p class="hint">You cannot change your own role.</p>
                    <?php endif; ?>
                </div>

                <div class="field">
                    <label for="client_id">Client</label>
                    <select id="client_id" name="client_id">
                        <option value="">None — staff account</option>
                        <?php foreach ($clients as $c): ?>
                            <option value="<?= (int) $c['id'] ?>"
                                <?= (int) ($user['client_id'] ?? 0) === (int) $c['id'] ? 'selected' : '' ?>>
                                <?= View::e($c['name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <p class="hint">Required for client users. Ignored for staff.</p>
                </div>
            </div>

            <div class="field">
                <label for="password"><?= $isNew ? 'Temporary password' : 'New password' ?></label>
                <input type="password" id="password" name="password" autocomplete="new-password"
                       <?= $isNew ? 'required' : '' ?> minlength="<?= $min ?>">
                <p class="hint">
                    At least <?= $min ?> characters.
                    <?= $isNew ? '' : 'Leave blank to keep the current password.' ?>
                </p>
            </div>

            <div class="field">
                <label class="checkbox">
                    <input type="checkbox" name="is_active" value="1"
                        <?= $isNew || (int) ($user['is_active'] ?? 1) === 1 ? 'checked' : '' ?>
                        <?= $isSelf ? 'disabled' : '' ?>>
                    <span>Active — disabled accounts cannot sign in</span>
                </label>
                <?php if ($isSelf): ?>
                    <input type="hidden" name="is_active" value="1">
                <?php endif; ?>
            </div>

            <?php if ($isNew): ?>
                <div class="field">
                    <label class="checkbox">
                        <input type="checkbox" name="must_change_pw" value="1" checked>
                        <span>Require a password change at first sign-in</span>
                    </label>
                </div>
            <?php endif; ?>

            <div class="form-actions">
                <button type="submit" class="btn btn-primary"><?= $isNew ? 'Create user' : 'Save changes' ?></button>
                <a href="/users" class="btn">Cancel</a>
            </div>
        </form>
    </div>
</div>
