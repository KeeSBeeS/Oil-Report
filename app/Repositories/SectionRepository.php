<?php
declare(strict_types=1);

namespace App\Repositories;

use App\Core\AccessScope;
use App\Core\Database;

final class SectionRepository
{
    /** Admin listing: every section with client/site/plant names and unit count. */
    public function allWithContext(?AccessScope $scope = null): array
    {
        $sql = 'SELECT se.*, c.name AS client_name, s.name AS site_name, p.name AS plant_name,
                       (SELECT COUNT(*) FROM assets a WHERE a.section_id = se.id) AS unit_count
                  FROM sections se
                  JOIN clients c ON c.id = se.client_id
                  JOIN sites   s ON s.id = se.site_id
                  JOIN plants  p ON p.id = se.plant_id
                 WHERE 1 = 1';
        $params = [];

        if ($scope !== null) {
            [$pred, $p] = $scope->predicate([
                'client'  => 'se.client_id',
                'site'    => 'se.site_id',
                'plant'   => 'se.plant_id',
                'section' => 'se.id',
            ]);
            $sql .= ' AND ' . $pred;
            $params = array_merge($params, $p);
        }

        $sql .= ' ORDER BY c.name, s.name, p.name, se.name';
        return Database::select($sql, $params);
    }

    /** Lightweight list for cascading form pickers. */
    public function allBrief(): array
    {
        return Database::select(
            'SELECT id, client_id, site_id, plant_id, name FROM sections WHERE is_active = 1 ORDER BY name'
        );
    }

    public function find(int $id, ?AccessScope $scope = null): ?array
    {
        $sql = 'SELECT se.*, c.name AS client_name, s.name AS site_name, p.name AS plant_name
                  FROM sections se
                  JOIN clients c ON c.id = se.client_id
                  JOIN sites   s ON s.id = se.site_id
                  JOIN plants  p ON p.id = se.plant_id
                 WHERE se.id = ?';
        $params = [$id];

        if ($scope !== null) {
            [$pred, $p] = $scope->predicate([
                'client'  => 'se.client_id',
                'site'    => 'se.site_id',
                'plant'   => 'se.plant_id',
                'section' => 'se.id',
            ]);
            $sql .= ' AND ' . $pred;
            $params = array_merge($params, $p);
        }
        return Database::selectOne($sql, $params);
    }

    public function create(array $d): int
    {
        return Database::insert(
            'INSERT INTO sections (client_id, site_id, plant_id, name, code, is_active)
             VALUES (?, ?, ?, ?, ?, ?)',
            [
                (int) $d['client_id'],
                (int) $d['site_id'],
                (int) $d['plant_id'],
                (string) $d['name'],
                ($d['code'] ?? '') !== '' ? (string) $d['code'] : null,
                (int) ($d['is_active'] ?? 1),
            ]
        );
    }

    public function update(int $id, array $d): void
    {
        Database::execute(
            'UPDATE sections SET name = ?, code = ?, is_active = ? WHERE id = ?',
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
        Database::execute('DELETE FROM sections WHERE id = ?', [$id]);
    }

    public function nameExists(int $plantId, string $name, ?int $exceptId = null): bool
    {
        $sql    = 'SELECT id FROM sections WHERE plant_id = ? AND name = ?';
        $params = [$plantId, $name];
        if ($exceptId !== null) {
            $sql .= ' AND id <> ?';
            $params[] = $exceptId;
        }
        return Database::selectOne($sql . ' LIMIT 1', $params) !== null;
    }
}
