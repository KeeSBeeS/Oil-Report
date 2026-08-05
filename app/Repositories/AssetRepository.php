<?php
declare(strict_types=1);

namespace App\Repositories;

use App\Core\AccessScope;
use App\Core\Database;

final class AssetRepository
{
    /**
     * @param int|null         $clientId optional staff filter by client
     * @param AccessScope|null  $scope    null = staff sees all; else granted nodes
     */
    public function forClient(?int $clientId, ?AccessScope $scope): array
    {
        $sql    = 'SELECT a.*, c.name AS client_name, st.name AS site_name
                     FROM assets a
                     JOIN clients c ON c.id = a.client_id
                LEFT JOIN sites   st ON st.id = a.site_id
                    WHERE 1 = 1';
        $params = [];

        if ($scope !== null) {
            [$pred, $p] = $scope->predicate('a.client_id', 'a.site_id', 'a.id');
            $sql .= ' AND ' . $pred;
            $params = array_merge($params, $p);
        }
        if ($clientId !== null) {
            $sql .= ' AND a.client_id = ?';
            $params[] = $clientId;
        }

        return Database::select($sql . ' ORDER BY c.name, st.name, a.tag', $params);
    }

    public function find(int $id, ?AccessScope $scope): ?array
    {
        $sql    = 'SELECT a.*, c.name AS client_name, st.name AS site_name
                     FROM assets a
                     JOIN clients c ON c.id = a.client_id
                LEFT JOIN sites   st ON st.id = a.site_id
                    WHERE a.id = ?';
        $params = [$id];
        if ($scope !== null) {
            [$pred, $p] = $scope->predicate('a.client_id', 'a.site_id', 'a.id');
            $sql .= ' AND ' . $pred;
            $params = array_merge($params, $p);
        }
        return Database::selectOne($sql, $params);
    }

    public function create(array $d): int
    {
        return Database::insert(
            'INSERT INTO assets
                (client_id, site_id, tag, description, manufacturer, model, application,
                 component_type, oil_type, oil_grade, sump_capacity_l, is_active)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [
                (int) $d['client_id'],
                ($d['site_id'] ?? null) ?: null,
                $d['tag'],
                $d['description'] ?: null,
                $d['manufacturer'] ?: null,
                $d['model'] ?: null,
                $d['application'],
                $d['component_type'] ?: null,
                $d['oil_type'] ?: null,
                $d['oil_grade'] ?: null,
                $d['sump_capacity_l'] !== '' ? (float) $d['sump_capacity_l'] : null,
                (int) ($d['is_active'] ?? 1),
            ]
        );
    }

    public function update(int $id, array $d): void
    {
        Database::execute(
            'UPDATE assets SET site_id = ?, tag = ?, description = ?, manufacturer = ?, model = ?,
                    application = ?, component_type = ?, oil_type = ?, oil_grade = ?,
                    sump_capacity_l = ?, is_active = ?
              WHERE id = ?',
            [
                ($d['site_id'] ?? null) ?: null,
                $d['tag'],
                $d['description'] ?: null,
                $d['manufacturer'] ?: null,
                $d['model'] ?: null,
                $d['application'],
                $d['component_type'] ?: null,
                $d['oil_type'] ?: null,
                $d['oil_grade'] ?: null,
                $d['sump_capacity_l'] !== '' ? (float) $d['sump_capacity_l'] : null,
                (int) ($d['is_active'] ?? 1),
                $id,
            ]
        );
    }

    public function delete(int $id): void
    {
        Database::execute('DELETE FROM assets WHERE id = ?', [$id]);
    }

    /** Prior samples for trending, newest first. */
    public function history(int $assetId, int $limit = 6): array
    {
        $limit = max(1, min(20, $limit));
        return Database::select(
            "SELECT s.id, s.sample_date, s.machine_hours, s.oil_hours,
                    r.severity, r.analysis_json
               FROM samples s
          LEFT JOIN reports r ON r.sample_id = s.id
              WHERE s.asset_id = ? AND s.status = 'analysed'
           ORDER BY s.sample_date DESC, s.id DESC
              LIMIT {$limit}",
            [$assetId]
        );
    }
}
