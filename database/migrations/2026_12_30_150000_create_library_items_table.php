<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('library_items', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->text('description')->nullable();
            $table->string('category');
            $table->string('type');
            $table->string('url', 2048)->nullable()->comment('links only; files live in the media library');
            $table->foreignId('event_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('submitted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->boolean('is_public')->default(false);
            $table->timestamp('approved_at')->nullable()->comment('null = waiting for review');
            $table->timestamps();

            $table->index('approved_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('library_items');
    }
};
