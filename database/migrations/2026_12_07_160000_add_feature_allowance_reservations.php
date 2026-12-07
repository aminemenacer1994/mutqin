<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('feature_usage_counters', function (Blueprint $table) {
            $table->unsignedInteger('reserved')->default(0)->after('consumed');
        });

        Schema::create('feature_allowance_reservations', function (Blueprint $table) {
            $table->id();
            $table->uuid('public_id')->unique();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('feature', 64);
            $table->date('period_on');
            $table->string('status', 16)->default('held');
            $table->boolean('tracks_counter')->default(true);
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'feature', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('feature_allowance_reservations');

        Schema::table('feature_usage_counters', function (Blueprint $table) {
            $table->dropColumn('reserved');
        });
    }
};
