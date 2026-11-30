<?php
declare(strict_types=1);

namespace App\Updates;

/**
 * The key for the emergency recovery page (recovery.php). Only a hash is
 * stored; the key itself is shown to an administrator once.
 */
final class RecoveryKey
{
    /** No 0/O or 1/I, so the key can be read back from paper. */
    private const ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    public function __construct(private readonly Server $server)
    {
    }

    public function exists(): bool
    {
        return is_file($this->server->home('recovery-key.php'));
    }

    /**
     * Create a new key, replacing any old one. Returns it for showing once.
     */
    public function create(): string
    {
        $groups = [];
        for ($group = 0; $group < 5; $group++) {
            $chars = '';
            for ($i = 0; $i < 5; $i++) {
                $chars .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
            }
            $groups[] = $chars;
        }
        $key = implode('-', $groups);
        oar_write_php($this->server->home('recovery-key.php'), ['hash' => password_hash($key, PASSWORD_DEFAULT), 'created' => time()]);

        return $key;
    }
}
