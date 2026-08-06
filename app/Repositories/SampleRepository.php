<?php
declare(strict_types=1);

namespace App\Repositories;

use App\Core\AccessScope;
use App\Core\Database;

final class SampleRepository
{
    public function create(array $d): int
    {
        return Database::insert(
            'INSERT INTO samples
                (client_id, site_id, plant_id, section_id, asset_id, application, component_label, uploaded_by,
                 lab_name, lab_sample_no, sample_date, received_date,
                 machine_hours, oil_hours, oil_changed,
                 original_name, stored_name, file_size, file_sha256, status)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [
                (int) $d['client_id'],
                ($d['site_id'] ?? null) ?: null,
                ($d['plant_id'] ?? null) ?: null,
                ($d['section_id'] ?? null) ?: null,
                $d['asset_id'] ?: null,
                // NULL means "inherit the unit's application".
                ($d['application'] ?? '') !== '' ? (string) $d['application'] : null,
                ($d['component_label'] ?? '') !== '' ? (string) $d['component_label'] : null,
                $d['uploaded_by'] ?: null,
                $d['lab_name'] ?: null,
                $d['lab_sample_no'] ?: null,
                $d['sample_date'] ?: null,
                $d['received_date'] ?: null,
                // These are optional now: the lab PDF is the source of truth.
                ($d['machine_hours'] ?? '') !== '' ? (int) $d['machine_hours'] : null,
                ($d['oil_hours'] ?? '') !== '' ? (int) $d['oil_hours'] : null,
                (int) ($d['oil_changed'] ?? 0),
                $d['original_name'],
                $d['stored_name'],
                (int) $d['file_size'],
                $d['file_sha256'],
                $d['status'] ?? 'uploaded',
            ]
        );
    }

    public function find(int $id, ?AccessScope $scope): ?array
    {
        $sql = 'SELECT s.*, a.tag, a.component_type, a.oil_type, a.oil_grade,
                       a.application AS unit_application,
                       COALESCE(NULLIF(s.application, ""), a.application, "other") AS application,
                       a.manufacturer, a.model, c.name AS client_name
                  FROM samples s
             LEFT JOIN assets  a ON a.id = s.asset_id
                  JOIN clients c ON c.id = s.client_id
                 WHERE s.id = ?';
        $params = [$id];
        if ($scope !== null) {
            [$pred, $p] = $scope->predicate(['client'=>'s.client_id','site'=>'s.site_id','plant'=>'s.plant_id','section'=>'s.section_id','unit'=>'s.asset_id']);
            $sql .= ' AND ' . $pred;
            $params = array_merge($params, $p);
        }
        return Database::selectOne($sql, $params);
    }

    /** Unscoped lookup - ONLY for the cron worker, never for web requests. */
    public function findForWorker(int $id): ?array
    {
        return Database::selectOne(
            'SELECT s.*, a.tag, a.component_type, a.oil_type, a.oil_grade,
                       a.application AS unit_application,
                       COALESCE(NULLIF(s.application, ""), a.application, "other") AS application,
                    a.manufacturer, a.model, c.name AS client_name
               FROM samples s
          LEFT JOIN assets  a ON a.id = s.asset_id
               JOIN clients c ON c.id = s.client_id
              WHERE s.id = ?',
            [$id]
        );
    }

