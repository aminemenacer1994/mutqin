<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('teacher_beta_invitations');
    }

    public function down(): void
    {
        Schema::create('teacher_beta_invitations', function (Blueprint $table) {
            $table->id();
            $table->string('email')->unique();
            $table->string('name')->nullable();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('invited_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('group_id')->nullable()->constrained('teacher_beta_groups')->nullOnDelete();
            $table->timestamp('accepted_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamp('suspended_at')->nullable();
            $table->timestamp('access_expires_at')->nullable();
            $table->string('invite_token_hash', 64)->nullable();
            $table->timestamp('invite_token_expires_at')->nullable();
            $table->unsignedSmallInteger('ai_daily_limit')->nullable();
            $table->timestamps();
        });
    }
};
