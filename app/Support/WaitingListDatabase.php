<?php

namespace App\Support;

use App\Models\WaitingListEntry;
use Illuminate\Support\Facades\Schema;

/**
 * Waiting-list rows may live on a dedicated connection (production MySQL while the
 * admin UI runs at mutqin.ai/admin). Use this helper for schema checks and ops.
 */
final class WaitingListDatabase
{
    public const SIGNUPS_CONNECTION = 'mutqin_signups';

    public static function configuredConnectionName(): ?string
    {
        $explicit = config('mutqin.waiting_list.database_connection');
        if (is_string($explicit) && $explicit !== '') {
            return $explicit;
        }

        if (self::signupsConnectionConfigured()) {
            return self::SIGNUPS_CONNECTION;
        }

        return null;
    }

    public static function connectionName(): string
    {
        return (new WaitingListEntry)->getConnectionName()
            ?: (string) config('database.default', 'mysql');
    }

    public static function signupsConnectionConfigured(): bool
    {
        $database = trim((string) env('MUTQIN_SIGNUP_DB_DATABASE', ''));

        return $database !== '';
    }

    public static function hasTable(): bool
    {
        try {
            $model = new WaitingListEntry;

            return Schema::connection(self::connectionName())->hasTable($model->getTable());
        } catch (\Throwable) {
            return false;
        }
    }

    public static function databaseLabel(): string
    {
        $connection = self::connectionName();

        return (string) config("database.connections.{$connection}.database", $connection);
    }

    /**
     * @return array{active: int, archived: int}
     */
    public static function countsOnConnection(string $connection): array
    {
        try {
            $table = (new WaitingListEntry)->getTable();
            if (! Schema::connection($connection)->hasTable($table)) {
                return ['active' => 0, 'archived' => 0];
            }

            return [
                'active' => (int) WaitingListEntry::on($connection)->count(),
                'archived' => (int) WaitingListEntry::on($connection)->onlyTrashed()->count(),
            ];
        } catch (\Throwable) {
            return ['active' => 0, 'archived' => 0];
        }
    }

    /**
     * Admin diagnostics: which connection is queried and whether signups may live elsewhere.
     *
     * @return array{
     *   connection: string,
     *   database: string,
     *   available: bool,
     *   active_count: int,
     *   archived_count: int,
     *   alternate_connection: string|null,
     *   alternate_database: string|null,
     *   alternate_count: int|null,
     *   alternate_archived_count: int|null,
     *   misconfigured: bool
     * }
     */
    public static function storageMeta(): array
    {
        $connection = self::connectionName();
        $database = self::databaseLabel();
        $available = self::hasTable();
        $current = $available ? self::countsOnConnection($connection) : ['active' => 0, 'archived' => 0];

        $defaultConnection = (string) config('database.default', 'mysql');
        $alternateConnection = $defaultConnection !== $connection ? $defaultConnection : null;
        $alternateDatabase = null;
        $alternateCount = null;
        $alternateArchivedCount = null;

        if ($alternateConnection !== null) {
            $alternateDatabase = (string) config(
                "database.connections.{$alternateConnection}.database",
                $alternateConnection
            );
            $alternate = self::countsOnConnection($alternateConnection);
            $alternateCount = $alternate['active'];
            $alternateArchivedCount = $alternate['archived'];
        }

        $currentTotal = $current['active'] + $current['archived'];
        $alternateTotal = ($alternateCount ?? 0) + ($alternateArchivedCount ?? 0);

        $misconfigured = $alternateConnection !== null
            && $alternateTotal > 0
            && $currentTotal === 0;

        $inventory = self::connectionInventory();
        $recommendedConnection = self::recommendedConnection($inventory, $connection);

        return [
            'connection' => $connection,
            'database' => $database,
            'available' => $available,
            'active_count' => $current['active'],
            'archived_count' => $current['archived'],
            'alternate_connection' => $alternateConnection,
            'alternate_database' => $alternateDatabase,
            'alternate_count' => $alternateCount,
            'alternate_archived_count' => $alternateArchivedCount,
            'misconfigured' => $misconfigured,
            'inventory' => $inventory,
            'recommended_connection' => $recommendedConnection['connection'] ?? null,
            'recommended_database' => $recommendedConnection['database'] ?? null,
            'can_sync_alternate' => $misconfigured
                && is_string($alternateConnection)
                && $alternateConnection !== '',
        ];
    }

