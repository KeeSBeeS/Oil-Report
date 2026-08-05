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
<link rel="stylesheet" href="/assets/app.css">
</head>
<body>

<?php if (Auth::check()): ?>
<header class="topbar">
    <div class="topbar-inner">
        <a href="/" class="brand">
            <span class="brand-mark" aria-hidden="true"></span>
            <span class="brand-text">Oil&nbsp;Analysis</span>
        </a>

<?php
        // A grouped dropdown keeps the bar short. Marked active when the current
        // page is any item inside it.
        $orgItems = [
            '/clients'  => 'Clients',
            '/sites'    => 'Sites',
            '/plants'   => 'Plants',
            '/sections' => 'Sections',
        ];
        $orgActive = false;
        foreach ($orgItems as $href => $_) {
            if (str_starts_with($path, $href)) { $orgActive = true; break; }
        }
        ?>
        <nav class="nav" aria-label="Main">
            <?= $nav('/', 'Dashboard') ?>
            <?= $nav('/reports', 'Reports') ?>
            <?= $nav('/samples', 'Samples') ?>
            <?= $nav('/units', 'Units') ?>
            <?php if (Auth::isStaff()): ?>
                <details class="nav-dd">
                    <summary class="nav-link nav-dd-summary<?= $orgActive ? ' is-active' : '' ?>">
                        <span>Clients</span><span class="nav-dd-caret" aria-hidden="true">&#9662;</span>
                    </summary>
                    <div class="nav-dd-menu" role="menu">
                        <?php foreach ($orgItems as $href => $label): ?>
                            <a href="<?= $href ?>" role="menuitem"
                               class="nav-dd-item<?= str_starts_with($path, $href) ? ' is-active' : '' ?>">
                                <?= View::e($label) ?>
                            </a>
                        <?php endforeach; ?>
                    </div>
                </details>
                <?= $nav('/limits', 'Limits') ?>
                <?= $nav('/applications', 'Applications') ?>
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
    <?php foreach ($flash as $type => $message): ?>
        <div class="alert alert-<?= View::e($type) ?>" role="status">
            <?= View::e($message) ?>
        </div>
    <?php endforeach; ?>

    <?= $content ?>
</main>

<?php if (Auth::check()): ?>
<footer class="footer">
    <span>Oil Analysis Reporting Platform</span>
    <span class="footer-sep">&middot;</span>
    <span>Reports are AI-assisted and reviewed by a qualified analyst before release.</span>
</footer>
<?php endif; ?>

<script src="/assets/app.js" defer></script>
</body>
</html>
