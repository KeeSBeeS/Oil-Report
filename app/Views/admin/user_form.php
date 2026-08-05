<?php use App\Core\Auth; use App\Core\Config; use App\Core\Csrf; use App\Core\View;
/** @var ?array $user @var array $clients @var array $sites @var array $units @var array $grantSet */
$isNew  = $user === null;
$action = $isNew ? '/users' : '/users/' . (int) $user['id'];
$min    = (int) Config::get('security.password_min_length', 12);
$isSelf = !$isNew && (int) $user['id'] === (int) Auth::id();
$sites    = $sites ?? [];
$units    = $units ?? [];
$grantSet = $grantSet ?? [];
$granted  = static fn(string $key): bool => isset($grantSet[$key]);
$roleNow  = $user['role'] ?? 'client_user';

// Group sites and units under their client for the matrix.
$sitesByClient = [];
foreach ($sites as $s) { $sitesByClient[(int) $s['client_id']][] = $s; }
$unitsByClient = [];
foreach ($units as $u) { $unitsByClient[(int) $u['client_id']][] = $u; }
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

<div class="card" style="max-width:820px;">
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
                    <p class="hint">Primary client for a client user (used as the default access below). Ignored for staff.</p>
                </div>
            </div>

            <!-- ============ Hierarchical permission matrix ============ -->
            <div class="field" id="perm-matrix" <?= $roleNow === 'client_user' ? '' : 'style="display:none;"' ?>>
                <label>Access</label>
                <p class="hint" style="margin-top:0;">
                    Tick the level to grant. Access flows <strong>downward</strong>: a client grant
                    covers all its sites and units; a site grant covers all units at that site; a unit
                    grant covers just that unit. Ticking a higher level fills in everything beneath it.
                    Leave everything unticked to fall back to the primary client above.
                </p>

                <?php if (empty($clients)): ?>
                    <p class="muted">No clients exist yet.</p>
                <?php else: ?>
                    <div class="perm-tree">
                    <?php foreach ($clients as $c):
                        $cid   = (int) $c['id'];
                        $cSites = $sitesByClient[$cid] ?? [];
                        $cUnits = $unitsByClient[$cid] ?? [];
                        // Units grouped by site for nice nesting.
                        $unitsBySite = [];
                        foreach ($cUnits as $u) { $unitsBySite[(int) ($u['site_id'] ?? 0)][] = $u; }
                        $clientChecked = $granted('client:' . $cid);
                    ?>
                        <details class="perm-client" <?= $clientChecked ? 'open' : '' ?>>
                            <summary>
                                <label class="checkbox perm-node" data-level="client">
                                    <input type="checkbox" name="grants[]" value="client:<?= $cid ?>"
                                           <?= $clientChecked ? 'checked' : '' ?>>
                                    <span><strong><?= View::e($c['name']) ?></strong> — entire client</span>
                                </label>
                            </summary>

                            <div class="perm-children">
                                <?php foreach ($cSites as $s):
                                    $sid = (int) $s['id'];
                                    $siteChecked = $granted('site:' . $sid);
                                ?>
                                    <div class="perm-site">
                                        <label class="checkbox perm-node" data-level="site">
                                            <input type="checkbox" name="grants[]" value="site:<?= $sid ?>"
                                                   <?= $siteChecked ? 'checked' : '' ?>>
                                            <span>Site: <strong><?= View::e($s['name']) ?></strong> — all units here</span>
                                        </label>
                                        <div class="perm-children">
                                            <?php foreach (($unitsBySite[$sid] ?? []) as $u):
                                                $uid = (int) $u['id']; ?>
                                                <label class="checkbox perm-node" data-level="unit">
                                                    <input type="checkbox" name="grants[]" value="unit:<?= $uid ?>"
                                                           <?= $granted('unit:' . $uid) ? 'checked' : '' ?>>
                                                    <span><?= View::e($u['tag']) ?><?= !empty($u['description']) ? ' — ' . View::e($u['description']) : '' ?></span>
                                                </label>
                                            <?php endforeach; ?>
                                            <?php if (empty($unitsBySite[$sid])): ?>
                                                <p class="tiny muted">No units at this site.</p>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                <?php endforeach; ?>

                                <?php $noSite = $unitsBySite[0] ?? []; if (!empty($noSite)): ?>
                                    <div class="perm-site">
                                        <p class="tiny muted" style="margin:.3rem 0;">Units not assigned to a site</p>
                                        <div class="perm-children">
                                            <?php foreach ($noSite as $u): $uid = (int) $u['id']; ?>
                                                <label class="checkbox perm-node" data-level="unit">
                                                    <input type="checkbox" name="grants[]" value="unit:<?= $uid ?>"
                                                           <?= $granted('unit:' . $uid) ? 'checked' : '' ?>>
                                                    <span><?= View::e($u['tag']) ?><?= !empty($u['description']) ? ' — ' . View::e($u['description']) : '' ?></span>
                                                </label>
                                            <?php endforeach; ?>
                                        </div>
                                    </div>
                                <?php endif; ?>

                                <?php if (empty($cSites) && empty($cUnits)): ?>
                                    <p class="tiny muted">No sites or units yet for this client.</p>
                                <?php endif; ?>
                            </div>
                        </details>
                    <?php endforeach; ?>
                    </div>
                <?php endif; ?>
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

