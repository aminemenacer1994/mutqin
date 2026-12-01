<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('group_memberships', function (Blueprint $table) {
            $table->timestamp('archived_at')->nullable()->after('decided_at');
            $table->foreignId('archived_by')->nullable()->after('archived_at')->constrained('users')->nullOnDelete();
            $table->json('archive_consent_snapshot')->nullable()->after('archived_by');

            $table->index(['learning_group_id', 'membership_role', 'status', 'archived_at'], 'gm_group_role_status_archived_idx');
        });
    }

    public function down(): void
    {
        Schema::table('group_memberships', function (Blueprint $table) {
            $table->dropIndex('gm_group_role_status_archived_idx');
            $table->dropConstrainedForeignId('archived_by');
            $table->dropColumn(['archived_at', 'archive_consent_snapshot']);
        });
    }
};