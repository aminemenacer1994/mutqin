<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('teacher_beta_invitations', function (Blueprint $table) {
            $table->timestamp('suspended_at')->nullable()->after('revoked_at');
            $table->timestamp('access_expires_at')->nullable()->after('suspended_at');
            $table->string('invite_token_hash', 64)->nullable()->after('access_expires_at');
            $table->timestamp('invite_token_expires_at')->nullable()->after('invite_token_hash');
        });
    }

    public function down(): void
    {
        Schema::table('teacher_beta_invitations', function (Blueprint $table) {
            $table->dropColumn([
                'suspended_at',
                'access_expires_at',
                'invite_token_hash',
                'invite_token_expires_at',
            ]);
        });
    }
};