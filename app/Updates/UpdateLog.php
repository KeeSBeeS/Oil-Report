<?php
declare(strict_types=1);

namespace App\Updates;

use App\Core\Config;
use App\Services\AuditService;

/**
 * Records what the Update Manager did: in storage/logs/updates.log, which
 * survives database restores, and in the audit log. The Updates page's
 * History list, kept outside the database, is the record people read.
 */
final class UpdateLog
{
    /**
     * @param  array<string, mixed>|null  $user
     * @param  array<string, mixed>  $context
     */
    public static function record(string $event, ?array $user, array $context = []): void
    {
        $context += ['user' => $user['email'] ?? null];
        $json = (string) json_encode($context, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        $logs = (string) Config::get('paths.logs');
        if ($logs !== '' && is_dir($logs)) {
            @file_put_contents($logs.'/updates.log', date('c')." platform_update.$event $json\n", FILE_APPEND | LOCK_EX);
        }
        AuditService::log("platform_update.$event", 'platform', null, $json);
    }
}
