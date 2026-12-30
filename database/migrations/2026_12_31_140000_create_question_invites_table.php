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
        Schema::create('question_invites', function (Blueprint $table) {
            $table->id();
            $table->foreignId('post_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamp('created_at')->nullable();
            $table->unique(['post_id', 'user_id']);
            $table->index(['user_id', 'created_at']);
        });

        Schema::table('posts', function (Blueprint $table) {
            // When members could first see it as a question, which can be after a review.
            $table->timestamp('asked_at')->nullable();
            $table->timestamp('asked_again_at')->nullable();
        });

        DB::table('posts')->whereNull('hidden_at')
            ->whereIn('post_type_id', DB::table('post_types')->where('is_question', true)->select('id'))
            ->update(['asked_at' => DB::raw('created_at')]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('posts', function (Blueprint $table) {
            $table->dropColumn(['asked_at', 'asked_again_at']);
        });

        Schema::dropIfExists('question_invites');
    }
};
