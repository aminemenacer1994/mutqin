<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('teacher_assignment_schedules')) {
            return;
        }

        if (Schema::hasColumn('teacher_assignment_schedules', 'stopped_at')) {
            Schema::table('teacher_assignment_schedules', function (Blueprint $table) {
                $table->dropColumn('stopped_at');
            });
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('teacher_assignment_schedules')) {
            return;
        }

        if (! Schema::hasColumn('teacher_assignment_schedules', 'stopped_at')) {
            Schema::table('teacher_assignment_schedules', function (Blueprint $table) {
                $table->timestamp('stopped_at')->nullable();
            });
        }
    }
};