<style>
.perm-tree { border:1px solid var(--border,#d7dbe0); border-radius:8px; padding:.25rem .5rem; max-height:420px; overflow:auto; }
.perm-client > summary { cursor:pointer; padding:.4rem .2rem; list-style:none; }
.perm-client > summary::-webkit-details-marker { display:none; }
.perm-client { border-bottom:1px solid var(--border,#eee); }
.perm-client:last-child { border-bottom:0; }
.perm-children { padding-left:1.4rem; }
.perm-site { padding:.15rem 0; }
.perm-node { display:flex; align-items:flex-start; gap:.4rem; margin:.15rem 0; font-weight:400; }
.perm-node input[disabled] + span { color:var(--muted,#8a8f98); }
</style>
<script>
(function () {
    var roleSel = document.getElementById('role');
    var matrix  = document.getElementById('perm-matrix');
    if (roleSel && matrix) {
        var toggle = function () { matrix.style.display = (roleSel.value === 'client_user') ? '' : 'none'; };
        roleSel.addEventListener('change', toggle);
        toggle();
    }

    // Downward inheritance: ticking a node disables (and visually greys) every
    // checkbox beneath it, since a broader grant already covers them.
    var tree = matrix ? matrix.querySelector('.perm-tree') : null;
    if (!tree) return;

    function childInputs(fromNode) {
        // The nearest .perm-children that follows this node in the DOM subtree.
        var scope = fromNode.closest('details, .perm-site');
        if (!scope) return [];
        var wrap = scope.querySelector('.perm-children');
        return wrap ? Array.prototype.slice.call(wrap.querySelectorAll('input[type=checkbox]')) : [];
    }

    function apply() {
        // Reset
        tree.querySelectorAll('input[type=checkbox]').forEach(function (i) { i.disabled = false; });
        // Client-level checks disable everything under that client.
        tree.querySelectorAll('.perm-node[data-level=client] input:checked').forEach(function (i) {
            childInputs(i.closest('.perm-node')).forEach(function (c) { if (c !== i) c.disabled = true; });
        });
        // Site-level checks disable that site's units.
        tree.querySelectorAll('.perm-node[data-level=site] input:checked').forEach(function (i) {
            if (i.disabled) return; // already covered by a client grant
            childInputs(i.closest('.perm-node')).forEach(function (c) { if (c !== i) c.disabled = true; });
        });
    }

    tree.addEventListener('change', function (e) {
        if (e.target && e.target.matches('input[type=checkbox]')) apply();
    });
    apply();
})();
</script>
