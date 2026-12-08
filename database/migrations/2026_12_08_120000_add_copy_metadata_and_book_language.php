<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('books', function (Blueprint $table) {
            $table->string('language', 100)->nullable();
        });
        Schema::table('library_items', function (Blueprint $table) {
            $table->string('custom_title', 500)->nullable();
            $table->string('custom_language', 100)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('library_items', fn (Blueprint $table) => $table->dropColumn(['custom_title', 'custom_language']));
        Schema::table('books', fn (Blueprint $table) => $table->dropColumn('language'));
    }
};
