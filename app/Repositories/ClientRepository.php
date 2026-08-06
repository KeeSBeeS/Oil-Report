<?php
declare(strict_types=1);

namespace App\Repositories;

use App\Core\AccessScope;
use App\Core\Database;

final class ClientRepository
{
    public function all(bool $activeOnly = false): array
    {
        $sql = 'SELECT * FROM clients';
        if ($activeOnly) {
            $sql .= ' WHERE is_active = 1';
        }
        return Database::select($sql . ' ORDER BY name');
    }

    /** Scoped find - $scope null means staff (any client). */
    public function find(int $id, ?AccessScope $scope): ?array
    {
        // A non-staff user may only load a client they hold a client-level
        // grant for. (Site/unit-only users never reach a raw client record.)
        if ($scope !== null && !in_array($id, $scope->clientIds, true)) {
            return null;
        }
        return Database::selectOne('SELECT * FROM clients WHERE id = ?', [$id]);
    }

    public function create(array $d): int
    {
        return Database::insert(
            'INSERT INTO clients (name, contact_email, contact_phone, address, is_active)
             VALUES (?, ?, ?, ?, ?)',
            [
                $d['name'],
                $d['contact_email'] ?: null,
                $d['contact_phone'] ?: null,
                $d['address'] ?: null,
                (int) ($d['is_active'] ?? 1),
            ]
        );
    }

    public function update(int $id, array $d): void
    {
        Database::execute(
            'UPDATE clients SET name = ?, contact_email = ?, contact_phone = ?, address = ?, is_active = ?
              WHERE id = ?',
            [
                $d['name'],
                $d['contact_email'] ?: null,
                $d['contact_phone'] ?: null,
                $d['address'] ?: null,
                (int) ($d['is_active'] ?? 1),
                $id,
            ]
        );
    }

    public function setLetterhead(int $id, ?string $letterhead, ?string $logo): void
    {
        Database::execute(
            'UPDATE clients SET letterhead_path = COALESCE(?, letterhead_path),
                                logo_path       = COALESCE(?, logo_path)
              WHERE id = ?',
            [$letterhead, $logo, $id]
        );
    }

    public function delete(int $id): void
    {
        Database::execute('DELETE FROM clients WHERE id = ?', [$id]);
    }
}
