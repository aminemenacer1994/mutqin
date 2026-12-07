<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('admin_complimentary_tier', 16)->nullable()->after('complimentary_pro_until');
            $table->timestamp('admin_complimentary_until')->nullable()->after('admin_complimentary_tier');
            $table->index('admin_complimentary_until');
        });

        Schema::create('subscription_admin_audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('actor_user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('subject_user_id')->constrained('users')->cascadeOnDelete();
            $table->string('action', 64);
            $table->json('metadata')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['subject_user_id', 'created_at'], 'sub_admin_audit_subject_created_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('subscription_admin_audit_logs');

        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['admin_complimentary_until']);
            $table->dropColumn(['admin_complimentary_tier', 'admin_complimentary_until']);
        });
    }
};
