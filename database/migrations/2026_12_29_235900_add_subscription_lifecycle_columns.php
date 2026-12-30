<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('subscription_cancel_at')->nullable()->after('subscription_cancel_at_period_end');
            $table->boolean('subscription_collection_paused')->default(false)->after('subscription_cancel_at');
            $table->timestamp('subscription_grace_ends_at')->nullable()->after('subscription_collection_paused');
            $table->boolean('subscription_has_payment_method')->nullable()->after('subscription_grace_ends_at');
            $table->boolean('subscription_payment_action_required')->default(false)->after('subscription_has_payment_method');
        });

        Schema::table('billing_records', function (Blueprint $table) {
            $table->boolean('collection_paused')->default(false)->after('cancel_at');
            $table->timestamp('grace_ends_at')->nullable()->after('collection_paused');
            $table->boolean('has_payment_method')->nullable()->after('grace_ends_at');
            $table->boolean('payment_action_required')->default(false)->after('has_payment_method');
        });
    }

    public function down(): void
    {
        Schema::table('billing_records', function (Blueprint $table) {
            $table->dropColumn([
                'collection_paused',
                'grace_ends_at',
                'has_payment_method',
                'payment_action_required',
            ]);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn([
                'subscription_cancel_at',
                'subscription_collection_paused',
                'subscription_grace_ends_at',
                'subscription_has_payment_method',
                'subscription_payment_action_required',
            ]);
        });
    }
};
