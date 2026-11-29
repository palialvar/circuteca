<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('book_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('library_item_id')->constrained()->cascadeOnDelete();
            $table->foreignId('requester_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('owner_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('circulation_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type', 20);
            $table->string('status', 30)->default('pending');
            $table->string('previous_availability', 30)->nullable();
            $table->timestamp('reserved_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();
            $table->unique(['library_item_id', 'requester_id', 'type'], 'book_requests_item_requester_type_unique');
            $table->index(['owner_id', 'status', 'id']);
            $table->index(['requester_id', 'status', 'id']);
            $table->index(['library_item_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('book_requests');
    }
};
