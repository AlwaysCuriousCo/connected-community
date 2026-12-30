<?php

namespace Database\Seeders;

use App\Models\MembershipPlan;
use Illuminate\Database\Seeder;

/**
 * Starter plans. Only fills gaps, so plans edited in the finance panel
 * survive a re-seed.
 */
class MembershipPlanSeeder extends Seeder
{
    public function run(): void
    {
        MembershipPlan::firstOrCreate(['slug' => 'basic'], [
            'name' => 'Basic',
            'description' => 'Classes, field trips, library, mentoring, the forum, seminars and four shop visits a year.',
            'price_cents' => 5000,
            'shop_visits_per_year' => 4,
            'position' => 1,
        ]);

        MembershipPlan::firstOrCreate(['slug' => 'shop'], [
            'name' => 'Shop',
            'description' => 'Everything in Basic plus unlimited shop access during open shop hours.',
            'price_cents' => 12000,
            'shop_visits_per_year' => null,
            'position' => 2,
        ]);
    }
}
