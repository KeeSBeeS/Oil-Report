<?php use App\Core\Csrf; ?>
<div class="login-card">
    <div class="login-brand">
        <span class="brand-mark" aria-hidden="true"></span>
        <div>
            <h1>Oil Analysis Reports</h1>
            <p class="sub">Sign in to continue</p>
        </div>
    </div>

    <form method="post" action="/login" autocomplete="on">
        <?= Csrf::field() ?>

        <div class="field">
            <label for="email">Email address</label>
            <input type="email" id="email" name="email" required autofocus
                   autocomplete="username" inputmode="email">
        </div>

        <div class="field">
            <label for="password">Password</label>
            <input type="password" id="password" name="password" required
                   autocomplete="current-password">
        </div>

        <button type="submit" class="btn btn-primary" style="width:100%;">Sign in</button>
    </form>

    <p class="tiny muted mt-2 mb-0">
        Accounts are created by your administrator. If you cannot sign in, contact them directly.
    </p>
</div>
