<?php
declare(strict_types=1);

namespace App\Repositories;

use App\Core\AccessScope;
use App\Core\Database;

final class ReportRepository
{
    public function upsert(int $sampleId, int $clientId, array $d): int
    {
        $existing = Database::selectOne('SELECT id FROM reports WHERE sample_id = ?', [$sampleId]);

        if ($existing) {
            Database::execute(
                'UPDATE reports SET severity = ?, analysis_json = ?, ai_model = ?, prompt_version = ?,
                        raw_response = ?, tokens_prompt = ?, tokens_output = ?, text_sha256 = ?, status = ?
                  WHERE id = ?',
                [
                    $d['severity'], $d['analysis_json'], $d['ai_model'], $d['prompt_version'],
                    $d['raw_response'], $d['tokens_prompt'], $d['tokens_output'],
                    $d['text_sha256'], $d['status'], (int) $existing['id'],
                ]
            );
            return (int) $existing['id'];
        }

        return Database::insert(
            'INSERT INTO reports
                (sample_id, client_id, report_no, severity, analysis_json, ai_model,
                 prompt_version, raw_response, tokens_prompt, tokens_output, text_sha256, status)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [
                $sampleId, $clientId, $d['report_no'] ?? null, $d['severity'], $d['analysis_json'],
                $d['ai_model'], $d['prompt_version'], $d['raw_response'],
                $d['tokens_prompt'], $d['tokens_output'], $d['text_sha256'], $d['status'],
            ]
        );
    }

