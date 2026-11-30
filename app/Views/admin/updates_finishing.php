<?php use App\Core\View;
/** @var string $version */ ?>

<div class="card" style="max-width:560px;margin:2rem auto;">
    <div class="card-body" style="text-align:center;padding:2.5rem 1.5rem;">
        <h1 class="mt-0">Finishing the update</h1>
        <p class="muted">The server is starting <span class="mono"><?= View::e($version) ?></span>.
            This can take up to a minute on shared hosting. This page reloads by itself; there's no need to do anything.</p>
    </div>
</div>
