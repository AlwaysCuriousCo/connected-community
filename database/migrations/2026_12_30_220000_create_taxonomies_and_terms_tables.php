<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Turns the skills list and the fixed event categories into taxonomies.
 *
 * It only copies: skills, skill_user and events.category stay as they were,
 * so nothing is lost if a deployment is rolled back. A later migration can
 * drop them.
 */
return new class extends Migration
{
    /** The categories that were fixed in code: slug (used in links) => name. */
    private const EVENT_CATEGORIES = [
        'meeting' => 'Meeting',
        'class' => 'Class',
        'open_shop' => 'Open shop',
        'social' => 'Social',
        'service' => 'Community service',
        'board' => 'Board meeting',
    ];

    public function up(): void
    {
        Schema::create('taxonomies', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('singular_name');
            $table->string('slug')->unique();
            $table->string('applies_to')->index()->comment('App\Enums\TaxonomySubject');
            $table->boolean('multiple')->default(true);
            $table->boolean('required')->default(false);
            $table->boolean('members_can_add')->default(false);
            $table->boolean('show_in_filters')->default(true);
            $table->unsignedInteger('sort_order')->default(0)->comment('0 = not dragged, sorted by name');
            $table->timestamps();
        });

        Schema::create('terms', function (Blueprint $table) {
            $table->id();
            $table->foreignId('taxonomy_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('normalized_name');
            $table->string('slug');
            $table->unsignedInteger('sort_order')->default(0)->comment('0 = not dragged, sorted by name');
            $table->timestamps();

            $table->unique(['taxonomy_id', 'normalized_name']);
            $table->unique(['taxonomy_id', 'slug']);
        });

        Schema::create('termables', function (Blueprint $table) {
            $table->id();
            $table->foreignId('term_id')->constrained()->cascadeOnDelete();
            $table->morphs('termable');

            $table->unique(['term_id', 'termable_type', 'termable_id']);
        });

        $this->copySkills();
        $this->copyEventCategories();

        // New events no longer fill it in.
        Schema::table('events', function (Blueprint $table) {
            $table->string('category')->nullable()->change();
        });
    }

    /**
     * Puts the current skills and categories back where the previous release
     * reads them. A category it does not know becomes "meeting".
     */
    public function down(): void
    {
        $this->restoreSkills();
        $this->restoreEventCategories();

        Schema::table('events', function (Blueprint $table) {
            $table->string('category')->nullable(false)->change();
        });

        Schema::dropIfExists('termables');
        Schema::dropIfExists('terms');
        Schema::dropIfExists('taxonomies');
    }

    private function copySkills(): void
    {
        $taxonomyId = DB::table('taxonomies')->insertGetId([
            'name' => 'Skills',
            'singular_name' => 'Skill',
            'slug' => 'skills',
            'applies_to' => 'members',
            'members_can_add' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $slugs = [];

        foreach (DB::table('skills')->orderBy('id')->get() as $skill) {
            $base = $slug = mb_substr(Str::slug($skill->name), 0, 240);

            for ($i = 2; isset($slugs[$slug]); $i++) {
                $slug = "{$base}-{$i}";
            }

            $slugs[$slug] = true;

            DB::table('terms')->insert([
                'taxonomy_id' => $taxonomyId,
                'name' => $skill->name,
                'normalized_name' => $skill->normalized_name,
                'slug' => $slug,
                'created_at' => $skill->created_at,
                'updated_at' => $skill->updated_at,
            ]);
        }

        DB::table('termables')->insertUsing(
            ['term_id', 'termable_type', 'termable_id'],
            DB::table('skill_user')
                ->join('skills', 'skills.id', '=', 'skill_user.skill_id')
                ->join('terms', fn (JoinClause $join) => $join
                    ->on('terms.normalized_name', '=', 'skills.normalized_name')
                    ->where('terms.taxonomy_id', $taxonomyId))
                ->select('terms.id')
                ->selectRaw('? as termable_type', ['App\Models\User'])
                ->addSelect('skill_user.user_id'),
        );
    }

    private function copyEventCategories(): void
    {
        $taxonomyId = DB::table('taxonomies')->insertGetId([
            'name' => 'Event categories',
            'singular_name' => 'Category',
            'slug' => 'category',
            'applies_to' => 'events',
            'multiple' => false,
            'required' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $position = 0;

        foreach (self::EVENT_CATEGORIES as $slug => $name) {
            DB::table('terms')->insert([
                'taxonomy_id' => $taxonomyId,
                'name' => $name,
                'normalized_name' => Str::slug($name, ''),
                'slug' => $slug,
                'sort_order' => ++$position,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        DB::table('termables')->insertUsing(
            ['term_id', 'termable_type', 'termable_id'],
            DB::table('events')
                ->join('terms', fn (JoinClause $join) => $join
                    ->on('terms.slug', '=', 'events.category')
                    ->where('terms.taxonomy_id', $taxonomyId))
                ->select('terms.id')
                ->selectRaw('? as termable_type', ['App\Models\Event'])
                ->addSelect('events.id'),
        );
    }

    private function restoreSkills(): void
    {
        $terms = $this->termsOf('skills');

        DB::table('skill_user')->delete();
        DB::table('skills')->whereNotIn('normalized_name', $terms->pluck('normalized_name'))->delete();

        foreach ($terms as $term) {
            DB::table('skills')->updateOrInsert(
                ['normalized_name' => $term->normalized_name],
                ['name' => $term->name, 'created_at' => $term->created_at, 'updated_at' => $term->updated_at],
            );
        }

        DB::table('skill_user')->insertUsing(
            ['skill_id', 'user_id'],
            DB::table('termables')
                ->join('terms', 'terms.id', '=', 'termables.term_id')
                ->join('skills', 'skills.normalized_name', '=', 'terms.normalized_name')
                ->join('users', 'users.id', '=', 'termables.termable_id')
                ->where('termables.termable_type', 'App\Models\User')
                ->whereIn('terms.id', $terms->pluck('id'))
                ->select('skills.id', 'users.id as user_id'),
        );
    }

    private function restoreEventCategories(): void
    {
        DB::table('events')->update(['category' => 'meeting']);

        foreach ($this->termsOf('category') as $term) {
            if (isset(self::EVENT_CATEGORIES[$term->slug])) {
                DB::table('events')
                    ->whereIn('id', DB::table('termables')
                        ->where('term_id', $term->id)
                        ->where('termable_type', 'App\Models\Event')
                        ->select('termable_id'))
                    ->update(['category' => $term->slug]);
            }
        }
    }

    private function termsOf(string $taxonomy): Collection
    {
        return DB::table('terms')
            ->whereIn('taxonomy_id', DB::table('taxonomies')->where('slug', $taxonomy)->select('id'))
            ->get();
    }
};
