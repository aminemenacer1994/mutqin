<?php

namespace App\Console\Commands;

use Database\Seeders\TeacherBetaSeeder;
use Illuminate\Console\Command;

class SeedTeacherBetaCommand extends Command
{
    protected $signature = 'mutqin:seed-teacher-beta';

    protected $description = 'Seed teacher beta program settings, operator workspaces, and demo classrooms on beta.mutqin.ai (idempotent).';

    public function handle(): int
    {
        $seeder = $this->laravel->make(TeacherBetaSeeder::class);
        $seeder->setContainer($this->laravel);
        $seeder->setCommand($this);
        $seeder->run();

        return self::SUCCESS;
    }
}