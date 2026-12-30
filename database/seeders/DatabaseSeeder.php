<?php

namespace Database\Seeders;

use App\Enums\MembershipMode;
use App\Enums\Permission;
use App\Enums\Role;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission as PermissionModel;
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

        foreach (Permission::cases() as $permission) {
            PermissionModel::findOrCreate($permission->value);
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

        $password = config('community.admin.password') ?: (app()->isLocal() ? 'password' : Str::password(40));

        $admin = User::query()->where('email', $email)->first() ?? User::forceCreate([
            'name' => config('community.admin.name'),
            'email' => $email,
            'password' => $password,
            'email_verified_at' => now(),
        ]);

        $admin->assignRole(Role::Admin);

        // No password configured: let the admin choose one. A mail failure is
        // reported but must not fail the deployment.
        if ($admin->wasRecentlyCreated && ! app()->isLocal() && ! config('community.admin.password')) {
            rescue(fn () => $admin->sendInvitation());
        }
    }
}
