<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('teacher_beta_settings', function (Blueprint $table) {
            $table->id();
            $table->boolean('active')->default(true);
            $table->unsignedInteger('max_teachers')->nullable();
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->unsignedSmallInteger('invite_ttl_hours')->nullable();
            $table->unsignedSmallInteger('ai_daily_limit')->nullable();
            $table->boolean('real_student_imports')->default(false);
            $table->timestamps();
        });

        Schema::create('teacher_beta_groups', function (Blueprint $table) {
            $table->id();
            $table->string('name', 80);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->unsignedInteger('participant_limit');
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->timestamps();
        });

        Schema::table('teacher_beta_invitations', function (Blueprint $table) {
            $table->foreignId('group_id')->nullable()->after('invited_by_user_id')->constrained('teacher_beta_groups')->nullOnDelete();
            $table->unsignedSmallInteger('ai_daily_limit')->nullable()->after('invite_token_expires_at');
        });

        $start = now()->startOfDay();
        $rows = [
            ['Week 1', 1, 50, 0, 6],
            ['Week 2', 2, 50, 7, 13],
            ['Week 3', 3, 50, 14, 20],
            ['Week 4', 4, 50, 21, 27],
        ];

        foreach ($rows as [$name, $order, $limit, $from, $until]) {
            DB::table('teacher_beta_groups')->insert([
                'name' => $name,
                'sort_order' => $order,
                'participant_limit' => $limit,
                'starts_at' => $start->copy()->addDays($from),
                'ends_at' => $start->copy()->addDays($until)->endOfDay(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        Schema::table('teacher_beta_invitations', function (Blueprint $table) {
            $table->dropConstrainedForeignId('group_id');
            $table->dropColumn('ai_daily_limit');
        });

        Schema::dropIfExists('teacher_beta_groups');
        Schema::dropIfExists('teacher_beta_settings');
    }
};
