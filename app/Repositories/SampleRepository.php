<?php
declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;

final class SampleRepository
{
    public function create(array $d): int
    {
        return Database::insert(
            'INSERT INTO samples
                (client_id, asset_id, uploaded_by, lab_name, lab_sample_no, sample_date,
                 received_date, machine_hours, oil_hours, oil_changed,
                 original_name, stored_name, file_size, file_sha256, status)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [
                (int) $d['client_id'],
                $d['asset_id'] ?: null,
                $d['uploaded_by'] ?: null,
                $d['lab_name'] ?: null,
                $d['lab_sample_no'] ?: null,
                $d['sample_date'] ?: null,
                $d['received_date'] ?: null,
                $d['machine_hours'] !== '' ? (int) $d['machine_hours'] : null,
                $d['oil_hours'] !== '' ? (int) $d['oil_hours'] : null,
                (int) ($d['oil_changed'] ?? 0),
                $d['original_name'],
                $d['stored_name'],
                (int) $d['file_size'],
                $d['file_sha256'],
                $d['status'] ?? 'uploaded',
            ]
        );
    }

    public function find(int $id, ?int $scope): ?array
    {
        $sql = 'SELECT s.*, a.tag, a.application, a.component_type, a.oil_type, a.oil_grade,
                       a.manufacturer, a.model, c.name AS client_name
                  FROM samples s
             LEFT JOIN assets  a ON a.id = s.asset_id
                  JOIN clients c ON c.id = s.client_id
                 WHERE s.id = ?';
        $params = [$id];
        if ($scope !== null) {
            $sql .= ' AND s.client_id = ?';
            $params[] = $scope;
        }
        return Database::selectOne($sql, $params);
    }

    /** Unscoped lookup - ONLY for the cron worker, never for web requests. */
    public function findForWorker(int $id): ?array
    {
        return Database::selectOne(
            'SELECT s.*, a.tag, a.application, a.component_type, a.oil_type, a.oil_grade,
                    a.manufacturer, a.model, c.name AS client_name
               FROM samples s
          LEFT JOIN assets  a ON a.id = s.asset_id
               JOIN clients c ON c.id = s.client_id
              WHERE s.id = ?',
            [$id]
        );
    }

    public function listing(?int $scope, array $filters = [], int $limit = 100): array
    {
        $sql = "SELECT s.id, s.sample_date, s.original_name, s.status, s.created_at,
                       a.tag, a.application, c.name AS client_name,
                       r.id AS report_id, r.severity, r.status AS report_status
                  FROM samples s
             LEFT JOIN assets  a ON a.id = s.asset_id
                  JOIN clients c ON c.id = s.client_id
             LEFT JOIN reports r ON r.sample_id = s.id
                 WHERE 1 = 1";
        $params = [];

        if ($scope !== null) {
            $sql .= ' AND s.client_id = ?';
            $params[] = $scope;
            // Client users only ever see released reports.
            $sql .= " AND r.status = 'released'";
        }

        if (!empty($filters['client_id'])) {
            $sql .= ' AND s.client_id = ?';
            $params[] = (int) $filters['client_id'];
        }
        if (!empty($filters['status'])) {
            $sql .= ' AND s.status = ?';
            $params[] = $filters['status'];
        }
        if (!empty($filters['severity'])) {
            $sql .= ' AND r.severity = ?';
            $params[] = $filters['severity'];
        }

        $limit = max(1, min(500, $limit));
        return Database::select($sql . " ORDER BY s.created_at DESC LIMIT {$limit}", $params);
    }

    public function setStatus(int $id, string $status): void
    {
        Database::execute('UPDATE samples SET status = ? WHERE id = ?', [$status, $id]);
    }

    public function saveExtraction(int $id, string $text, string $method, ?int $pages): void
    {
        Database::execute(
            'UPDATE samples SET extracted_text = ?, extract_method = ?, page_count = ? WHERE id = ?',
            [$text, $method, $pages, $id]
        );
    }

    public function findByHash(string $sha256, int $clientId): ?array
    {
        return Database::selectOne(
            'SELECT id, original_name, created_at FROM samples
              WHERE file_sha256 = ? AND client_id = ? LIMIT 1',
            [$sha256, $clientId]
        );
    }

    public function delete(int $id): void
    {
        Database::execute('DELETE FROM samples WHERE id = ?', [$id]);
    }

    public function countByStatus(?int $scope): array
    {
        $sql    = 'SELECT status, COUNT(*) AS n FROM samples WHERE 1 = 1';
        $params = [];
        if ($scope !== null) {
            $sql .= ' AND client_id = ?';
            $params[] = $scope;
        }
        $rows = Database::select($sql . ' GROUP BY status', $params);
        $out  = [];
        foreach ($rows as $r) {
            $out[$r['status']] = (int) $r['n'];
        }
        return $out;
    }
}
