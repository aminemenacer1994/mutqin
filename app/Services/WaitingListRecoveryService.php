<?php

namespace App\Services;

use App\Models\WaitingListEntry;
use App\Support\WaitingListDatabase;
use Carbon\Carbon;
use Illuminate\Support\Facades\Schema;

class WaitingListRecoveryService
{
    /**
     * @return array{imported: int, skipped: int, restored: int, invalid: int, errors: list<string>}
     */
    public function importFromCsv(string $path, bool $dryRun = false): array
    {
        if (! is_readable($path)) {
            return [
                'imported' => 0,
                'skipped' => 0,
                'restored' => 0,
                'invalid' => 0,
                'errors' => ['File is not readable.'],
            ];
        }

        $handle = fopen($path, 'r');
        if ($handle === false) {
            return [
                'imported' => 0,
                'skipped' => 0,
                'restored' => 0,
                'invalid' => 0,
                'errors' => ['Could not open CSV file.'],
            ];
        }

        $header = fgetcsv($handle);
        if (! is_array($header)) {
            fclose($handle);

            return [
                'imported' => 0,
                'skipped' => 0,
                'restored' => 0,
                'invalid' => 0,
                'errors' => ['CSV file is empty.'],
            ];
        }

        $map = $this->mapCsvHeader($header);
        if ($map['email'] === null) {
            fclose($handle);

            return [
                'imported' => 0,
                'skipped' => 0,
                'restored' => 0,
                'invalid' => 0,
                'errors' => ['CSV must include an email column (email).'],
            ];
        }

        $imported = 0;
        $skipped = 0;
        $restored = 0;
        $invalid = 0;
        $errors = [];
        $line = 1;

        while (($row = fgetcsv($handle)) !== false) {
            $line++;
            if ($row === [null] || $row === []) {
                continue;
            }

            $email = $this->cell($row, $map['email']);
            $name = $this->cell($row, $map['name']) ?: 'Subscriber';
            $email = strtolower(trim($email));
            $name = trim($name);

            if ($email === '' || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $invalid++;
                if (count($errors) < 20) {
                    $errors[] = "Line {$line}: invalid email.";
                }

                continue;
            }

            $joinedAt = $this->parseJoinedAt($this->cell($row, $map['joined_at']));
            $wasArchived = $this->parseArchivedFlag($this->cell($row, $map['deleted_at']), $this->cell($row, $map['status']));

            $existing = WaitingListEntry::withTrashed()->where('email', $email)->first();
            if ($existing && ! $existing->trashed() && ! $dryRun) {
                $skipped++;

                continue;
            }

            if ($dryRun) {
                if ($existing?->trashed()) {
                    $restored++;
                } else {
                    $imported++;
                }

                continue;
            }

            if ($existing?->trashed()) {
                $existing->restore();
                $existing->update([
                    'name' => $name,
                    'created_at' => $joinedAt ?? $existing->created_at,
                ]);
                $restored++;
            } elseif ($existing === null) {
                $entry = WaitingListEntry::query()->create([
                    'name' => $name,
                    'email' => $email,
                ]);
                if ($joinedAt) {
                    $entry->forceFill(['created_at' => $joinedAt, 'updated_at' => $joinedAt])->save();
                }
                if ($wasArchived) {
                    $entry->delete();
                }
                $imported++;
            } else {
                $skipped++;
            }
        }

        fclose($handle);

        if ($imported > 0 || $restored > 0) {
            AdminDashboardService::invalidateCaches();
        }

        return compact('imported', 'skipped', 'restored', 'invalid', 'errors');
    }

