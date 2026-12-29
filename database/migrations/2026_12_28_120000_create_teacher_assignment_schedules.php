<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('teacher_assignment_schedules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('teacher_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('organisation_id')->constrained('organisations')->cascadeOnDelete();
            $table->string('timezone', 64);
            $table->string('frequency', 16);
            $table->json('weekdays')->nullable();
            $table->date('starts_on');
            $table->date('ends_on')->nullable();
            $table->date('generate_from_on');
            $table->date('next_due_on')->nullable();
            $table->string('status', 16)->default('active');
            $table->timestamp('paused_at')->nullable();
            $table->string('kind', 32);
            $table->string('hifz_category', 16);
            $table->string('activity', 32)->nullable();
            $table->boolean('recording_required')->default(false);
            $table->string('title', 160)->nullable();
            $table->unsignedTinyInteger('surah_number');
            $table->unsignedSmallInteger('ayah_start');
            $table->unsignedSmallInteger('ayah_end');
            $table->unsignedSmallInteger('repetition_target')->nullable();
            $table->string('priority', 16)->default('normal');
            $table->text('feedback')->nullable();
            $table->json('session_settings')->nullable();
            $table->unsignedBigInteger('instruction_audio_asset_id')->nullable();
            $table->unsignedBigInteger('recitation_demo_audio_asset_id')->nullable();
            $table->unsignedBigInteger('source_ai_recite_attempt_id')->nullable();
            $table->text('last_error')->nullable();
            $table->timestamps();

            $table->index(['teacher_id', 'status'], 'tas_teacher_status_idx');
            $table->index(['status', 'next_due_on'], 'tas_status_next_due_idx');
        });

        Schema::create('teacher_assignment_schedule_students', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('teacher_assignment_schedule_id');
            $table->foreignId('student_id')->constrained('users')->cascadeOnDelete();
            $table->timestamps();

            $table->foreign('teacher_assignment_schedule_id', 'tas_students_schedule_fk')
                ->references('id')
                ->on('teacher_assignment_schedules')
                ->cascadeOnDelete();
            $table->unique(['teacher_assignment_schedule_id', 'student_id'], 'assignment_schedule_student_unique');
        });

        Schema::create('teacher_assignment_schedule_occurrences', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('teacher_assignment_schedule_id');
            $table->foreignId('student_id')->constrained('users')->cascadeOnDelete();
            $table->date('occurrence_on');
            $table->unsignedBigInteger('teacher_assignment_id')->nullable();
            $table->string('status', 16)->default('pending');
            $table->text('last_error')->nullable();
            $table->timestamps();

            $table->foreign('teacher_assignment_schedule_id', 'tas_occurrences_schedule_fk')
                ->references('id')
                ->on('teacher_assignment_schedules')
                ->cascadeOnDelete();
            $table->foreign('teacher_assignment_id', 'tas_occurrences_assignment_fk')
                ->references('id')
                ->on('teacher_assignments')
                ->nullOnDelete();

            $table->unique(
                ['teacher_assignment_schedule_id', 'student_id', 'occurrence_on'],
                'assignment_schedule_occurrence_unique'
            );
            $table->index(['status', 'occurrence_on'], 'tas_occ_status_date_idx');
        });

        Schema::table('teacher_assignments', function (Blueprint $table) {
            if (! Schema::hasColumn('teacher_assignments', 'teacher_assignment_schedule_id')) {
                $table->unsignedBigInteger('teacher_assignment_schedule_id')->nullable();
                $table->foreign('teacher_assignment_schedule_id', 'ta_schedule_fk')
                    ->references('id')
                    ->on('teacher_assignment_schedules')
                    ->nullOnDelete();
            }
            if (! Schema::hasColumn('teacher_assignments', 'occurrence_on')) {
                $table->date('occurrence_on')->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('teacher_assignments', function (Blueprint $table) {
            if (Schema::hasColumn('teacher_assignments', 'occurrence_on')) {
                $table->dropColumn('occurrence_on');
            }
            if (Schema::hasColumn('teacher_assignments', 'teacher_assignment_schedule_id')) {
                $table->dropForeign('ta_schedule_fk');
                $table->dropColumn('teacher_assignment_schedule_id');
            }
        });

        Schema::dropIfExists('teacher_assignment_schedule_occurrences');
        Schema::dropIfExists('teacher_assignment_schedule_students');
        Schema::dropIfExists('teacher_assignment_schedules');
    }
};
