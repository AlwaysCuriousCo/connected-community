<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // When they finished or skipped the first steps.
            $table->timestamp('welcomed_at')->nullable();
            $table->timestamp('nudged_at')->nullable();
            $table->foreignId('greeter_id')->nullable()->constrained('users')->nullOnDelete();
        });

        Schema::table('post_types', function (Blueprint $table) {
            $table->boolean('is_greeting')->default(false);
        });

        DB::table('post_types')->insert([
            'name' => "I'm new here",
            'prompt' => 'What do you like to make, and what would you like to learn?',
            'is_greeting' => true,
            'sort_order' => DB::table('post_types')->max('sort_order') + 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('post_types', function (Blueprint $table) {
            $table->dropColumn('is_greeting');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('greeter_id');
            $table->dropColumn(['welcomed_at', 'nudged_at']);
        });
    }
};
