<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    /**
     * Starter list. It lives here rather than in a seeder so a skill that a
     * community manager deletes or merges does not come back on re-seeding.
     */
    private const STARTERS = [
        'Band saw', 'Cabinetmaking', 'Carving', 'CNC', 'Finishing',
        'Furniture making', 'Hand tools', 'Joinery', 'Laser cutting', 'Sawmilling',
        'Scroll saw', 'Sharpening', 'Toy making', 'Veneer and marquetry', 'Woodturning',
    ];

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('skills', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('normalized_name')->unique();
            $table->timestamps();
        });

        Schema::create('skill_user', function (Blueprint $table) {
            $table->foreignId('skill_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->primary(['skill_id', 'user_id']);
            $table->index('user_id');
        });

        foreach (self::STARTERS as $name) {
            $this->skillId($name);
        }

        // Turn the old free-text field into linked skills before dropping it.
        DB::table('users')->whereNotNull('skills')->select(['id', 'skills'])->chunkById(200, function ($users): void {
            foreach ($users as $user) {
                foreach (preg_split('/[,;\n]+/', $user->skills) as $name) {
                    if ($skillId = $this->skillId($name)) {
                        DB::table('skill_user')->insertOrIgnore(['skill_id' => $skillId, 'user_id' => $user->id]);
                    }
                }
            }
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('skills');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('skills')->nullable();
        });

        DB::table('skill_user')
            ->join('skills', 'skills.id', '=', 'skill_user.skill_id')
            ->orderBy('skills.name')
            ->get(['skill_user.user_id', 'skills.name'])
            ->groupBy('user_id')
            ->each(fn ($skills, $userId) => DB::table('users')
                ->where('id', $userId)
                ->update(['skills' => Str::limit($skills->implode('name', ', '), 255, '')]));

        Schema::dropIfExists('skill_user');
        Schema::dropIfExists('skills');
    }

    private function skillId(string $name): ?int
    {
        $normalized = mb_substr(Str::slug($name, ''), 0, 255);

        if ($normalized === '') {
            return null;
        }

        return DB::table('skills')->where('normalized_name', $normalized)->value('id')
            ?? DB::table('skills')->insertGetId([
                'name' => Str::squish($name),
                'normalized_name' => $normalized,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
    }
};
