<?php
declare(strict_types=1);

namespace App\Repositories;

use App\Core\AccessScope;
use App\Core\Database;

/**
 * The permission matrix store. One row per (user, node) grant.
 */
final class AccessGrantRepository
{
    /** Raw grant rows for a user. */
    public function forUser(int $userId): array
    {
        return Database::select(
            'SELECT scope_type, scope_id, access_level
               FROM access_grants WHERE user_id = ? ORDER BY scope_type, scope_id',
            [$userId]
        );
    }

    /**
     * Resolve a user's grants into an AccessScope (one id-list per tier).
     *
     * @param ?string $level null = all grants (visibility); 'manage' = only the
     *                       grants that also carry the delete/manage capability.
     */
    public function scopeForUser(int $userId, ?string $level = null): AccessScope
    {
        $clients = $sites = $plants = $sections = $units = [];
        foreach ($this->forUser($userId) as $r) {
            if ($level !== null && ($r['access_level'] ?? 'view') !== $level) {
                continue;
            }
            $id = (int) $r['scope_id'];
            switch ($r['scope_type']) {
                case 'client':  $clients[]  = $id; break;
                case 'site':    $sites[]    = $id; break;
                case 'plant':   $plants[]   = $id; break;
                case 'section': $sections[] = $id; break;
                case 'unit':    $units[]    = $id; break;
            }
        }
        return new AccessScope($clients, $sites, $plants, $sections, $units);
    }

    /** The subset of a user's grants that carry the manage (delete) capability. */
    public function manageScopeForUser(int $userId): AccessScope
    {
        return $this->scopeForUser($userId, 'manage');
    }

    /** True when the user has at least one grant. */
    public function hasAny(int $userId): bool
    {
        return Database::selectOne(
            'SELECT 1 FROM access_grants WHERE user_id = ? LIMIT 1',
            [$userId]
        ) !== null;
    }

    /**
     * Replace a user's entire grant set with the supplied nodes, atomically.
     *
     * @param array<int,array{type:string,id:int,level?:string}> $nodes
     */
    public function replaceForUser(int $userId, array $nodes, ?int $grantedBy): void
    {
        Database::transaction(function () use ($userId, $nodes, $grantedBy) {
            Database::execute('DELETE FROM access_grants WHERE user_id = ?', [$userId]);

            $seen = [];
            foreach ($nodes as $n) {
                $type = $n['type'] ?? '';
                $id   = (int) ($n['id'] ?? 0);
                if (!in_array($type, AccessScope::TIERS, true) || $id <= 0) {
                    continue;
                }
                $level = ($n['level'] ?? 'view') === 'manage' ? 'manage' : 'view';
                $key = $type . ':' . $id;
                if (isset($seen[$key])) {
                    continue;
                }
                $seen[$key] = true;
                Database::execute(
                    'INSERT INTO access_grants (user_id, scope_type, scope_id, access_level, granted_by)
                     VALUES (?, ?, ?, ?, ?)',
                    [$userId, $type, $id, $level, $grantedBy]
                );
            }
        });
    }

    public function deleteForUser(int $userId): void
    {
        Database::execute('DELETE FROM access_grants WHERE user_id = ?', [$userId]);
    }
}
