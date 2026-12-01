<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('parent_guardian_feedback_acknowledgements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('parent_user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('teacher_note_id')->constrained('teacher_notes')->cascadeOnDelete();
            $table->timestamp('acknowledged_at');
            $table->timestamps();

            $table->unique(
                ['parent_user_id', 'teacher_note_id'],
                'parent_guardian_feedback_ack_unique',
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('parent_guardian_feedback_acknowledgements');
    }
};