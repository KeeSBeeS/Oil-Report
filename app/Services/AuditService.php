<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Request;
use App\Core\Session;

final class AuditService
{
    public static function log(
        string $action,
        ?string $entity = null,
        ?int $entityId = null,
        ?string $detail = null
    ): void {
        try {
            $userId   = Session::get('user_id');
            $clientId = Session::get('client_id');

            Database::execute(
                'INSERT INTO audit_log (user_id, client_id, action, entity, entity_id, detail, ip, user_agent)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
                [
                    $userId   !== null ? (int) $userId   : null,
                    $clientId !== null ? (int) $clientId : null,
                    $action,
                    $entity,
                    $entityId,
                    $detail !== null ? substr($detail, 0, 2000) : null,
                    php_sapi_name() === 'cli' ? null : Request::ipBinary(),
                    php_sapi_name() === 'cli' ? 'cli' : Request::userAgent(),
                ]
            );
        } catch (\Throwable $e) {
            // Auditing must never break the request.
            error_log('Audit log failed: ' . $e->getMessage());
        }
    }

    public static function recent(int $limit = 200): array
    {
        $limit = max(1, min(1000, $limit));
        return Database::select(
            "SELECT al.*, u.full_name, u.email
               FROM audit_log al
          LEFT JOIN users u ON u.id = al.user_id
           ORDER BY al.id DESC
              LIMIT {$limit}"
        );
    }
}
