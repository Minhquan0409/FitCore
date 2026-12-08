<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\ClassBooking;
use App\Models\ClassSession;
use App\Models\Member;
use App\Models\MembershipPlan;
use App\Models\NutritionPlan;
use App\Models\Payment;
use App\Models\ProgressRecord;
use App\Models\Subscription;
use App\Models\User;
use App\Models\WorkoutPlan;
use Database\Seeders\DemoSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SchemaTest extends TestCase
{
    use RefreshDatabase;

    public function test_factories_create_related_records(): void
    {
        $payment = Payment::factory()->create();
        $booking = ClassBooking::factory()->create();
        $workout = WorkoutPlan::factory()->create();
        $nutrition = NutritionPlan::factory()->create();
        $progress = ProgressRecord::factory()->create();

        $this->assertTrue($payment->member->is($payment->subscription->member));
        $this->assertNotNull($booking->session->gymClass);
        $this->assertNotNull($booking->session->trainer->user);
        $this->assertNotNull($workout->member->user);
        $this->assertNotNull($nutrition->trainer->user);
        $this->assertNotNull($progress->recorder);
    }

    public function test_role_cannot_be_mass_assigned(): void
    {
        $user = User::factory()->create();

        $user->update(['name' => 'Tên mới', 'role' => Role::Admin->value]);

        $this->assertSame(Role::Member, $user->fresh()->role);
        $this->assertSame('Tên mới', $user->fresh()->name);
    }

    public function test_database_rejects_a_negative_price(): void
    {
        $this->expectException(QueryException::class);

        MembershipPlan::factory()->create(['price' => -1]);
    }

    public function test_database_rejects_a_session_ending_before_it_starts(): void
    {
        $this->expectException(QueryException::class);

        ClassSession::factory()->create(['starts_at' => now(), 'ends_at' => now()->subHour()]);
    }

    public function test_database_rejects_a_payment_for_another_members_subscription(): void
    {
        $subscription = Subscription::factory()->create();
        $otherMember = Member::factory()->create();

        $this->expectException(QueryException::class);

        Payment::factory()->create([
            'subscription_id' => $subscription->id,
            'member_id' => $otherMember->id,
        ]);
    }

    public function test_database_rejects_a_duplicate_booking(): void
    {
        $booking = ClassBooking::factory()->create();

        $this->expectException(QueryException::class);

        ClassBooking::factory()->create([
            'class_session_id' => $booking->class_session_id,
            'member_id' => $booking->member_id,
        ]);
    }

    public function test_demo_seeder_can_run_twice(): void
    {
        $this->seed(DemoSeeder::class);
        $this->seed(DemoSeeder::class);

        $this->assertDatabaseCount('users', 3);
        $this->assertDatabaseCount('membership_plans', 15);
        $this->assertDatabaseCount('gym_classes', 3);
        $this->assertDatabaseCount('trainer_assignments', 1);
    }
}
