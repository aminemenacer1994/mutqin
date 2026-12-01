<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (! Schema::hasColumn('users', 'teacher_suggestion_defaults')) {
                $table->json('teacher_suggestion_defaults')->nullable()->after('widget_preferences');
            }
        });

        if (! Schema::hasTable('teacher_student_suggestion_preferences')) {
            Schema::create('teacher_student_suggestion_preferences', function (Blueprint $table) {
                $table->id();
                $table->foreignId('teacher_id')->constrained('users')->cascadeOnDelete();
                $table->foreignId('student_id')->constrained('users')->cascadeOnDelete();
                $table->json('preferences')->nullable();
                $table->timestamps();
                $table->unique(['teacher_id', 'student_id'], 'tssp_teacher_student_unique');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('teacher_student_suggestion_preferences');
        Schema::table('users', function (Blueprint $table) {
            if (Schema::hasColumn('users', 'teacher_suggestion_defaults')) {
                $table->dropColumn('teacher_suggestion_defaults');
            }
        });
    }
};