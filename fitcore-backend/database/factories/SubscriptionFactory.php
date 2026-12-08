<?php

namespace Database\Factories;

use App\Enums\SubscriptionStatus;
use App\Enums\SubscriptionType;
use App\Models\Member;
use App\Models\MembershipPlan;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Subscription>
 */
class SubscriptionFactory extends Factory
{
    public function definition(): array
    {
        return [
            'member_id' => Member::factory(),
            'membership_plan_id' => MembershipPlan::factory(),
            'plan_name' => 'Gói 1 tháng',
            'price' => 500000,
            'duration_days' => 30,
            'type' => SubscriptionType::NewSubscription,
            'status' => SubscriptionStatus::Pending,
            'created_by' => User::factory()->admin(),
        ];
    }

    public function active(): static
    {
        return $this->state(fn () => [
            'status' => SubscriptionStatus::Active,
            'start_date' => today(),
            'end_date' => today()->addDays(29),
        ]);
    }
}
