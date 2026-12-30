<?php

namespace Database\Seeders;

use App\Enums\MembershipMode;
use App\Enums\Role;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role as RoleModel;

class DatabaseSeeder extends Seeder
{
    /**
     * Baseline data that is safe to run in production (idempotent), plus
     * demo content locally. See docs/deployment.md for the settings it reads.
     */
    public function run(): void
    {
        foreach (Role::cases() as $role) {
            RoleModel::findOrCreate($role->value);
        }

        if (MembershipMode::chargesDues()) {
            $this->call(MembershipPlanSeeder::class);
        }

        $this->seedAdmin();

        if (app()->isLocal()) {
            $this->call(DemoSeeder::class);
        }
    }

    /**
     * Create the platform admin once. An existing account keeps its name and
     * password, so running this on every deployment is safe.
     */
    private function seedAdmin(): void
    {
        $email = config('community.admin.email') ?: (app()->isLocal() ? 'admin@example.com' : null);

        if (! $email) {
            $this->command?->warn('No platform admin was created: ADMIN_EMAIL is not set.');

            return;
        }

        // Without a password nobody can guess their way in: the admin sets
        // one through "Forgot password" on the member sign-in page.
        $password = config('community.admin.password') ?: (app()->isLocal() ? 'password' : Str::password(40));

        $admin = User::query()->where('email', $email)->first() ?? User::forceCreate([
            'name' => config('community.admin.name'),
            'email' => $email,
            'password' => $password,
            'email_verified_at' => now(),
        ]);

        $admin->assignRole(Role::Admin);
    }
}
