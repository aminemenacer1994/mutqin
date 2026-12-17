<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('teacher_homework_progress_assessments', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('teacher_id');
            $table->unsignedBigInteger('student_id');
            $table->unsignedBigInteger('teacher_assignment_recipient_id');
            $table->unsignedBigInteger('ai_recite_attempt_id')->nullable();
            $table->foreign('teacher_id', 'teacher_hw_progress_teacher_fk')
                ->references('id')->on('users')->cascadeOnDelete();
            $table->foreign('student_id', 'teacher_hw_progress_student_fk')
                ->references('id')->on('users')->cascadeOnDelete();
            $table->foreign('teacher_assignment_recipient_id', 'teacher_hw_progress_recipient_fk')
                ->references('id')->on('teacher_assignment_recipients')->cascadeOnDelete();
            $table->foreign('ai_recite_attempt_id', 'teacher_hw_progress_attempt_fk')
                ->references('id')->on('ai_recite_attempts')->nullOnDelete();
            $table->string('category', 24);
            $table->string('status', 24);
            $table->string('review_kind', 24);
            $table->timestamp('assessed_at');
            $table->timestamp('superseded_at')->nullable();
            $table->timestamps();

            $table->index(
                ['teacher_assignment_recipient_id', 'superseded_at'],
                'teacher_hw_progress_recipient_active_idx',
            );
            $table->index(['student_id', 'assessed_at'], 'teacher_hw_progress_student_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('teacher_homework_progress_assessments');
    }
};