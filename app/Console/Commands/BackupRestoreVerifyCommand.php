<?php

namespace App\Console\Commands;

use App\Support\MutqinLog;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use ZipArchive;

/**
 * Restore the latest app archive into isolated non-production storage.
 * Never writes to the live application database.
 */
class BackupRestoreVerifyCommand extends Command
{
    protected $signature = 'mutqin:backup-restore-verify
                            {--archive= : Absolute path to an encrypted backup zip}
                            {--json : Emit machine-readable JSON}';

    protected $description = 'Restore a Mutqin backup archive into isolated storage and verify the dump without touching production data.';

    public function handle(): int
    {
        $target = storage_path('app/private/backup-restore-verify');
        File::deleteDirectory($target);
        File::ensureDirectoryExists($target);

        $archive = (string) $this->option('archive');
        if ($archive === '') {
            $archive = $this->latestArchive();
        }

        if ($archive === '' || ! is_file($archive)) {
            return $this->finish(false, 'No backup archive was found to restore.', $target);
        }

        $password = (string) config('backup.backup.password', '');
        $zip = new ZipArchive;
        $opened = $zip->open($archive);
        if ($opened !== true) {
            return $this->finish(false, 'The backup archive could not be opened.', $target);
        }
        if ($password !== '') {
            $zip->setPassword($password);
        }
        if (! $zip->extractTo($target)) {
            $zip->close();

            return $this->finish(false, 'The backup archive could not be extracted into isolated storage.', $target);
        }
        $zip->close();

        $hasDump = false;
        foreach (File::allFiles($target) as $file) {
            $name = strtolower($file->getFilename());
            if (str_ends_with($name, '.sql') || str_ends_with($name, '.sqlite') || str_contains($file->getPathname(), 'db-dumps')) {
                $hasDump = true;
                break;
            }
        }

        MutqinLog::info('backup.restore_verify.completed', [
            'isolated_path' => 'storage/app/private/backup-restore-verify',
            'has_dump' => $hasDump,
        ]);

        return $this->finish(
            $hasDump,
            $hasDump
                ? 'Archive restored into isolated storage. Live database was not modified.'
                : 'Archive extracted, but no database dump was found.',
            $target,
            $archive,
        );
    }

    private function latestArchive(): string
    {
        $root = storage_path('app/private/backups');
        $configured = (string) config('filesystems.disks.'.config('mutqin.backup.disk', 'backups').'.root', $root);
        if (! is_dir($configured)) {
            return '';
        }

        $latest = '';
        $latestTime = 0;
        foreach (File::allFiles($configured) as $file) {
            if (strtolower($file->getExtension()) !== 'zip') {
                continue;
            }
            if ($file->getMTime() >= $latestTime) {
                $latestTime = $file->getMTime();
                $latest = $file->getPathname();
            }
        }

        return $latest;
    }

    private function finish(bool $ok, string $message, string $target, string $archive = ''): int
    {
        if ($this->option('json')) {
            $this->line(json_encode([
                'ok' => $ok,
                'message' => $message,
                'isolated_path' => $target,
                'archive' => $archive !== '' ? basename($archive) : null,
                'production_untouched' => true,
            ], JSON_PRETTY_PRINT));
        } else {
            $ok ? $this->info($message) : $this->error($message);
            $this->comment('Isolated path: '.$target);
        }

        return $ok ? self::SUCCESS : self::FAILURE;
    }
}
