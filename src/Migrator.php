<?php
declare(strict_types=1);

namespace App;

/**
 * Applies migrations/NNN_name.sql in order. The applied version is kept in SQLite's
 * PRAGMA user_version, so the check on every request is a single cheap read.
 */
final class Migrator
{
    public function __construct(private Db $db, private string $dir)
    {
    }

    public function migrate(): void
    {
        $files = $this->files();
        $latest = $files === [] ? 0 : max(array_keys($files));
        if ($this->version() >= $latest) {
            return;
        }

        $pdo = $this->db->pdo;
        $pdo->exec('BEGIN IMMEDIATE');
        try {
            $current = $this->version(); // re-read inside the lock: another request may have migrated
            foreach ($files as $version => $file) {
                if ($version > $current) {
                    $pdo->exec((string) file_get_contents($file));
                    $pdo->exec('PRAGMA user_version = ' . $version);
                }
            }
            $pdo->exec('COMMIT');
        } catch (\Throwable $e) {
            $pdo->exec('ROLLBACK');
            throw $e;
        }
    }

    private function version(): int
    {
        return (int) $this->db->value('PRAGMA user_version');
    }

    /** @return array<int, string> version => path */
    private function files(): array
    {
        $out = [];
        foreach (glob($this->dir . '/*.sql') ?: [] as $file) {
            if (preg_match('/^(\d+)_/', basename($file), $m)) {
                $out[(int) $m[1]] = $file;
            }
        }
        ksort($out);
        return $out;
    }
}
