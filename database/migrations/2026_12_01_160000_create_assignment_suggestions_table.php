<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('assignment_suggestions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('teacher_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('organisation_id')->nullable()->constrained('organisations')->nullOnDelete();
            $table->foreignId('teacher_assignment_recipient_id')
                ->nullable()
                ->constrained('teacher_assignment_recipients')
                ->nullOnDelete();
            $table->string('status', 24)->default('suggested');
            $table->string('intent', 32);
            $table->string('kind', 32);
            $table->string('activity', 24);
            $table->string('hifz_category', 24);
            $table->unsignedTinyInteger('surah_number');
            $table->unsignedSmallInteger('ayah_start');
            $table->unsignedSmallInteger('ayah_end');
            $table->unsignedSmallInteger('repetition_target');
            $table->date('suggested_due_on')->nullable();
            $table->string('reason', 500);
            $table->json('evidence')->nullable();
            $table->string('source_key', 191);
            $table->timestamp('dismissed_at')->nullable();
            $table->timestamps();

            $table->unique('source_key', 'assignment_suggestions_source_unique');
            $table->index(['teacher_id', 'student_id', 'status'], 'assignment_suggestions_status_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('assignment_suggestions');
    }
};
