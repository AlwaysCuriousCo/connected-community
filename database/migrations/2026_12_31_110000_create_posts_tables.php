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
        Schema::create('post_types', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('prompt')->nullable();
            $table->boolean('is_question')->default(false);
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('posts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('post_type_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title');
            $table->text('body');
            $table->timestamp('solved_at')->nullable();
            $table->foreignId('answer_id')->nullable()->constrained('comments')->nullOnDelete();
            $table->timestamp('hidden_at')->nullable();
            $table->timestamp('edited_at')->nullable();
            $table->timestamps();
            $table->index(['post_type_id', 'created_at']);
        });

        // A start that suits most communities. Admins can change all of it.
        foreach ([
            ['I made this', 'What did you make, and what would you do differently next time?', false],
            ['I learned this', 'What do you know now that you wish you had known before?', false],
            ["I'm stuck", 'What are you trying to do, and what have you tried so far?', true],
        ] as $index => [$name, $prompt, $isQuestion]) {
            DB::table('post_types')->insert([
                'name' => $name, 'prompt' => $prompt, 'is_question' => $isQuestion,
                'sort_order' => $index + 1, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('posts');
        Schema::dropIfExists('post_types');
    }
};
