<?php
/** @var string $content */
/** @var string $title */
/** @var array  $flash */

use App\Core\Auth;
use App\Core\Csrf;
use App\Core\Request;
use App\Core\View;

$path = Request::path();
$nav = static function (string $href, string $label) use ($path): string {
    $active = $href === '/' ? $path === '/' : str_starts_with($path, $href);
    return sprintf(
        '<a href="%s" class="nav-link%s"><span class="nav-ico" aria-hidden="true"></span><span>%s</span></a>',
        $href,
        $active ? ' is-active' : '',
        View::e($label)
    );
};
$authed = Auth::check();

// Cache-buster: append the asset's last-modified time so a new deploy is always
// picked up instead of a stale cached copy (which makes the layout look broken).
$assetVer = static function (string $rel): string {
    $doc = (string) ($_SERVER['DOCUMENT_ROOT'] ?? '');
    $mtime = $doc !== '' ? @filemtime($doc . $rel) : false;
    return $rel . '?v=' . ($mtime !== false ? $mtime : date('Ymd'));
};
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title><?= View::e($title) ?> &middot; Oil Analysis</title>
<link rel="stylesheet" href="<?= View::e($assetVer('/assets/app.css')) ?>">
</head>
<body class="app<?= $authed ? '' : ' app-bare' ?>">

<?php if ($authed): ?>
<input type="checkbox" id="nav-toggle" class="nav-toggle" hidden>

<aside class="sidebar">
    <a href="/" class="brand">
        <span class="brand-mark" aria-hidden="true"></span>
        <span class="brand-text">Oil&nbsp;Analysis</span>
    </a>

    <nav class="side-nav" aria-label="Main">
        <div class="nav-group">
            <?= $nav('/', 'Dashboard') ?>
            <?= $nav('/reports', 'Reports') ?>
            <?= $nav('/samples', 'Samples') ?>
            <?= $nav('/units', 'Units') ?>
        </div>

        <?php if (Auth::isStaff()): ?>
            <div class="nav-group">
                <span class="nav-group-label">Organisation</span>
                <?= $nav('/clients', 'Clients') ?>
                <?= $nav('/sites', 'Sites') ?>
                <?= $nav('/plants', 'Plants') ?>
                <?= $nav('/sections', 'Sections') ?>
            </div>
            <div class="nav-group">
                <span class="nav-group-label">Configuration</span>
                <?= $nav('/limits', 'Limits') ?>
                <?= $nav('/applications', 'Applications') ?>
            </div>
        <?php endif; ?>

        <?php if (Auth::isAdmin()): ?>
            <div class="nav-group">
                <span class="nav-group-label">Administration</span>
                <?= $nav('/users', 'Users') ?>
                <?= $nav('/settings', 'Settings') ?>
            </div>
        <?php endif; ?>
    </nav>

    <div class="side-user">
        <div class="who">
            <span class="user-name"><?= View::e(Auth::user()['full_name'] ?? '') ?></span>
            <span class="role-chip"><?= View::e(str_replace('_', ' ', (string) Auth::role())) ?></span>
        </div>
        <form method="post" action="/logout" class="inline">
            <?= Csrf::field() ?>
            <button type="submit" class="btn btn-ghost btn-sm">Sign out</button>
        </form>
    </div>
</aside>

<label for="nav-toggle" class="nav-backdrop" aria-hidden="true"></label>
<?php endif; ?>

<div class="main-col">
    <?php if ($authed): ?>
    <header class="mobilebar">
        <label for="nav-toggle" class="hamburger" aria-label="Open menu"><span></span></label>
        <a href="/" class="brand"><span class="brand-text">Oil&nbsp;Analysis</span></a>
    </header>
    <?php endif; ?>

    <main class="<?= $authed ? 'shell' : 'shell shell-bare' ?>">
        <?php foreach ($flash as $type => $message): ?>
            <div class="alert alert-<?= View::e($type) ?>" role="status">
                <?= View::e($message) ?>
            </div>
        <?php endforeach; ?>

        <?= $content ?>
    </main>

    <?php if ($authed): ?>
    <footer class="footer">
        <span>Oil Analysis Reporting Platform</span>
        <span class="footer-sep">&middot;</span>
        <span>Reports are AI-assisted and reviewed by a qualified analyst before release.</span>
    </footer>
    <?php endif; ?>
</div>

<script src="<?= View::e($assetVer('/assets/app.js')) ?>" defer></script>
</body>
</html>
