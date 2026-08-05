<?php use App\Core\Auth; use App\Core\Config; use App\Core\Csrf; use App\Core\View;
/** @var ?array $user @var array $clients @var array $sites @var array $plants @var array $sections @var array $units @var array $grantSet */
$isNew  = $user === null;
$action = $isNew ? '/users' : '/users/' . (int) $user['id'];
$min    = (int) Config::get('security.password_min_length', 12);
$isSelf = !$isNew && (int) $user['id'] === (int) Auth::id();
$sites    = $sites ?? [];
$plants   = $plants ?? [];
$sections = $sections ?? [];
$units    = $units ?? [];
$grantSet = $grantSet ?? [];
$granted  = static fn(string $key): bool => isset($grantSet[$key]);
$roleNow  = $user['role'] ?? 'client_user';

// ---- Build the Client > Site > Plant > Section > Unit tree for the matrix ----
$group = static function (array $rows, string $key): array {
    $out = [];
    foreach ($rows as $r) { $out[(int) $r[$key]][] = $r; }
    return $out;
};
$sitesByClient   = $group($sites, 'client_id');
$plantsBySite    = $group($plants, 'site_id');
$sectionsByPlant = $group($sections, 'plant_id');

// Units attach at their deepest known level.
$uBySection = $uByPlant = $uBySite = $uByClient = [];
foreach ($units as $u) {
    $secid = (int) ($u['section_id'] ?? 0);
    $pid   = (int) ($u['plant_id'] ?? 0);
    $sid   = (int) ($u['site_id'] ?? 0);
    if     ($secid) { $uBySection[$secid][] = $u; }
    elseif ($pid)   { $uByPlant[$pid][]     = $u; }
    elseif ($sid)   { $uBySite[$sid][]      = $u; }
    else            { $uByClient[(int) $u['client_id']][] = $u; }
}
$unitNode = static function (array $u): array {
    $label = $u['tag'] . (!empty($u['description']) ? ' — ' . $u['description'] : '');
    return ['type' => 'unit', 'id' => (int) $u['id'], 'label' => $label, 'children' => []];
};

// Assemble one node tree per client.
$roots = [];
foreach ($clients as $c) {
    $cid = (int) $c['id'];
    $clientKids = [];
    foreach ($sitesByClient[$cid] ?? [] as $s) {
        $sid = (int) $s['id'];
        $siteKids = [];
        foreach ($plantsBySite[$sid] ?? [] as $p) {
            $pid = (int) $p['id'];
            $plantKids = [];
            foreach ($sectionsByPlant[$pid] ?? [] as $se) {
                $secid = (int) $se['id'];
                $secKids = [];
                foreach ($uBySection[$secid] ?? [] as $u) { $secKids[] = $unitNode($u); }
                $plantKids[] = ['type' => 'section', 'id' => $secid, 'label' => 'Section: ' . $se['name'], 'children' => $secKids];
            }
            foreach ($uByPlant[$pid] ?? [] as $u) { $plantKids[] = $unitNode($u); }
            $siteKids[] = ['type' => 'plant', 'id' => $pid, 'label' => 'Plant: ' . $p['name'], 'children' => $plantKids];
        }
        foreach ($uBySite[$sid] ?? [] as $u) { $siteKids[] = $unitNode($u); }
        $clientKids[] = ['type' => 'site', 'id' => $sid, 'label' => 'Site: ' . $s['name'], 'children' => $siteKids];
    }
    foreach ($uByClient[$cid] ?? [] as $u) { $clientKids[] = $unitNode($u); }
    $roots[] = ['type' => 'client', 'id' => $cid, 'name' => $c['name'], 'children' => $clientKids];
}

// Recursive renderer for the nested nodes below a client.
$renderNode = static function (array $node) use (&$renderNode, $granted): void {
    $key     = $node['type'] . ':' . $node['id'];
    $checked = $granted($key);
    echo '<div class="perm-node-wrap">';
    echo '<label class="checkbox perm-node"><input type="checkbox" name="grants[]" value="' . $key . '"'
        . ($checked ? ' checked' : '') . '><span>' . View::e($node['label']) . '</span></label>';
    if (!empty($node['children'])) {
        echo '<div class="perm-children">';
        foreach ($node['children'] as $child) { $renderNode($child); }
        echo '</div>';
    }
    echo '</div>';
};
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
                    Tick the level to grant. Access flows <strong>downward</strong> through
                    Client › Site › Plant › Section › Unit: granting a level covers everything
                    beneath it, so ticking a higher level disables (because it already includes)
                    the levels under it. Leave everything unticked to fall back to the primary
                    client above.
                </p>

                <?php if (empty($clients)): ?>
                    <p class="muted">No clients exist yet.</p>
                <?php else: ?>
                    <div class="perm-tree">
                    <?php foreach ($roots as $root):
                        $rkey = 'client:' . $root['id'];
                        $rchecked = $granted($rkey);
                    ?>
                        <details class="perm-client" <?= $rchecked ? 'open' : '' ?>>
                            <summary>
                                <label class="checkbox perm-node">
                                    <input type="checkbox" name="grants[]" value="<?= $rkey ?>" <?= $rchecked ? 'checked' : '' ?>>
                                    <span><strong><?= View::e($root['name']) ?></strong> — entire client</span>
                                </label>
                            </summary>
                            <div class="perm-children">
                                <?php foreach ($root['children'] as $child) { $renderNode($child); } ?>
                                <?php if (empty($root['children'])): ?>
                                    <p class="tiny muted">No sites, plants, sections or units yet for this client.</p>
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
.perm-tree { border:1px solid var(--border,#d7dbe0); border-radius:8px; padding:.25rem .5rem; max-height:460px; overflow:auto; }
.perm-client > summary { cursor:pointer; padding:.4rem .2rem; list-style:none; }
.perm-client > summary::-webkit-details-marker { display:none; }
.perm-client { border-bottom:1px solid var(--border,#eee); }
.perm-client:last-child { border-bottom:0; }
.perm-children { padding-left:1.3rem; border-left:1px dotted var(--border,#d7dbe0); margin-left:.35rem; }
.perm-node-wrap { padding:.05rem 0; }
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

    var tree = matrix ? matrix.querySelector('.perm-tree') : null;
    if (!tree) return;

    // The container element that represents one node (client or any level below).
    function containerOf(input) {
        return input.closest('.perm-node-wrap') || input.closest('.perm-client');
    }
    // That node's own direct children wrapper, if any.
    function childrenWrap(container) {
        for (var i = 0; i < container.children.length; i++) {
            if (container.children[i].classList && container.children[i].classList.contains('perm-children')) {
                return container.children[i];
            }
        }
        return null;
    }

    // Downward inheritance at any depth: a checked node disables every checkbox
    // beneath it, since the broader grant already covers them. Disabled boxes
    // don't submit, so only the top-most ticked node in each branch is stored.
    function apply() {
        var all = tree.querySelectorAll('input[type=checkbox]');
        all.forEach(function (i) { i.disabled = false; });
        all.forEach(function (i) {
            if (!i.checked) return;
            var c = containerOf(i);
            if (!c) return;
            var w = childrenWrap(c);
            if (!w) return;
            w.querySelectorAll('input[type=checkbox]').forEach(function (ch) { ch.disabled = true; });
        });
    }

    tree.addEventListener('change', function (e) {
        if (e.target && e.target.matches('input[type=checkbox]')) apply();
    });
    apply();
})();
</script>
