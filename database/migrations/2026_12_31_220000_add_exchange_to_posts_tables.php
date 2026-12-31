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
        Schema::table('post_types', function (Blueprint $table) {
            $table->boolean('is_exchange')->default(false);
            $table->string('done_label')->nullable();
        });

        Schema::table('posts', function (Blueprint $table) {
            $table->timestamp('expires_at')->nullable();
        });

        // A start that suits most communities. Admins can change all of it.
        foreach ([
            ['For sale', 'What is it, what condition is it in, and what do you want for it?', 'Sold'],
            ['Free', 'What is it, and when can people pick it up?', 'Taken'],
            ['Wanted', 'What are you looking for, and what is it for?', 'Found'],
            ['To borrow', 'What do you need or can you lend, and for how long?', 'Settled'],
        ] as $index => [$name, $prompt, $doneLabel]) {
            DB::table('post_types')->insert([
                'name' => $name, 'prompt' => $prompt, 'done_label' => $doneLabel, 'is_exchange' => true,
                'sort_order' => 101 + $index, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('posts', fn (Blueprint $table) => $table->dropColumn('expires_at'));
        Schema::table('post_types', fn (Blueprint $table) => $table->dropColumn(['is_exchange', 'done_label']));
    }
};
