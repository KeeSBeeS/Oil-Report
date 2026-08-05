<?php
declare(strict_types=1);

namespace App\Core;

use App\Repositories\AccessGrantRepository;
use App\Repositories\UserRepository;
use App\Services\AuditService;

/**
 * Authentication + authorisation.
 *
 * Tenancy rule: every client_user is pinned to exactly one client_id.
 * Auth::clientScope() returns that id, or null for admin/analyst who see all.
 * Repositories MUST apply it - do not scope in controllers.
 */
final class Auth
{
    public const ROLE_ADMIN   = 'admin';
    public const ROLE_ANALYST = 'analyst';
    public const ROLE_CLIENT  = 'client_user';

    private static ?array $user = null;
    private static ?AccessScope $scope = null;
    private static bool $scopeResolved = false;

    // -----------------------------------------------------------------
    // Login
    // -----------------------------------------------------------------

    /**
     * @return array{ok:bool, error?:string, user?:array}
     */
    public static function attempt(string $email, string $password): array
    {
        $email = strtolower(trim($email));
        $repo  = new UserRepository();
        $user  = $repo->findByEmail($email);

        // Uniform timing: always run a real bcrypt comparison even when the
        // account does not exist, so response time does not leak validity.
        // This is a valid $2y$12$ hash of a discarded random string, so it
        // can never match any real password.
        $hash = $user['password_hash']
            ?? '$2y$12$cJcjCYWIRQIb0IxyMSt.dOhhkz7fltoQKZBMNs0yxjoBU1dY1k7Yy';

        $valid = password_verify($password, $hash);

        if (!$user || !$valid) {
            if ($user) {
                $repo->recordFailedAttempt((int) $user['id']);
                AuditService::log('login_failed', 'user', (int) $user['id'], 'bad password');
            } else {
                AuditService::log('login_failed', 'user', null, 'unknown email');
            }
            return ['ok' => false, 'error' => 'Those details do not match an account.'];
        }

        if ((int) $user['is_active'] !== 1) {
            AuditService::log('login_blocked', 'user', (int) $user['id'], 'inactive');
            return ['ok' => false, 'error' => 'This account is disabled. Contact your administrator.'];
        }

        if (!empty($user['locked_until']) && strtotime((string) $user['locked_until']) > time()) {
            $mins = (int) ceil((strtotime((string) $user['locked_until']) - time()) / 60);
            return ['ok' => false, 'error' => "Too many failed attempts. Try again in {$mins} minute(s)."];
        }

        // Rehash if PHP's default cost has moved on.
        if (password_needs_rehash($hash, PASSWORD_DEFAULT)) {
            $repo->updatePassword((int) $user['id'], password_hash($password, PASSWORD_DEFAULT));
        }

        $repo->clearFailedAttempts((int) $user['id']);

        return ['ok' => true, 'user' => $user];
    }

    /** Establish the authenticated session. */
    public static function login(array $user): void
    {
        Session::regenerate();
        Csrf::rotate();

        Session::set('user_id',   (int) $user['id']);
        Session::set('role',      (string) $user['role']);
        Session::set('client_id', $user['client_id'] !== null ? (int) $user['client_id'] : null);
        Session::set('full_name', (string) $user['full_name']);

        self::$user = $user;
        self::$scope = null;
        self::$scopeResolved = false;

        (new UserRepository())->recordLogin((int) $user['id']);
        AuditService::log('login_success', 'user', (int) $user['id']);
    }

    public static function logout(): void
    {
        $id = self::id();
        if ($id) {
            AuditService::log('logout', 'user', $id);
        }
        Session::destroy();
        self::$user = null;
        self::$scope = null;
        self::$scopeResolved = false;
    }

    // -----------------------------------------------------------------
    // State
    // -----------------------------------------------------------------

    public static function check(): bool
    {
        return Session::get('user_id') !== null;
    }

    public static function id(): ?int
    {
        $id = Session::get('user_id');
        return $id === null ? null : (int) $id;
    }

    public static function user(): ?array
    {
        if (self::$user !== null) {
            return self::$user;
        }
        $id = self::id();
        if ($id === null) {
            return null;
        }
        self::$user = (new UserRepository())->findById($id);

        // Account disabled or deleted mid-session: kill it.
        if (self::$user === null || (int) self::$user['is_active'] !== 1) {
            Session::destroy();
            self::$user = null;
        }
        return self::$user;
    }

    public static function role(): ?string
    {
        $r = Session::get('role');
        return $r === null ? null : (string) $r;
    }

    public static function isAdmin(): bool
    {
        return self::role() === self::ROLE_ADMIN;
    }

    /** Admins and analysts both operate on all clients. */
    public static function isStaff(): bool
    {
        return in_array(self::role(), [self::ROLE_ADMIN, self::ROLE_ANALYST], true);
    }

    public static function isClientUser(): bool
    {
        return self::role() === self::ROLE_CLIENT;
    }

    /**
     * THE tenancy key.
     * null  => staff, may see every client
     * int   => client user, may only ever see this client_id
     */
    public static function clientScope(): ?int
    {
        if (self::isStaff()) {
            return null;
        }
        $cid = Session::get('client_id');
        // A client_user with no client_id is a broken record - deny everything.
        return $cid === null ? -1 : (int) $cid;
    }

    /**
     * THE authorisation key for the hierarchical model.
     *
     *   null            => staff (admin/analyst): no restriction, sees all
     *   AccessScope     => a client user: may only see nodes they were granted
     *                      (and everything beneath them, by inheritance)
     *
     * Grants are resolved once per request and cached. If a client user has no
     * explicit grants yet (e.g. before the permission-matrix migration is run)
     * we fall back to their legacy client_id pin, so access never silently
     * breaks - a pinned user keeps whole-client access exactly as before.
     */
    public static function accessScope(): ?AccessScope
    {
        if (self::$scopeResolved) {
            return self::$scope;
        }
        self::$scopeResolved = true;

        if (self::isStaff()) {
            self::$scope = null;
            return null;
        }

        $uid = self::id();
        if ($uid === null) {
            self::$scope = new AccessScope();   // empty => deny
            return self::$scope;
        }

        $scope = (new AccessGrantRepository())->scopeForUser($uid);

        if ($scope->isEmpty()) {
            // Legacy fallback: honour the old one-client pin.
            $cid = Session::get('client_id');
            if ($cid !== null) {
                $scope = new AccessScope([(int) $cid], [], []);
            }
        }

        self::$scope = $scope;
        return self::$scope;
    }

    // -----------------------------------------------------------------
    // Guards
    // -----------------------------------------------------------------

    public static function requireLogin(): void
    {
        if (!self::check() || self::user() === null) {
            Session::flash('warning', 'Sign in to continue.');
            Response::redirect('/login');
        }
        // Force password change before anything else.
        $u = self::user();
        if ($u && (int) $u['must_change_pw'] === 1 && Request::path() !== '/account/password') {
            Response::redirect('/account/password');
        }
    }

    public static function requireStaff(): void
    {
        self::requireLogin();
        if (!self::isStaff()) {
            Response::abort(403, 'This area is for staff accounts.');
        }
    }

    public static function requireAdmin(): void
    {
        self::requireLogin();
        if (!self::isAdmin()) {
            Response::abort(403, 'This area is for administrators.');
        }
    }
}
