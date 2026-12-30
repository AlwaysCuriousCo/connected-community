<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\MembershipPlan;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * The seeder runs on every deployment, so it must never undo real changes.
 */
class DeploymentTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_admin_is_created_from_config_and_survives_a_second_deployment(): void
    {
        config(['community.admin.email' => 'tim@example.com', 'community.admin.password' => 'first-password']);
        $this->seed(DatabaseSeeder::class);

        $admin = User::where('email', 'tim@example.com')->sole();
        $this->assertTrue($admin->hasRole(Role::Admin));
        $this->assertTrue($admin->hasVerifiedEmail());

        $admin->update(['name' => 'Tim', 'password' => 'my-own-password']);
        $this->seed(DatabaseSeeder::class);

        $admin = User::where('email', 'tim@example.com')->sole();
        $this->assertSame('Tim', $admin->name);
        $this->assertTrue(Hash::check('my-own-password', $admin->password));
    }

    public function test_an_admin_without_a_configured_password_never_gets_a_guessable_one(): void
    {
        config(['community.admin.email' => 'tim@example.com', 'community.admin.password' => null]);
        $this->seed(DatabaseSeeder::class);

        $this->assertFalse(Hash::check('password', User::where('email', 'tim@example.com')->sole()->password));
    }

    public function test_plan_edits_survive_a_second_deployment(): void
    {
        $this->seed(DatabaseSeeder::class);
        MembershipPlan::where('slug', 'basic')->sole()->update(['price_cents' => 2500]);

        $this->seed(DatabaseSeeder::class);

        $this->assertSame(2500, MembershipPlan::where('slug', 'basic')->sole()->price_cents);
    }

    public function test_uploads_follow_the_default_cloud_disk(): void
    {
        $diskFor = function (string $default): string {
            $previous = $_SERVER['FILESYSTEM_DISK'] ?? null;
            $_SERVER['FILESYSTEM_DISK'] = $default;

            try {
                return (require config_path('media-library.php'))['disk_name'];
            } finally {
                $_SERVER['FILESYSTEM_DISK'] = $previous;
            }
        };

        $this->assertSame('s3', $diskFor('s3'));
        $this->assertSame('public', $diskFor('local'));
    }
}
