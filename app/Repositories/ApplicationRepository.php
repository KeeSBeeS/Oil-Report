<?php
declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;

/**
 * Applications (equipment types) are editable records rather than a hardcoded
 * list, so a new application can be added without a code change. The `code` is
 * what `limits.application` and `assets.application` store, so it is written
 * once and never edited afterwards - only the label is editable.
 */
final class ApplicationRepository
{
    /** Fallback used when the applications table has not been migrated yet. */
    private const FALLBACK = [
        'diesel_engine' => 'Diesel Engine',
        'gas_engine'    => 'Gas Engine',
        'hydraulic'     => 'Hydraulic System',
        'gearbox'       => 'Gearbox',
        'compressor'    => 'Compressor',
        'turbine'       => 'Turbine',
        'transformer'   => 'Transformer',
        'other'         => 'Other',
    ];

    /** @var array<string,string>|null in-request cache */
    private static ?array $cache = null;

    /**
     * code => label, active only, ordered.
     * Degrades to the built-in list if the table is missing, so an un-migrated
     * install keeps working instead of white-screening.
     *
     * @return array<string,string>
     */
    public function map(bool $activeOnly = true): array
    {
        if ($activeOnly && self::$cache !== null) {
            return self::$cache;
        }

        try {
            $rows = Database::select(
                'SELECT code, label FROM applications'
                . ($activeOnly ? ' WHERE is_active = 1' : '')
                . ' ORDER BY sort_order, label'
            );
        } catch (\Throwable $e) {
            error_log('applications table unavailable, using fallback: ' . $e->getMessage());
            return self::FALLBACK;
        }

        if ($rows === []) {
            return self::FALLBACK;
        }

        $out = [];
        foreach ($rows as $r) {
            $out[(string) $r['code']] = (string) $r['label'];
        }

        if ($activeOnly) {
            self::$cache = $out;
        }
        return $out;
    }

    /** @return array<int,array<string,mixed>> full rows for the admin screen */
    public function all(): array
    {
        try {
            return Database::select(
                'SELECT id, code, label, sort_order, is_active FROM applications ORDER BY sort_order, label'
            );
        } catch (\Throwable $e) {
            return [];
        }
    }

    public function label(string $code): string
    {
        $map = $this->map(false);
        return $map[$code] ?? self::FALLBACK[$code] ?? ucwords(str_replace('_', ' ', $code));
    }

    public function exists(string $code): bool
    {
        return array_key_exists($code, $this->map(false));
    }

    /** Turn a free-text name into a stable slug code. */
    public static function slug(string $label): string
    {
        $s = strtolower(trim($label));
        $s = (string) preg_replace('/[^a-z0-9]+/', '_', $s);
        $s = trim($s, '_');
        return $s === '' ? '' : substr($s, 0, 40);
    }

    /** Create a new application. Returns the code, or null when invalid/duplicate. */
    public function create(string $label, ?string $code = null, int $sortOrder = 100): ?string
    {
        $label = trim($label);
        if ($label === '') {
            return null;
        }
        $code = $code !== null && trim($code) !== '' ? self::slug($code) : self::slug($label);
        if ($code === '') {
            return null;
        }
        if ($this->exists($code)) {
            return null;
        }

        Database::execute(
            'INSERT INTO applications (code, label, sort_order) VALUES (?, ?, ?)',
            [$code, $label, $sortOrder]
        );
        self::$cache = null;
        return $code;
    }

    /** Rename / reorder / (de)activate. The code is immutable. */
    public function update(int $id, string $label, int $sortOrder, bool $active): void
    {
        $label = trim($label);
        if ($label === '') {
            return;
        }
        Database::execute(
            'UPDATE applications SET label = ?, sort_order = ?, is_active = ? WHERE id = ?',
            [$label, $sortOrder, $active ? 1 : 0, $id]
        );
        self::$cache = null;
    }

    /**
     * Deactivate rather than delete when the application is in use, so existing
     * assets, samples and limits keep resolving their label.
     *
     * @return string 'deleted'|'deactivated'
     */
    public function deleteOrDeactivate(int $id): string
    {
        $row = Database::selectOne('SELECT code FROM applications WHERE id = ?', [$id]);
        if ($row === null) {
            return 'deleted';
        }
        $code = (string) $row['code'];

        $inUse = 0;
        foreach ([
            'SELECT COUNT(*) c FROM assets WHERE application = ?',
            'SELECT COUNT(*) c FROM `limits` WHERE application = ?',
        ] as $sql) {
            try {
                $r = Database::selectOne($sql, [$code]);
                $inUse += (int) ($r['c'] ?? 0);
            } catch (\Throwable $e) {
                // table shape differs; assume in use to stay safe
                $inUse++;
            }
        }

        self::$cache = null;

        if ($inUse > 0 || $code === 'other') {
            Database::execute('UPDATE applications SET is_active = 0 WHERE id = ?', [$id]);
            return 'deactivated';
        }

        Database::execute('DELETE FROM applications WHERE id = ?', [$id]);
        return 'deleted';
    }
}
