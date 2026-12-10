<?php

namespace Tests\Feature;

use App\Enums\AccountStatus;
use App\Enums\CatalogStatus;
use App\Enums\ClassSessionStatus;
use App\Models\ClassBooking;
use App\Models\ClassSession;
use App\Models\GymClass;
use App\Models\MembershipPlan;
use App\Models\Trainer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** Trang chủ công khai: khách xem được thông tin đang áp dụng, không lộ dữ liệu cá nhân. */
class HomePageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::parse('2026-12-10 15:00:00'));
    }

    public function test_guest_sees_only_what_is_currently_offered(): void
    {
        $yoga = GymClass::factory()->create(['name' => 'Yoga']);
        $closed = GymClass::factory()->create(['name' => 'Zumba', 'status' => CatalogStatus::Inactive]);
        $plan = MembershipPlan::factory()->create(['status' => CatalogStatus::Active]);
        MembershipPlan::factory()->create(['status' => CatalogStatus::Inactive]);
        MembershipPlan::factory()->create(['category' => 'class', 'gym_class_id' => $closed->id, 'status' => CatalogStatus::Active]);

        $trainer = Trainer::factory()->create();
        Trainer::factory()->create(['user_id' => User::factory()->trainer()->state(['status' => AccountStatus::Inactive])]);

        $next = ClassSession::factory()->create(['gym_class_id' => $yoga->id, 'trainer_id' => $trainer->id, 'capacity' => 5]);
        ClassBooking::factory()->create(['class_session_id' => $next->id]);
        // Đã qua, đã hủy, hoặc thuộc bộ môn đã ngừng thì không hiện.
        ClassSession::factory()->create(['gym_class_id' => $yoga->id, 'trainer_id' => $trainer->id, 'starts_at' => now()->subDay(), 'ends_at' => now()->subDay()->addHour()]);
        ClassSession::factory()->create(['gym_class_id' => $yoga->id, 'trainer_id' => $trainer->id, 'status' => ClassSessionStatus::Cancelled]);
        ClassSession::factory()->create(['gym_class_id' => $closed->id, 'trainer_id' => $trainer->id]);

        $this->getJson(route('api.home'))
            ->assertOk()
            ->assertJsonPath('stats', ['trainers' => 1, 'gym_classes' => 1, 'plans' => 1])
            ->assertJsonPath('plans.*.id', [$plan->id])
            ->assertJsonPath('gym_classes.*.name', ['Yoga'])
            ->assertJsonPath('trainers.*.id', [$trainer->id])
            ->assertJsonPath('sessions.*.id', [$next->id])
            ->assertJsonPath('sessions.0.seats_left', 4);
    }

    public function test_public_data_has_no_contact_details_or_member_information(): void
    {
        $trainer = Trainer::factory()->create();
        $session = ClassSession::factory()->create(['trainer_id' => $trainer->id]);
        $booking = ClassBooking::factory()->create(['class_session_id' => $session->id]);

        $response = $this->getJson(route('api.home'))->assertOk();

        $this->assertSame(['id', 'name', 'specialization', 'experience_years', 'bio'], array_keys($response->json('trainers.0')));
        $this->assertStringNotContainsString($trainer->user->email, $response->getContent());
        $this->assertStringNotContainsString($booking->member->user->name, $response->getContent());
    }
}
