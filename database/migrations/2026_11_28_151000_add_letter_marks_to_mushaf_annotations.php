<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mushaf_annotations', function (Blueprint $table) {
            $table->unsignedSmallInteger('letter_index')->nullable()->after('word_index');
            $table->string('letter_text', 16)->nullable()->after('letter_index');
        });

        Schema::table('teacher_word_coaching_corrections', function (Blueprint $table) {
            $table->unsignedSmallInteger('letter_index')->nullable()->after('granularity');
            $table->string('letter_text', 16)->nullable()->after('letter_index');
        });
    }

    public function down(): void
    {
        Schema::table('mushaf_annotations', function (Blueprint $table) {
            $table->dropColumn(['letter_index', 'letter_text']);
        });

        Schema::table('teacher_word_coaching_corrections', function (Blueprint $table) {
            $table->dropColumn(['letter_index', 'letter_text']);
        });
    }
};
