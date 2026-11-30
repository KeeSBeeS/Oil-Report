<?php use App\Core\View; ?>
<div class="card">
    <div class="card-body" style="text-align:center;padding:3rem 1.5rem;">
        <div class="mono" style="font-size:2.5rem;font-weight:600;color:var(--muted-2);"><?= View::e($code) ?></div>
        <h1 style="margin-top:.5rem;"><?= View::e($title) ?></h1>
        <p class="muted"><?= View::e($message) ?></p>
        <a href="/" class="btn btn-primary mt-2">Back to the dashboard</a>
    </div>
</div>
