<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('books', function (Blueprint $table) {
            $table->id();
            $table->string('identity_key', 128)->unique();
            $table->string('google_volume_id', 100)->unique();
            $table->string('title', 500);
            $table->json('authors');
            $table->string('isbn', 13)->nullable();
            $table->string('publisher', 500)->nullable();
            $table->string('published_date', 30)->nullable();
            $table->text('description')->nullable();
            $table->text('thumbnail')->nullable();
            $table->text('source_url');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('books');
    }
};