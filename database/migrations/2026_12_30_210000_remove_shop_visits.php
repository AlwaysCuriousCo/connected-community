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
        Schema::dropIfExists('shop_visits');

        Schema::table('membership_plans', function (Blueprint $table) {
            $table->dropColumn('shop_visits_per_year');
        });

        // Only the untouched starter text; descriptions edited in the finance panel stay as they are.
        DB::table('membership_plans')
            ->where('slug', 'basic')
            ->where('description', 'Classes, field trips, library, mentoring, the forum, seminars and four shop visits a year.')
            ->update(['description' => 'Classes, field trips, library, mentoring, the forum and seminars.']);
    }

    /**
     * Reverse the migrations. Restores the structure only: logged visits and plan limits are gone.
     */
    public function down(): void
    {
        Schema::table('membership_plans', function (Blueprint $table) {
            $table->unsignedSmallInteger('shop_visits_per_year')->nullable()->comment('null = unlimited');
        });

        Schema::create('shop_visits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamp('visited_at');
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['user_id', 'visited_at']);
        });
    }
};
