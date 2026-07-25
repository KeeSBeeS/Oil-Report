<?php
declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;

final class LimitRepository
{
    /**
     * Effective limits for an application: client-specific rows override globals.
     * Returned keyed by parameter.
     */
    public function effective(string $application, ?int $clientId): array
    {
        // Globals first, client-specific rows last, so the loop below
        // overwrites the global with the client override.
        $rows = Database::select(
            'SELECT * FROM `limits`
              WHERE application = ? AND (client_id IS NULL OR client_id = ?)
           ORDER BY (client_id IS NULL) DESC',
            [$application, $clientId]
        );

        $out = [];
        foreach ($rows as $r) {
            $out[$r['parameter']] = $r;
        }
        return $out;
    }

    public function all(?int $clientId = null): array
    {
        if ($clientId === null) {
            return Database::select('SELECT * FROM `limits` ORDER BY application, category, parameter');
        }
        return Database::select(
            'SELECT * FROM `limits` WHERE client_id = ? ORDER BY application, category, parameter',
            [$clientId]
        );
    }

    public function find(int $id): ?array
    {
        return Database::selectOne('SELECT * FROM `limits` WHERE id = ?', [$id]);
    }

    public function save(array $d, ?int $id = null): int
    {
        $params = [
            $d['client_id'] ?: null,
            $d['application'],
            $d['parameter'],
            $d['category'],
            $d['unit'],
            $d['direction'],
            $d['caution_min'] !== '' ? (float) $d['caution_min'] : null,
            $d['caution_max'] !== '' ? (float) $d['caution_max'] : null,
            $d['critical_min'] !== '' ? (float) $d['critical_min'] : null,
            $d['critical_max'] !== '' ? (float) $d['critical_max'] : null,
            $d['source'] ?: null,
            $d['notes'] ?: null,
        ];

        if ($id !== null) {
            $params[] = $id;
            Database::execute(
                'UPDATE `limits` SET client_id = ?, application = ?, parameter = ?, category = ?,
                        unit = ?, direction = ?, caution_min = ?, caution_max = ?,
                        critical_min = ?, critical_max = ?, source = ?, notes = ?
                  WHERE id = ?',
                $params
            );
            return $id;
        }

        // Upsert on the (client_id, application, parameter) unique key.
        // NULL client_id will not match in a UNIQUE index, so look it up first.
        $existing = Database::selectOne(
            'SELECT id FROM `limits`
              WHERE application = ? AND parameter = ?
                AND ((client_id IS NULL AND ? IS NULL) OR client_id = ?)
              LIMIT 1',
            [
                $d['application'],
                $d['parameter'],
                $d['client_id'] ?: null,
                $d['client_id'] ?: null,
            ]
        );

        if ($existing !== null) {
            return $this->save($d, (int) $existing['id']);
        }

        return Database::insert(
            'INSERT INTO `limits`
                (client_id, application, parameter, category, unit, direction,
                 caution_min, caution_max, critical_min, critical_max, source, notes)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            $params
        );
    }

    public function delete(int $id): void
    {
        Database::execute('DELETE FROM `limits` WHERE id = ?', [$id]);
    }
}
