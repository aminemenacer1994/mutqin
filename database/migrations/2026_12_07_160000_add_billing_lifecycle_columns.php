<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('subscription_trial_started_at')->nullable()->after('subscription_trial_ends_at');
            $table->timestamp('premium_plus_trial_used_at')->nullable()->after('subscription_trial_started_at');
            $table->string('subscription_scheduled_plan')->nullable()->after('subscription_plan');
            $table->timestamp('subscription_scheduled_at')->nullable()->after('subscription_scheduled_plan');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn([
                'subscription_trial_started_at',
                'premium_plus_trial_used_at',
                'subscription_scheduled_plan',
                'subscription_scheduled_at',
            ]);
        });
    }
};
