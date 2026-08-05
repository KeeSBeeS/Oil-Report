<?php
declare(strict_types=1);

namespace App\Repositories;

use App\Core\AccessScope;
use App\Core\Database;

final class SiteRepository
{
    /** All sites for a client, newest activity aside, alphabetical. */
    public function forClient(int $clientId): array
    {
        return Database::select(
            'SELECT s.*,
                    (SELECT COUNT(*) FROM assets a WHERE a.site_id = s.id) AS unit_count
               FROM sites s
              WHERE s.client_id = ?
              ORDER BY s.name',
            [$clientId]
        );
    }

    /**
     * Every site, grouped for the admin listing, with client name and unit
     * count. Optionally limited to an AccessScope (unused for staff).
     */
    public function allWithClient(?AccessScope $scope = null): array
    {
        $sql = 'SELECT s.*, c.name AS client_name,
                       (SELECT COUNT(*) FROM assets a WHERE a.site_id = s.id) AS unit_count
                  FROM sites s
                  JOIN clients c ON c.id = s.client_id
                 WHERE 1 = 1';
        $params = [];

        if ($scope !== null) {
            // Sites are visible if the client is granted, or the site itself is,
            // or any unit under it is. Unit-level is not expressible here without
            // a join, so a bare unit grant does not surface the parent site row
            // in this admin listing (it still surfaces the unit under Units).
            [$pred, $p] = $scope->predicate(['client'=>'s.client_id','site'=>'s.id']);
            $sql .= ' AND ' . $pred;
            $params = array_merge($params, $p);
        }

        $sql .= ' ORDER BY c.name, s.name';
        return Database::select($sql, $params);
    }

    /** Lightweight list (id, client_id, name) of active sites for form pickers. */
    public function allBrief(): array
    {
        return Database::select(
            'SELECT id, client_id, name FROM sites WHERE is_active = 1 ORDER BY name'
        );
    }

    public function find(int $id, ?AccessScope $scope = null): ?array
    {
        $sql = 'SELECT s.*, c.name AS client_name
                  FROM sites s JOIN clients c ON c.id = s.client_id
                 WHERE s.id = ?';
        $params = [$id];

        if ($scope !== null) {
            [$pred, $p] = $scope->predicate(['client'=>'s.client_id','site'=>'s.id']);
            $sql .= ' AND ' . $pred;
            $params = array_merge($params, $p);
        }
        return Database::selectOne($sql, $params);
    }

    public function create(array $d): int
    {
        return Database::insert(
            'INSERT INTO sites (client_id, name, code, country, region, city, address, is_active)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
            [
                (int) $d['client_id'],
                (string) $d['name'],
                ($d['code'] ?? '') !== ''    ? (string) $d['code']    : null,
                ($d['country'] ?? '') !== '' ? (string) $d['country'] : null,
                ($d['region'] ?? '') !== ''  ? (string) $d['region']  : null,
                ($d['city'] ?? '') !== ''    ? (string) $d['city']    : null,
                ($d['address'] ?? '') !== '' ? (string) $d['address'] : null,
                (int) ($d['is_active'] ?? 1),
            ]
        );
    }

    public function update(int $id, array $d): void
    {
        Database::execute(
            'UPDATE sites SET name = ?, code = ?, country = ?, region = ?, city = ?,
                    address = ?, is_active = ?
              WHERE id = ?',
            [
                (string) $d['name'],
                ($d['code'] ?? '') !== ''    ? (string) $d['code']    : null,
                ($d['country'] ?? '') !== '' ? (string) $d['country'] : null,
                ($d['region'] ?? '') !== ''  ? (string) $d['region']  : null,
                ($d['city'] ?? '') !== ''    ? (string) $d['city']    : null,
                ($d['address'] ?? '') !== '' ? (string) $d['address'] : null,
                (int) ($d['is_active'] ?? 1),
                $id,
            ]
        );
    }

    public function delete(int $id): void
    {
        // Units keep existing but detach (FK ON DELETE SET NULL).
        Database::execute('DELETE FROM sites WHERE id = ?', [$id]);
    }

    public function nameExists(int $clientId, string $name, ?int $exceptId = null): bool
    {
        $sql    = 'SELECT id FROM sites WHERE client_id = ? AND name = ?';
        $params = [$clientId, $name];
        if ($exceptId !== null) {
            $sql .= ' AND id <> ?';
            $params[] = $exceptId;
        }
        return Database::selectOne($sql . ' LIMIT 1', $params) !== null;
    }
}
