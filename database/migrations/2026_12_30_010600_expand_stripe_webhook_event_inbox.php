<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stripe_webhook_events', function (Blueprint $table) {
            if (! Schema::hasColumn('stripe_webhook_events', 'status')) {
                $table->string('status', 32)->default('processed');
            }
            if (! Schema::hasColumn('stripe_webhook_events', 'livemode')) {
                $table->boolean('livemode')->nullable();
            }
            if (! Schema::hasColumn('stripe_webhook_events', 'payload')) {
                $table->json('payload')->nullable();
            }
            if (! Schema::hasColumn('stripe_webhook_events', 'attempts')) {
                $table->unsignedSmallInteger('attempts')->default(0);
            }
            if (! Schema::hasColumn('stripe_webhook_events', 'last_error')) {
                $table->text('last_error')->nullable();
            }
            if (! Schema::hasColumn('stripe_webhook_events', 'available_at')) {
                $table->timestamp('available_at')->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('stripe_webhook_events', function (Blueprint $table) {
            foreach (['status', 'livemode', 'payload', 'attempts', 'last_error', 'available_at'] as $column) {
                if (Schema::hasColumn('stripe_webhook_events', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
