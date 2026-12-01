<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Earlier attempts could leave the table without FKs (MySQL identifier length limit).
        Schema::dropIfExists('parent_guardian_feedback_acknowledgements');

        Schema::create('parent_guardian_feedback_acknowledgements', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('parent_user_id');
            $table->unsignedBigInteger('teacher_note_id');
            $table->foreign('parent_user_id', 'pgfa_parent_user_fk')
                ->references('id')->on('users')->cascadeOnDelete();
            $table->foreign('teacher_note_id', 'pgfa_teacher_note_fk')
                ->references('id')->on('teacher_notes')->cascadeOnDelete();
            $table->timestamp('acknowledged_at');
            $table->timestamps();

            $table->unique(
                ['parent_user_id', 'teacher_note_id'],
                'pgfa_parent_note_unique',
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('parent_guardian_feedback_acknowledgements');
    }
};