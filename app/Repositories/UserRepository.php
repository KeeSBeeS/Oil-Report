<?php
declare(strict_types=1);

namespace App\Repositories;

use App\Core\Config;
use App\Core\Database;

final class UserRepository
{
    public function findByEmail(string $email): ?array
    {
        return Database::selectOne(
            'SELECT * FROM users WHERE email = ? LIMIT 1',
            [strtolower(trim($email))]
        );
    }

    public function findById(int $id): ?array
    {
        return Database::selectOne('SELECT * FROM users WHERE id = ? LIMIT 1', [$id]);
    }

    public function all(): array
    {
        return Database::select(
            'SELECT u.*, c.name AS client_name
               FROM users u
          LEFT JOIN clients c ON c.id = u.client_id
           ORDER BY u.role, u.full_name'
        );
    }

    public function forClient(int $clientId): array
    {
        return Database::select(
            'SELECT * FROM users WHERE client_id = ? ORDER BY full_name',
            [$clientId]
        );
    }

    public function create(array $d): int
    {
        return Database::insert(
            'INSERT INTO users (client_id, email, password_hash, full_name, role, is_active, must_change_pw)
             VALUES (?, ?, ?, ?, ?, ?, ?)',
            [
                $d['client_id'] ?: null,
                strtolower(trim($d['email'])),
                password_hash($d['password'], PASSWORD_DEFAULT),
                $d['full_name'],
                $d['role'],
                (int) ($d['is_active'] ?? 1),
                (int) ($d['must_change_pw'] ?? 1),
            ]
        );
    }

    public function update(int $id, array $d): void
    {
        Database::execute(
            'UPDATE users SET full_name = ?, email = ?, role = ?, client_id = ?, is_active = ?
              WHERE id = ?',
            [
                $d['full_name'],
                strtolower(trim($d['email'])),
                $d['role'],
                $d['client_id'] ?: null,
                (int) ($d['is_active'] ?? 1),
                $id,
            ]
        );
    }

    public function updatePassword(int $id, string $hash, bool $clearMustChange = true): void
    {
        Database::execute(
            'UPDATE users SET password_hash = ?, must_change_pw = ? WHERE id = ?',
            [$hash, $clearMustChange ? 0 : 1, $id]
        );
    }

    public function setPassword(int $id, string $plain): void
    {
        $this->updatePassword($id, password_hash($plain, PASSWORD_DEFAULT));
    }

    public function delete(int $id): void
    {
        Database::execute('DELETE FROM users WHERE id = ?', [$id]);
    }

    public function recordLogin(int $id): void
    {
        Database::execute(
            'UPDATE users SET last_login_at = NOW(), last_login_ip = ?, failed_attempts = 0, locked_until = NULL
              WHERE id = ?',
            [\App\Core\Request::ipBinary(), $id]
        );
    }

    public function recordFailedAttempt(int $id): void
    {
        $max    = (int) Config::get('security.login_max_attempts', 5);
        $secs   = (int) Config::get('security.login_lockout_secs', 900);

        Database::execute('UPDATE users SET failed_attempts = failed_attempts + 1 WHERE id = ?', [$id]);

        $row = Database::selectOne('SELECT failed_attempts FROM users WHERE id = ?', [$id]);
        if ($row && (int) $row['failed_attempts'] >= $max) {
            Database::execute(
                'UPDATE users SET locked_until = DATE_ADD(NOW(), INTERVAL ? SECOND) WHERE id = ?',
                [$secs, $id]
            );
        }
    }

    public function clearFailedAttempts(int $id): void
    {
        Database::execute(
            'UPDATE users SET failed_attempts = 0, locked_until = NULL WHERE id = ?',
            [$id]
        );
    }

    public function emailExists(string $email, ?int $exceptId = null): bool
    {
        $sql    = 'SELECT id FROM users WHERE email = ?';
        $params = [strtolower(trim($email))];
        if ($exceptId !== null) {
            $sql .= ' AND id <> ?';
            $params[] = $exceptId;
        }
        return Database::selectOne($sql, $params) !== null;
    }
}
