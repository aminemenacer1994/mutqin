<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('teacher_beta_groups')) {
            return;
        }

        DB::table('teacher_beta_groups')
            ->where('participant_limit', '<', 50)
            ->update(['participant_limit' => 50, 'updated_at' => now()]);
    }

    public function down(): void
    {
        // Participant limits are programme data; do not shrink caps on rollback.
    }
};