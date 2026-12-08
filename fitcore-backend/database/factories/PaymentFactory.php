<?php

namespace Database\Factories;

use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Models\Payment;
use App\Models\Subscription;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Payment>
 */
class PaymentFactory extends Factory
{
    public function definition(): array
    {
        return [
            'subscription_id' => Subscription::factory(),
            'member_id' => fn (array $a) => Subscription::findOrFail($a['subscription_id'])->member_id,
            'code' => 'GD'.fake()->unique()->numerify('##########'),
            'idempotency_key' => (string) Str::uuid(),
            'amount' => 500000,
            'method' => PaymentMethod::Cash,
            'status' => PaymentStatus::Pending,
        ];
    }
}
