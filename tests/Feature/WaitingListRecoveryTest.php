<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\WaitingListEntry;
use App\Services\WaitingListRecoveryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Tests\TestCase;

class WaitingListRecoveryTest extends TestCase
{
    use RefreshDatabase;

    public function test_csv_import_creates_signups(): void
    {
        $path = $this->writeCsv([
            ['name', 'email', 'joined_at'],
            ['Amina', 'amina@example.com', '2026-01-02T10:00:00+00:00'],
        ]);

        $result = app(WaitingListRecoveryService::class)->importFromCsv($path);

        $this->assertSame(1, $result['imported']);
        $this->assertDatabaseHas('waiting_list_entries', [
            'name' => 'Amina',
            'email' => 'amina@example.com',
        ]);
    }

    public function test_csv_import_restores_archived_row_from_export_format(): void
    {
        $entry = WaitingListEntry::query()->create([
            'name' => 'Old',
            'email' => 'old@example.com',
        ]);
        $entry->delete();

        $path = $this->writeCsv([
            ['id', 'name', 'email', 'status', 'created_at', 'unsubscribed_at', 'deleted_at'],
            ['1', 'Old', 'old@example.com', 'archived', '2026-01-01T00:00:00+00:00', '', '2026-02-01T00:00:00+00:00'],
        ]);

        $result = app(WaitingListRecoveryService::class)->importFromCsv($path);

        $this->assertSame(1, $result['restored']);
        $this->assertDatabaseHas('waiting_list_entries', [
            'email' => 'old@example.com',
            'deleted_at' => null,
        ]);
    }

    public function test_sync_copies_signups_from_alternate_connection(): void
    {
        $altPath = database_path('testing_waitlist_alt.sqlite');
        if (is_file($altPath)) {
            unlink($altPath);
        }
        touch($altPath);

        Config::set('database.connections.mutqin_signups', [
            'driver' => 'sqlite',
            'database' => $altPath,
            'prefix' => '',
            'foreign_key_constraints' => true,
        ]);

        $this->artisan('migrate', [
            '--path' => 'database/migrations/2026_08_09_233200_create_waiting_list_entries_table.php',
            '--database' => 'mutqin_signups',
            '--force' => true,
        ]);
        $this->artisan('migrate', [
            '--path' => 'database/migrations/2026_11_04_181100_add_soft_deletes_to_waiting_list_entries.php',
            '--database' => 'mutqin_signups',
            '--force' => true,
        ]);

        WaitingListEntry::on('mutqin_signups')->create([
            'name' => 'Layla',
            'email' => 'layla@example.com',
        ]);

        $result = app(WaitingListRecoveryService::class)->syncFromConnection('mutqin_signups');

        $this->assertSame(1, $result['imported']);
        $this->assertDatabaseHas('waiting_list_entries', [
            'email' => 'layla@example.com',
        ]);

        unlink($altPath);
    }

    public function test_admin_can_import_waiting_list_csv(): void
    {
        $admin = User::factory()->admin()->create([
            'email' => 'menacer72@gmail.com',
            'email_verified_at' => now(),
        ]);
        $path = $this->writeCsv([
            ['name', 'email', 'joined_at'],
            ['Yusuf', 'yusuf@example.com', '2026-03-01T00:00:00+00:00'],
        ]);

        $this->actingAs($admin)
            ->post(route('api.admin.waiting-list.import'), [
                'file' => new \Illuminate\Http\UploadedFile($path, 'waiting-list.csv', 'text/csv', null, true),
            ])
            ->assertOk()
            ->assertJsonPath('result.imported', 1);

        $this->assertDatabaseHas('waiting_list_entries', ['email' => 'yusuf@example.com']);
    }

    public function test_doctor_command_reports_inventory(): void
    {
        WaitingListEntry::query()->create([
            'name' => 'A',
            'email' => 'a@example.com',
        ]);

        $this->artisan('mutqin:waiting-list-doctor')
            ->assertExitCode(0);
    }

    /**
     * @param  list<list<string>>  $rows
     */
    private function writeCsv(array $rows): string
    {
        $path = tempnam(sys_get_temp_dir(), 'wlcsv');
        $handle = fopen($path, 'w');
        foreach ($rows as $row) {
            fputcsv($handle, $row);
        }
        fclose($handle);

        return $path;
    }
}