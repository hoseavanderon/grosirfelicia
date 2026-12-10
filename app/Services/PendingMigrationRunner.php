<?php

namespace App\Services;

use Illuminate\Support\Facades\Artisan;
use RuntimeException;
use Throwable;

class PendingMigrationRunner
{
    public function run(): void
    {
        $fingerprint = $this->fingerprint();
        $stampPath = storage_path('framework/migration-fingerprint');

        if ($this->stampMatches($stampPath, $fingerprint)) {
            return;
        }

        $lockPath = storage_path('framework/migration.lock');
        $lock = fopen($lockPath, 'c');

        if ($lock === false) {
            $this->migrate($stampPath, $fingerprint);

            return;
        }

        try {
            if (! flock($lock, LOCK_EX)) {
                return;
            }

            if ($this->stampMatches($stampPath, $fingerprint)) {
                return;
            }

            $this->migrate($stampPath, $fingerprint);
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    public function fingerprint(): string
    {
        $paths = glob(database_path('migrations/*.php')) ?: [];
        $names = array_map('basename', $paths);
        sort($names);

        return hash('sha256', implode("\n", $names));
    }

    private function stampMatches(string $stampPath, string $fingerprint): bool
    {
        if (! is_file($stampPath)) {
            return false;
        }

        return trim((string) file_get_contents($stampPath)) === $fingerprint;
    }

    private function migrate(string $stampPath, string $fingerprint): void
    {
        try {
            $code = Artisan::call('migrate', ['--force' => true]);
        } catch (Throwable $exception) {
            throw new RuntimeException(
                'Migration gagal dijalankan: '.$exception->getMessage(),
                previous: $exception,
            );
        }

        if ($code !== 0) {
            throw new RuntimeException(trim(Artisan::output()) ?: 'Migration gagal dijalankan.');
        }

        file_put_contents($stampPath, $fingerprint);
    }
}
