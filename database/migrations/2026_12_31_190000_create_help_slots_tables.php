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
        Schema::create('help_slots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_id')->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->string('note', 500)->nullable();
            $table->unsignedInteger('needed')->default(1);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('help_offers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('help_slot_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            // The start time they were reminded of, and the time and place they were last told.
            $table->dateTime('reminded_for')->nullable();
            $table->json('informed_of')->nullable();
            $table->timestamps();
            $table->unique(['help_slot_id', 'user_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('help_offers');
        Schema::dropIfExists('help_slots');
    }
};
