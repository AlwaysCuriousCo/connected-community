<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('moderation_cases', function (Blueprint $table) {
            $table->id();
            $table->morphs('subject');
            $table->string('reason');
            $table->text('note')->nullable();
            $table->text('excerpt');
            $table->foreignId('reported_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('resolved_at')->nullable()->index();
            $table->timestamps();
        });

        Schema::table('comments', function (Blueprint $table) {
            $table->timestamp('hidden_at')->nullable();
            $table->timestamp('pinned_at')->nullable();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('trusted_at')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('trusted_at'));
        Schema::table('comments', fn (Blueprint $table) => $table->dropColumn(['hidden_at', 'pinned_at']));
        Schema::dropIfExists('moderation_cases');
    }
};
