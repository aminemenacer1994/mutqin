<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\TeacherBeta\TeacherActivity;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TeacherActivityConcurrencyTest extends TestCase
{
    public function test_simultaneous_workers_write_only_once(): void
    {
        if (! function_exists('pcntl_fork')) {
            $this->markTestSkipped('pcntl is required for the multi-process check.');
        }
        $file = tempnam(sys_get_temp_dir(), 'teacher-activity-');
        $original = config('database.default');
        config(['database.connections.activity_race' => ['driver' => 'sqlite', 'database' => $file, 'busy_timeout' => 5000], 'database.default' => 'activity_race']);
        try {
            DB::statement('CREATE TABLE users (id INTEGER PRIMARY KEY, deleted_at TEXT NULL, last_active_at TEXT NULL)');
            DB::statement('CREATE TABLE activity_writes (user_id INTEGER)');
            DB::statement('CREATE TRIGGER count_activity AFTER UPDATE ON users BEGIN INSERT INTO activity_writes VALUES (NEW.id); END');
            DB::table('users')->insert(['id' => 1]);
            DB::disconnect('activity_race');
            $children = [];
            for ($i = 0; $i < 4; $i++) {
                $pid = pcntl_fork();
                $this->assertNotSame(-1, $pid);
                if ($pid === 0) {
                    DB::purge('activity_race');
                    $teacher = new User;
                    $teacher->id = 1;
                    app(TeacherActivity::class)->record($teacher);
                    exit(0);
                }
                $children[] = $pid;
            }
            foreach ($children as $pid) {
                pcntl_waitpid($pid, $status);
                $this->assertSame(0, pcntl_wexitstatus($status));
            }
            $this->assertSame(1, DB::table('activity_writes')->count());
            $this->assertNotNull(DB::table('users')->value('last_active_at'));
        } finally {
            DB::purge('activity_race');
            config(['database.default' => $original]);
            unlink($file);
        }
    }
}