    /**
     * @return list<array{
     *   connection: string,
     *   database: string,
     *   has_table: bool,
     *   active: int,
     *   archived: int,
     *   is_waiting_list_connection: bool
     * }>
     */
    public static function connectionInventory(): array
    {
        $waitingConnection = self::connectionName();
        $names = array_values(array_unique(array_filter([
            $waitingConnection,
            (string) config('database.default', 'mysql'),
            self::configuredConnectionName(),
            self::signupsConnectionConfigured() ? self::SIGNUPS_CONNECTION : null,
        ])));

        $inventory = [];
        foreach ($names as $connection) {
            $hasTable = false;
            try {
                $hasTable = Schema::connection($connection)->hasTable((new WaitingListEntry)->getTable());
            } catch (\Throwable) {
                $hasTable = false;
            }

            $counts = $hasTable
                ? self::countsOnConnection($connection)
                : ['active' => 0, 'archived' => 0];

            $inventory[] = [
                'connection' => $connection,
                'database' => (string) config("database.connections.{$connection}.database", $connection),
                'has_table' => $hasTable,
                'active' => $counts['active'],
                'archived' => $counts['archived'],
                'is_waiting_list_connection' => $connection === $waitingConnection,
            ];
        }

        return $inventory;
    }

    /**
     * @param  list<array{connection: string, database: string, has_table: bool, active: int, archived: int, is_waiting_list_connection: bool}>  $inventory
     * @return array{connection: string, database: string}|array{}
     */
    private static function recommendedConnection(array $inventory, string $waitingConnection): array
    {
        $best = null;
        $bestTotal = 0;

        foreach ($inventory as $row) {
            if (! $row['has_table']) {
                continue;
            }

            $total = (int) $row['active'] + (int) $row['archived'];
            if ($total <= $bestTotal) {
                continue;
            }

            if ($row['connection'] === $waitingConnection && $total > 0) {
                return [];
            }

            $bestTotal = $total;
            $best = $row;
        }

        if ($best === null || $bestTotal === 0) {
            return [];
        }

        return [
            'connection' => (string) $best['connection'],
            'database' => (string) $best['database'],
        ];
    }

    /**
     * @return list<string>
     */
    public static function configurationHints(): array
    {
        $hints = [];
        $meta = self::storageMeta();

        if ($meta['misconfigured']) {
            $hints[] = 'Waiting-list reads connection ['.$meta['connection'].'] (database '.$meta['database'].') but '
                .$meta['alternate_count'].' active signup(s) exist on ['.$meta['alternate_connection'].'] (database '
                .($meta['alternate_database'] ?? '').').';
            $hints[] = 'Fix connection: set MUTQIN_WAITING_LIST_DB_CONNECTION='.($meta['alternate_connection'] ?? 'mysql')
                .' or unset MUTQIN_SIGNUP_DB_* so the app default DB is used, then run php artisan config:clear.';
            $hints[] = 'Or copy signups into the configured database: php artisan mutqin:waiting-list-sync --from-alternate';
        }

        if (($meta['active_count'] + $meta['archived_count']) === 0
            && ($meta['alternate_count'] ?? 0) === 0
            && ($meta['alternate_archived_count'] ?? 0) === 0) {
            $hints[] = 'No signups on any known connection. After migrate:fresh, restore from a CSV export: php artisan mutqin:waiting-list-import path/to/mutqin-waiting-list.csv';
            $hints[] = 'For production signups locally, set MUTQIN_SIGNUP_DB_* in .env (see .env.example), then php artisan config:clear.';
        }

        return $hints;
    }
}
