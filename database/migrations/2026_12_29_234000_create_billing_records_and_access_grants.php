<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('billing_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('owner_user_id')->constrained('users')->cascadeOnDelete();
            $table->string('scope', 32)->default('personal');
            $table->string('stripe_customer_id')->nullable();
            $table->string('stripe_subscription_id')->nullable();
            $table->string('stripe_price_id')->nullable();
            $table->json('subscription_items')->nullable();
            $table->string('purchased_plan', 32)->nullable();
            $table->string('purchased_plan_key', 64)->nullable();
            $table->string('status', 32)->default('free');
            $table->timestamp('period_starts_at')->nullable();
            $table->timestamp('period_ends_at')->nullable();
            $table->timestamp('trial_starts_at')->nullable();
            $table->timestamp('trial_ends_at')->nullable();
            $table->boolean('cancel_at_period_end')->default(false);
            $table->timestamp('cancel_at')->nullable();
            $table->string('scheduled_plan', 64)->nullable();
            $table->timestamp('scheduled_at')->nullable();
            $table->string('sync_state', 32)->default('local');
            $table->unsignedBigInteger('state_at')->nullable();
            $table->timestamps();
            $table->unique(['owner_user_id', 'scope']);
            $table->index('stripe_subscription_id');
            $table->index('stripe_price_id');
        });

        Schema::create('access_grants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('owner_user_id')->constrained('users')->cascadeOnDelete();
            $table->string('scope', 32)->default('personal');
            $table->string('source', 32);
            $table->string('plan', 32);
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->foreignId('billing_record_id')->nullable()->constrained('billing_records')->nullOnDelete();
            $table->string('clock', 32)->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();
            $table->index(['owner_user_id', 'scope', 'source']);
            $table->index('ends_at');
        });

        Schema::create('feature_usage_idempotency', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('feature', 64);
            $table->string('idempotency_key', 80);
            $table->date('period_on');
            $table->timestamps();
            $table->unique(['user_id', 'feature', 'idempotency_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('feature_usage_idempotency');
        Schema::dropIfExists('access_grants');
        Schema::dropIfExists('billing_records');
    }
};
