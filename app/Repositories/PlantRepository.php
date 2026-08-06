<?php
declare(strict_types=1);

namespace App\Repositories;

use App\Core\AccessScope;
use App\Core\Database;

final class PlantRepository
{
    /** Admin listing: every plant with client + site names and a section count. */
    public function allWithContext(?AccessScope $scope = null): array
    {
        $sql = 'SELECT p.*, c.name AS client_name, s.name AS site_name,
                       (SELECT COUNT(*) FROM sections se WHERE se.plant_id = p.id) AS section_count,
                       (SELECT COUNT(*) FROM assets a WHERE a.plant_id = p.id) AS unit_count
                  FROM plants p
                  JOIN clients c ON c.id = p.client_id
                  JOIN sites   s ON s.id = p.site_id
                 WHERE 1 = 1';
        $params = [];

        if ($scope !== null) {
            // Visible when the client, site or plant itself is granted.
            [$pred, $p] = $scope->predicate(['client' => 'p.client_id', 'site' => 'p.site_id', 'plant' => 'p.id']);
            $sql .= ' AND ' . $pred;
            $params = array_merge($params, $p);
        }

        $sql .= ' ORDER BY c.name, s.name, p.name';
        return Database::select($sql, $params);
    }

    /** Lightweight list for cascading form pickers. */
    public function allBrief(): array
    {
        return Database::select(
            'SELECT id, client_id, site_id, name FROM plants WHERE is_active = 1 ORDER BY name'
        );
    }

    public function find(int $id, ?AccessScope $scope = null): ?array
    {
        $sql = 'SELECT p.*, c.name AS client_name, s.name AS site_name
                  FROM plants p
                  JOIN clients c ON c.id = p.client_id
                  JOIN sites   s ON s.id = p.site_id
                 WHERE p.id = ?';
        $params = [$id];

        if ($scope !== null) {
            [$pred, $p] = $scope->predicate(['client' => 'p.client_id', 'site' => 'p.site_id', 'plant' => 'p.id']);
            $sql .= ' AND ' . $pred;
            $params = array_merge($params, $p);
        }
        return Database::selectOne($sql, $params);
    }

    public function create(array $d): int
    {
        return Database::insert(
            'INSERT INTO plants (client_id, site_id, name, code, is_active)
             VALUES (?, ?, ?, ?, ?)',
            [
                (int) $d['client_id'],
                (int) $d['site_id'],
                (string) $d['name'],
                ($d['code'] ?? '') !== '' ? (string) $d['code'] : null,
                (int) ($d['is_active'] ?? 1),
            ]
        );
    }

    public function update(int $id, array $d): void
    {
        Database::execute(
            'UPDATE plants SET name = ?, code = ?, is_active = ? WHERE id = ?',
            [
                (string) $d['name'],
                ($d['code'] ?? '') !== '' ? (string) $d['code'] : null,
                (int) ($d['is_active'] ?? 1),
                $id,
            ]
        );
    }

    public function delete(int $id): void
    {
        Database::execute('DELETE FROM plants WHERE id = ?', [$id]);
    }

    public function nameExists(int $siteId, string $name, ?int $exceptId = null): bool
    {
        $sql    = 'SELECT id FROM plants WHERE site_id = ? AND name = ?';
        $params = [$siteId, $name];
        if ($exceptId !== null) {
            $sql .= ' AND id <> ?';
            $params[] = $exceptId;
        }
        return Database::selectOne($sql . ' LIMIT 1', $params) !== null;
    }
}