    /**
     * Copy signups from another connection into the configured waiting-list database.
     *
     * @return array{imported: int, updated: int, skipped: int, source_connection: string, target_connection: string}
     */
    public function syncFromConnection(string $sourceConnection, bool $includeArchived = true, bool $dryRun = false): array
    {
        $targetConnection = WaitingListDatabase::connectionName();
        if ($sourceConnection === $targetConnection) {
            return [
                'imported' => 0,
                'updated' => 0,
                'skipped' => 0,
                'source_connection' => $sourceConnection,
                'target_connection' => $targetConnection,
            ];
        }

        if (! $this->connectionHasWaitingListTable($sourceConnection)) {
            throw new \InvalidArgumentException("Source connection [{$sourceConnection}] has no waiting_list_entries table.");
        }

        if (! WaitingListDatabase::hasTable()) {
            throw new \InvalidArgumentException("Target connection [{$targetConnection}] has no waiting_list_entries table.");
        }

        $query = $includeArchived
            ? WaitingListEntry::on($sourceConnection)->withTrashed()
            : WaitingListEntry::on($sourceConnection);

        $imported = 0;
        $updated = 0;
        $skipped = 0;

        foreach ($query->orderBy('id')->cursor() as $source) {
            $email = strtolower(trim((string) $source->email));
            if ($email === '') {
                $skipped++;

                continue;
            }

            if ($dryRun) {
                $existing = WaitingListEntry::on($targetConnection)->withTrashed()->where('email', $email)->first();
                if ($existing) {
                    $updated++;
                } else {
                    $imported++;
                }

                continue;
            }

            $payload = [
                'name' => (string) $source->name,
                'email' => $email,
                'attribution' => $source->attribution,
                'first_source' => $source->first_source,
                'last_source' => $source->last_source,
                'last_campaign' => $source->last_campaign,
                'unsubscribed_at' => $source->unsubscribed_at,
                'bounced_at' => $source->bounced_at,
                'marked_invalid_at' => $source->marked_invalid_at,
            ];

            $target = WaitingListEntry::on($targetConnection)->withTrashed()->where('email', $email)->first();
            if ($target) {
                if ($target->trashed() && ! $source->trashed()) {
                    $target->restore();
                }
                $target->update($payload);
                if (! $source->trashed() && $target->trashed()) {
                    $target->restore();
                }
                if ($source->trashed() && ! $target->trashed()) {
                    $target->delete();
                }
                $updated++;
            } else {
                $created = WaitingListEntry::on($targetConnection)->create($payload);
                if ($source->created_at) {
                    $created->forceFill([
                        'created_at' => $source->created_at,
                        'updated_at' => $source->updated_at ?? $source->created_at,
                    ])->save();
                }
                if ($source->trashed()) {
                    $created->delete();
                }
                $imported++;
            }
        }

        if (($imported + $updated) > 0 && ! $dryRun) {
            AdminDashboardService::invalidateCaches();
        }

        return [
            'imported' => $imported,
            'updated' => $updated,
            'skipped' => $skipped,
            'source_connection' => $sourceConnection,
            'target_connection' => $targetConnection,
        ];
    }

    public function syncFromAlternate(bool $includeArchived = true, bool $dryRun = false): array
    {
        $storage = WaitingListDatabase::storageMeta();
        $alternate = $storage['alternate_connection'] ?? null;
        if (! is_string($alternate) || $alternate === '') {
            throw new \InvalidArgumentException('No alternate waiting-list database is configured to sync from.');
        }

        return $this->syncFromConnection($alternate, $includeArchived, $dryRun);
    }

    /**
     * @param  list<string|null>  $header
     * @return array{name: int|null, email: int|null, joined_at: int|null, deleted_at: int|null, status: int|null}
     */
    private function mapCsvHeader(array $header): array
    {
        $normalized = array_map(fn ($cell) => strtolower(trim((string) $cell)), $header);

        $index = static function (array $candidates) use ($normalized): ?int {
            foreach ($candidates as $candidate) {
                $key = array_search($candidate, $normalized, true);
                if ($key !== false) {
                    return (int) $key;
                }
            }

            return null;
        };

        return [
            'name' => $index(['name']),
            'email' => $index(['email']),
            'joined_at' => $index(['joined_at', 'created_at']),
            'deleted_at' => $index(['deleted_at']),
            'status' => $index(['status']),
        ];
    }

    /**
     * @param  list<string|null>  $row
     */
    private function cell(array $row, ?int $index): string
    {
        if ($index === null || ! array_key_exists($index, $row)) {
            return '';
        }

        return trim((string) ($row[$index] ?? ''));
    }

    private function parseJoinedAt(string $value): ?Carbon
    {
        $value = trim($value);
        if ($value === '') {
            return null;
        }

        try {
            return Carbon::parse($value);
        } catch (\Throwable) {
            return null;
        }
    }

    private function parseArchivedFlag(string $deletedAt, string $status): bool
    {
        if (trim($deletedAt) !== '') {
            return true;
        }

        return strtolower(trim($status)) === 'archived';
    }

    private function connectionHasWaitingListTable(string $connection): bool
    {
        try {
            return Schema::connection($connection)->hasTable((new WaitingListEntry)->getTable());
        } catch (\Throwable) {
            return false;
        }
    }
}