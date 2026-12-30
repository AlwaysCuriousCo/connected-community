<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('locations', function (Blueprint $table) {
            $table->string('slug')->nullable()->unique()->after('name');
            $table->string('description', 300)->nullable()->after('address');
            $table->json('links')->nullable()->after('description')->comment('[{type: App\Enums\LocationLinkType, url}]');
            $table->string('contact_phone')->nullable()->after('links');
            $table->string('contact_email')->nullable()->after('contact_phone');
            $table->boolean('is_public')->default(false)->after('notes');
            $table->json('public_details')->nullable()->after('is_public')->comment('App\Enums\LocationDetail values shown on the public page');
        });

        Schema::create('location_user', function (Blueprint $table) {
            $table->id();
            $table->foreignId('location_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['location_id', 'user_id']);
        });

        $this->fillSlugs();
        $this->keepVisibleLocationsVisible();
    }

    public function down(): void
    {
        Schema::dropIfExists('location_user');

        Schema::table('locations', function (Blueprint $table) {
            $table->dropUnique(['slug']);
            $table->dropColumn(['slug', 'description', 'links', 'contact_phone', 'contact_email', 'is_public', 'public_details']);
        });
    }

    private function fillSlugs(): void
    {
        $slugs = [];

        foreach (DB::table('locations')->orderBy('id')->get(['id', 'name']) as $location) {
            $base = $slug = mb_substr(Str::slug($location->name), 0, 240) ?: 'location';

            for ($i = 2; isset($slugs[$slug]); $i++) {
                $slug = "{$base}-{$i}";
            }

            $slugs[$slug] = true;

            DB::table('locations')->where('id', $location->id)->update(['slug' => $slug]);
        }
    }

    /**
     * Private locations are now hidden from guests on open events too. Any
     * that guests can already see on one becomes public, so no event loses
     * its address. The rest stay private.
     */
    private function keepVisibleLocationsVisible(): void
    {
        DB::table('locations')
            ->whereIn('id', DB::table('events')
                ->select('location_id')
                ->whereNotNull('location_id')
                ->where('members_only', false)
                ->where('published_at', '<=', now()))
            ->update(['is_public' => true]);
    }
};
