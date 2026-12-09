<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('premium_ai_allowance_started_at')->nullable()->after('subscription_current_period_starts_at');
        });

        // Existing eligible accounts keep their existing subscription period
        // as the one-time activation boundary; future billing events never
        // move this marker and therefore cannot replenish a daily allowance.
        DB::table('users')
            ->whereIn('subscription_tier', ['premium', 'pro'])
            ->whereNotNull('subscription_current_period_starts_at')
            ->update(['premium_ai_allowance_started_at' => DB::raw('subscription_current_period_starts_at')]);
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('premium_ai_allowance_started_at');
        });
    }
};
