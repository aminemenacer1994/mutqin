<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('avatar_upload_path', 512)->nullable()->after('avatar');
            $table->string('avatar_preset_key', 64)->nullable()->after('avatar_upload_path');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['avatar_upload_path', 'avatar_preset_key']);
        });
    }
};