<?php
/** @var string $content */
/** @var string $title */
/** @var array  $flash */

use App\Core\Auth;
use App\Core\Csrf;
use App\Core\Request;
use App\Core\Version;
use App\Core\View;
use App\Updates\Updates;

$path = Request::path();
$version = Version::current();
// Administrators hear about a newer version on every page but the Updates page itself.
$newVersion = str_starts_with($path, '/settings/updates') ? null : Updates::availableForBanner();
$nav = static function (string $href, string $label) use ($path): string {
    $active = $href === '/' ? $path === '/' : str_starts_with($path, $href);
    return sprintf(
        '<a href="%s" class="nav-link%s">%s</a>',
        $href,
        $active ? ' is-active' : '',
        View::e($label)
    );
};
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title><?= View::e($title) ?> &middot; Oil Analysis</title>
<link rel="stylesheet" href="/assets/app.css?v=<?= View::e($version) ?>">
</head>
<body>

<?php if (Auth::check()): ?>
<header class="topbar">
    <div class="topbar-inner">
        <a href="/" class="brand">
            <span class="brand-mark" aria-hidden="true"></span>
            <span class="brand-text">Oil&nbsp;Analysis</span>
        </a>

        <nav class="nav" aria-label="Main">
            <?= $nav('/', 'Dashboard') ?>
            <?= $nav('/reports', 'Reports') ?>
            <?= $nav('/samples', 'Samples') ?>
            <?= $nav('/assets', 'Units') ?>
            <?php if (Auth::isStaff()): ?>
                <?= $nav('/clients', 'Clients') ?>
                <?= $nav('/limits', 'Limits') ?>
            <?php endif; ?>
            <?php if (Auth::isAdmin()): ?>
                <?= $nav('/users', 'Users') ?>
                <?= $nav('/settings', 'Settings') ?>
            <?php endif; ?>
        </nav>

        <div class="topbar-user">
            <span class="user-name"><?= View::e(Auth::user()['full_name'] ?? '') ?></span>
            <span class="role-chip"><?= View::e(str_replace('_', ' ', (string) Auth::role())) ?></span>
            <form method="post" action="/logout" class="inline">
                <?= Csrf::field() ?>
                <button type="submit" class="btn btn-ghost btn-sm">Sign out</button>
            </form>
        </div>
    </div>
</header>
<?php endif; ?>

<main class="<?= Auth::check() ? 'shell' : 'shell shell-bare' ?>">
    <?php if ($newVersion !== null): ?>
        <div class="alert alert-info update-banner" role="status">
            <span>Oil Analysis <?= View::e($newVersion) ?> is available.</span>
            <a href="/settings/updates" class="btn btn-sm">Open Updates</a>
        </div>
    <?php endif; ?>

    <?php foreach ($flash as $type => $message): ?>
        <div class="alert alert-<?= View::e($type) ?>" role="status">
            <?= View::e($message) ?>
        </div>
    <?php endforeach; ?>

    <?= $content ?>
</main>

<?php if (Auth::check()): ?>
<footer class="footer">
    <span>Oil Analysis Reporting Platform <?= View::e($version) ?></span>
    <span class="footer-sep">&middot;</span>
    <span>Reports are AI-assisted and reviewed by a qualified analyst before release.</span>
</footer>
<?php endif; ?>

<script src="/assets/app.js?v=<?= View::e($version) ?>" defer></script>
</body>
</html>
