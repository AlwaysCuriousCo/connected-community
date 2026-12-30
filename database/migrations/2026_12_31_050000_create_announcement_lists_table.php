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
        // Who a private item is for, or hidden from. No rows means every member.
        Schema::create('announcement_lists', function (Blueprint $table) {
            $table->id();
            $table->foreignId('announcement_id')->constrained()->cascadeOnDelete();
            $table->string('list')->comment('role:community_manager, plan:3 or user:12');
            $table->boolean('hidden')->default(false)->comment('true = leave this list out');
            $table->unique(['announcement_id', 'list', 'hidden']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('announcement_lists');
    }
};
