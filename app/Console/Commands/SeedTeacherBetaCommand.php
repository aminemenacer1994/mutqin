<?php

namespace App\Console\Commands;

use Database\Seeders\TeacherBetaSeeder;
use Illuminate\Console\Command;

class SeedTeacherBetaCommand extends Command
{
    protected $signature = 'mutqin:seed-teacher-beta';

    protected $description = 'Seed private teacher beta program settings on beta.mutqin.ai (idempotent, safe on production beta DB).';

    public function handle(): int
    {
        $seeder = $this->laravel->make(TeacherBetaSeeder::class);
        $seeder->setContainer($this->laravel);
        $seeder->setCommand($this);
        $seeder->run();

        return self::SUCCESS;
    }
}