    public function find(int $id, ?AccessScope $scope): ?array
    {
        $sql = 'SELECT r.*, s.sample_date, s.machine_hours, s.oil_hours, s.lab_name,
                       s.lab_sample_no, s.original_name, s.stored_name,
                       s.asset_id, s.site_id, s.plant_id, s.section_id, s.component_label,
                       a.application AS unit_application,
                       COALESCE(NULLIF(s.application, \'\'), a.application, \'other\') AS application,
                       a.tag, a.component_type, a.oil_type, a.oil_grade,
                       a.manufacturer, a.model,
                       c.name AS client_name, c.letterhead_path, c.logo_path,
                       u.full_name AS reviewer_name
                  FROM reports r
                  JOIN samples s ON s.id = r.sample_id
             LEFT JOIN assets  a ON a.id = s.asset_id
                  JOIN clients c ON c.id = r.client_id
             LEFT JOIN users   u ON u.id = r.reviewed_by
                 WHERE r.id = ?';
        $params = [$id];

        if ($scope !== null) {
            [$pred, $p] = $scope->predicate(['client'=>'r.client_id','site'=>'a.site_id','plant'=>'a.plant_id','section'=>'a.section_id','unit'=>'s.asset_id']);
            $sql .= ' AND ' . $pred . " AND r.status = 'released'";
            $params = array_merge($params, $p);
        }
        return Database::selectOne($sql, $params);
    }

    public function findBySample(int $sampleId, ?AccessScope $scope): ?array
    {
        $row = Database::selectOne('SELECT id FROM reports WHERE sample_id = ?', [$sampleId]);
        return $row ? $this->find((int) $row['id'], $scope) : null;
    }

    public function listing(?AccessScope $scope, array $filters = [], int $limit = 100): array
    {
        $sql = 'SELECT r.id, r.report_no, r.severity, r.status, r.created_at, r.released_at,
                       r.client_id, s.site_id, s.plant_id, s.section_id, s.asset_id,
                       s.sample_date, a.tag, a.application, c.name AS client_name
                  FROM reports r
                  JOIN samples s ON s.id = r.sample_id
             LEFT JOIN assets  a ON a.id = s.asset_id
                  JOIN clients c ON c.id = r.client_id
                 WHERE 1 = 1';
        $params = [];

        if ($scope !== null) {
            [$pred, $p] = $scope->predicate(['client'=>'r.client_id','site'=>'a.site_id','plant'=>'a.plant_id','section'=>'a.section_id','unit'=>'s.asset_id']);
            $sql .= ' AND ' . $pred . " AND r.status = 'released'";
            $params = array_merge($params, $p);
        }
        if (!empty($filters['status'])) {
            $sql .= ' AND r.status = ?';
            $params[] = $filters['status'];
        }
        if (!empty($filters['severity'])) {
            $sql .= ' AND r.severity = ?';
            $params[] = $filters['severity'];
        }
        if (!empty($filters['client_id'])) {
            $sql .= ' AND r.client_id = ?';
            $params[] = (int) $filters['client_id'];
        }

        $limit = max(1, min(500, $limit));
        return Database::select($sql . " ORDER BY r.created_at DESC LIMIT {$limit}", $params);
    }

    public function saveEdits(int $id, array $analysis, string $severity, ?string $notes): void
    {
        Database::execute(
            'UPDATE reports SET analysis_json = ?, severity = ?, analyst_notes = ? WHERE id = ?',
            [json_encode($analysis, JSON_UNESCAPED_SLASHES), $severity, $notes, $id]
        );
    }

    public function setStatus(int $id, string $status, ?int $userId = null): void
    {
        $sql    = 'UPDATE reports SET status = ?';
        $params = [$status];

        if ($status === 'approved') {
            $sql .= ', reviewed_by = ?, reviewed_at = NOW()';
            $params[] = $userId;
        }
        if ($status === 'released') {
            $sql .= ', released_at = NOW()';
            if ($userId !== null) {
                $sql .= ', reviewed_by = COALESCE(reviewed_by, ?), reviewed_at = COALESCE(reviewed_at, NOW())';
                $params[] = $userId;
            }
        }

        $sql .= ' WHERE id = ?';
        $params[] = $id;
        Database::execute($sql, $params);
    }

    public function setPdfPath(int $id, string $path): void
    {
        Database::execute('UPDATE reports SET pdf_path = ? WHERE id = ?', [$path, $id]);
    }

    /** Delete the report row. The parent sample is left intact. */
    public function delete(int $id): void
    {
        Database::execute('DELETE FROM reports WHERE id = ?', [$id]);
    }

    /**
     * Minimal rows (with hierarchy ids + cached pdf) for a set of report ids,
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
            "SELECT r.id, r.client_id, s.site_id, s.plant_id, s.section_id, s.asset_id, r.pdf_path
               FROM reports r JOIN samples s ON s.id = r.sample_id
              WHERE r.id IN ($ph)",
            $ids
        );
    }

    public function assignReportNo(int $id): string
    {
        return \App\Core\Database::transaction(function () use ($id) {
            $prefix = \App\Core\Database::selectOne(
                "SELECT value FROM settings WHERE key_name = 'report_prefix' FOR UPDATE"
            );
            $nextRow = \App\Core\Database::selectOne(
                "SELECT value FROM settings WHERE key_name = 'report_next_no' FOR UPDATE"
            );

            $p    = $prefix['value']  ?? 'OA';
            $next = (int) ($nextRow['value'] ?? 1001);
            $no   = sprintf('%s-%d', $p, $next);

            \App\Core\Database::execute(
                "UPDATE settings SET value = ? WHERE key_name = 'report_next_no'",
                [(string) ($next + 1)]
            );
            \App\Core\Database::execute('UPDATE reports SET report_no = ? WHERE id = ?', [$no, $id]);

            return $no;
        });
    }

    public function pendingReviewCount(): int
    {
        $row = \App\Core\Database::selectOne(
            "SELECT COUNT(*) AS n FROM reports WHERE status = 'pending_review'"
        );
        return (int) ($row['n'] ?? 0);
    }

    public function severityCounts(?AccessScope $scope): array
    {
        if ($scope !== null) {
            [$pred, $params] = $scope->predicate(['client'=>'r.client_id','site'=>'a.site_id','plant'=>'a.plant_id','section'=>'a.section_id','unit'=>'s.asset_id']);
            $sql = "SELECT r.severity AS severity, COUNT(*) AS n
                      FROM reports r
                      JOIN samples s ON s.id = r.sample_id
                 LEFT JOIN assets  a ON a.id = s.asset_id
                     WHERE " . $pred . " AND r.status = 'released'";
            $rows = Database::select($sql . ' GROUP BY r.severity', $params);
            $out  = [];
            foreach ($rows as $r) {
                $out[$r['severity']] = (int) $r['n'];
            }
            return $out;
        }

        $sql    = 'SELECT severity, COUNT(*) AS n FROM reports WHERE 1 = 1';
        $params = [];
        $rows = Database::select($sql . ' GROUP BY severity', $params);
        $out  = ['normal' => 0, 'monitor' => 0, 'caution' => 0, 'critical' => 0];
        foreach ($rows as $r) {
            $out[$r['severity']] = (int) $r['n'];
        }
        return $out;
    }
}