    public function listing(?AccessScope $scope, array $filters = [], int $limit = 100): array
    {
        $sql = "SELECT s.id, s.sample_date, s.original_name, s.status, s.created_at,
                       s.client_id, s.site_id, s.plant_id, s.section_id, s.asset_id,
                       a.tag, a.application, c.name AS client_name,
                       r.id AS report_id, r.severity, r.status AS report_status
                  FROM samples s
             LEFT JOIN assets  a ON a.id = s.asset_id
                  JOIN clients c ON c.id = s.client_id
             LEFT JOIN reports r ON r.sample_id = s.id
                 WHERE 1 = 1";
        $params = [];

        if ($scope !== null) {
            [$pred, $p] = $scope->predicate(['client'=>'s.client_id','site'=>'s.site_id','plant'=>'s.plant_id','section'=>'s.section_id','unit'=>'s.asset_id']);
            $sql .= ' AND ' . $pred;
            $params = array_merge($params, $p);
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

    /** Set the sample date from the extracted PDF only if it was left blank at upload. */
    public function setSampleDateIfEmpty(int $id, string $date): void
    {
        Database::execute(
            'UPDATE samples SET sample_date = ? WHERE id = ? AND sample_date IS NULL',
            [$date, $id]
        );
    }

    /** True when the unit already has a sample recorded for this exact date. */
    public function existsForAssetDate(int $assetId, string $sampleDate): bool
    {
        $row = Database::selectOne(
            'SELECT id FROM samples WHERE asset_id = ? AND sample_date = ? LIMIT 1',
            [$assetId, $sampleDate]
        );
        return $row !== null;
    }

    /** Does this unit already have ANY sample? Decides first-upload backfill. */
    public function countForAsset(int $assetId): int
    {
        $row = Database::selectOne(
            'SELECT COUNT(*) AS n FROM samples WHERE asset_id = ?',
            [$assetId]
        );
        return (int) ($row['n'] ?? 0);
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

    /**
     * Correct the application for one sample (used on the review screen when the
     * wrong application was picked at upload). NULL restores "inherit the unit".
     */
    public function setApplication(int $id, ?string $application): void
    {
        Database::execute(
            'UPDATE samples SET application = ? WHERE id = ?',
            [$application !== null && $application !== '' ? $application : null, $id]
        );
    }

    /**
     * The sample immediately before this one for the same unit, used to show
     * "current vs previous". Ordered by sample date, falling back to upload
     * order when a lab report carries no date.
     */
    public function previousForAsset(int $assetId, int $excludeSampleId, ?string $sampleDate): ?array
    {
        return Database::selectOne(
            'SELECT s.id, s.sample_date, s.created_at, s.component_label,
                    r.analysis_json, r.severity, r.report_no
               FROM samples s
               JOIN reports r ON r.sample_id = s.id
              WHERE s.asset_id = ?
                AND s.id <> ?
                AND (
                      (? IS NOT NULL AND s.sample_date IS NOT NULL AND s.sample_date < ?)
                   OR (? IS NULL AND s.id < ?)
                )
           ORDER BY s.sample_date IS NULL, s.sample_date DESC, s.id DESC
              LIMIT 1',
            [$assetId, $excludeSampleId, $sampleDate, $sampleDate, $sampleDate, $excludeSampleId]
        );
    }

    /**
     * Every analysed sample for a unit, oldest first - the data behind the trend
     * view. Scope is applied so a client user only ever sees released reports.
     */
    public function historyForAsset(int $assetId, ?AccessScope $scope): array
    {
        $sql = 'SELECT s.id, s.sample_date, s.created_at, s.component_label,
                       r.analysis_json, r.severity, r.report_no, r.status AS report_status
                  FROM samples s
                  JOIN reports r ON r.sample_id = s.id
                 WHERE s.asset_id = ?';
        $params = [$assetId];

        if ($scope !== null) {
            [$pred, $p] = $scope->predicate(['client'=>'s.client_id','site'=>'s.site_id','plant'=>'s.plant_id','section'=>'s.section_id','unit'=>'s.asset_id']);
            $sql .= ' AND ' . $pred . ' AND r.status = \'released\'';
            $params = array_merge($params, $p);
        }

        return Database::select(
            $sql . ' ORDER BY s.sample_date IS NULL, s.sample_date ASC, s.id ASC LIMIT 60',
            $params
        );
    }

    /**
     * Minimal rows (with hierarchy ids + stored file) for a set of sample ids,
     * for authorising and executing a bulk delete.
     */
    public function findForBulk(array $ids): array
    {
        $ids = array_values(array_filter(array_map('intval', $ids), static fn($i) => $i > 0));
        if ($ids === []) {
            return [];
        }
        $ph = implode(',', array_fill(0, count($ids), '?'));
        return Database::select(
            "SELECT id, client_id, site_id, plant_id, section_id, asset_id, stored_name
               FROM samples WHERE id IN ($ph)",
            $ids
        );
    }

    public function countByStatus(?AccessScope $scope): array
    {
        $sql    = 'SELECT status, COUNT(*) AS n FROM samples WHERE 1 = 1';
        $params = [];
        if ($scope !== null) {
            [$pred, $p] = $scope->predicate(['client'=>'client_id','site'=>'site_id','plant'=>'plant_id','section'=>'section_id','unit'=>'asset_id']);
            $sql .= ' AND ' . $pred;
            $params = array_merge($params, $p);
        }
        $rows = Database::select($sql . ' GROUP BY status', $params);
        $out  = [];
        foreach ($rows as $r) {
            $out[$r['status']] = (int) $r['n'];
        }
        return $out;
    }
}
