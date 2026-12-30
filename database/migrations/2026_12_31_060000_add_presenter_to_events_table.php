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
        Schema::table('events', function (Blueprint $table) {
            $table->foreignId('presenter_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('recap_invited_at')->nullable();
            // Who was asked for slides, so a presenter filled in later is asked too.
            $table->unsignedBigInteger('slides_asked_of')->nullable();
        });
        Schema::table('registrations', function (Blueprint $table) {
            $table->timestamp('recap_invited_at')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->dropConstrainedForeignId('presenter_id');
            $table->dropColumn(['recap_invited_at', 'slides_asked_of']);
        });
        Schema::table('registrations', function (Blueprint $table) {
            $table->dropColumn('recap_invited_at');
        });
    }
};
