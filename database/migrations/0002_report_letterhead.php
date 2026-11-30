<?php
declare(strict_types=1);

use App\Updates\Migrator;

/*
 * v1.2.0: reports on a letterhead like the ViscoPen reports, with the
 * company's details in the footer (Settings → Report letterhead).
 *
 * Company details a site already entered under the old "Company details"
 * (company_name, company_email, company_phone) carry over to the new
 * letterhead fields. The placeholders from seed.sql don't, so those sites
 * get the standard letterhead details.
 */

return static function (Migrator $db): void {
    if (!$db->hasTable('settings')) {
        return;
    }

    $placeholders = [
        'company_name'  => 'Your Lubrication Services',
        'company_email' => 'reports@yourcompany.co.za',
        'company_phone' => '+27 00 000 0000',
    ];
    $targets = ['company_name' => 'report_company', 'company_email' => 'report_email', 'company_phone' => 'report_phone'];

    $pdo = $db->pdo();
    $read = $pdo->prepare('SELECT value FROM settings WHERE key_name = ?');
    $insert = $pdo->prepare('INSERT INTO settings (key_name, value) VALUES (?, ?)');

    $value = static function (string $key) use ($read): ?string {
        $read->execute([$key]);
        $found = $read->fetchColumn();
        $read->closeCursor();

        return $found === false ? null : (string) $found;
    };

    foreach ($targets as $old => $new) {
        if ($value($new) !== null) {
            continue; // already set: never overwrite
        }
        $current = trim((string) $value($old));
        if ($current !== '' && $current !== $placeholders[$old]) {
            $insert->execute([$new, mb_substr($current, 0, 100)]);
        }
    }
};
