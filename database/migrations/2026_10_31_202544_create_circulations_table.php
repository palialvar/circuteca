<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('circulations', function (Blueprint $table) {
            $table->id();

            $table->foreignId('user_id')
                ->constrained()
                ->cascadeOnDelete();

            $table->foreignId('library_item_id')
                ->nullable()
                ->constrained()
                ->nullOnDelete();

            $table->foreignId('book_id')
                ->nullable()
                ->constrained()
                ->nullOnDelete();

            $table->foreignId('recipient_user_id')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->string('recipient_name', 100);
            $table->string('book_title', 500);
            $table->string('type', 20);
            $table->string('status', 30);
            $table->string('previous_availability', 30)->nullable();
            $table->date('started_on');
            $table->date('completed_on')->nullable();
            $table->timestamps();

            $table->index(['library_item_id', 'status']);
            $table->index(['user_id', 'started_on', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('circulations');
    }
};