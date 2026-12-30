<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('stripe_webhook_events') || ! Schema::hasColumn('stripe_webhook_events', 'processed_at')) {
            return;
        }

        Schema::table('stripe_webhook_events', function (Blueprint $table) {
            $table->timestamp('processed_at')->nullable()->change();
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('stripe_webhook_events') || ! Schema::hasColumn('stripe_webhook_events', 'processed_at')) {
            return;
        }

        Schema::table('stripe_webhook_events', function (Blueprint $table) {
            $table->timestamp('processed_at')->nullable(false)->change();
        });
    }
};