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
        Schema::create('private_conversations', function (Blueprint $table) {
            $table->id();
            // The lower user id comes first, so two people can only ever have one.
            $table->foreignId('first_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('second_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('started_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['first_user_id', 'second_user_id']);
        });

        Schema::create('user_blocks', function (Blueprint $table) {
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('blocked_id')->constrained('users')->cascadeOnDelete();
            $table->primary(['user_id', 'blocked_id']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->boolean('accepts_messages')->default(true);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('accepts_messages');
        });

        Schema::dropIfExists('user_blocks');
        Schema::dropIfExists('private_conversations');
    }
};
