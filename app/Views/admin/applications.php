<?php use App\Core\Csrf; use App\Core\View;
/** @var array $applications */
$e = static fn($v): string => View::e($v);
?>

<div class="page-head">
    <div>
        <h1>Applications</h1>
        <p class="sub">
            An application is an equipment type. It decides which limit set a sample is judged
            against, so add one before uploading samples for a new kind of equipment.
        </p>
    </div>
</div>

<div class="card" style="max-width:620px;">
    <div class="card-head"><h2>Add an application</h2></div>
    <div class="card-body">
        <form method="post" action="/applications/save">
            <?= Csrf::field() ?>
            <div class="grid-2">
                <div class="field">
                    <label for="label">Name</label>
                    <input type="text" id="label" name="label" required
                           placeholder="e.g. Trunnion Bearing">
                </div>
                <div class="field">
                    <label for="sort_order">Sort order</label>
                    <input type="number" id="sort_order" name="sort_order" value="100" min="0" step="10">
                    <p class="hint">Lower numbers appear first in dropdowns.</p>
                </div>
            </div>
            <p class="hint">
                A short code is generated from the name (e.g. &ldquo;Trunnion Bearing&rdquo; becomes
                <code>trunnion_bearing</code>). The code is what limits are stored against and
                cannot be changed later, so pick the name carefully.
            </p>
            <div class="form-actions">
                <button type="submit" class="btn btn-accent">Add application</button>
            </div>
        </form>
    </div>
</div>

<div class="card">
    <div class="card-head"><h2>Existing applications</h2></div>
    <div class="card-body">
        <?php if ($applications === []): ?>
            <p class="empty">
                No applications are stored yet. The platform is falling back to its built-in list &mdash;
                run <code>database/migration-002.sql</code> to enable editing.
            </p>
        <?php else: ?>
            <table class="table">
                <thead>
                    <tr>
                        <th>Name</th>
                        <th>Code</th>
                        <th class="r">Order</th>
                        <th>Active</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($applications as $a): ?>
                    <tr>
                        <form method="post" action="/applications/save" class="inline">
                            <?= Csrf::field() ?>
                            <input type="hidden" name="id" value="<?= (int) $a['id'] ?>">
                            <td>
                                <input type="text" name="label" value="<?= $e($a['label']) ?>"
                                       style="max-width:220px;">
                            </td>
                            <td><code><?= $e($a['code']) ?></code></td>
                            <td class="r">
                                <input type="number" name="sort_order" value="<?= (int) $a['sort_order'] ?>"
                                       style="max-width:80px;" min="0" step="10">
                            </td>
                            <td>
                                <label class="checkbox">
                                    <input type="checkbox" name="is_active" value="1"
                                        <?= (int) $a['is_active'] === 1 ? 'checked' : '' ?>>
                                    <span>Shown</span>
                                </label>
                            </td>
                            <td class="actions">
                                <button type="submit" class="btn btn-sm">Save</button>
                        </form>
                        <?php if ($a['code'] !== 'other'): ?>
                            <form method="post" action="/applications/<?= (int) $a['id'] ?>/delete"
                                  class="inline"
                                  onsubmit="return confirm('Remove <?= $e($a['label']) ?>? If it is in use it will be hidden instead of deleted.');">
                                <?= Csrf::field() ?>
                                <button type="submit" class="btn btn-sm btn-danger">Remove</button>
                            </form>
                        <?php endif; ?>
                            </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            <p class="hint">
                An application that is already used by a unit or a limit is deactivated rather than
                deleted, so existing reports keep resolving their labels.
            </p>
        <?php endif; ?>
    </div>
</div>
