<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Enums\ClassSessionStatus;
use App\Models\ClassBooking;
use App\Models\ClassSession;
use App\Models\Member;
use App\Models\Trainer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class TodayClassSessionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::parse('2026-12-16 12:00:00'));
    }

    private function sessionAt(string $start, array $overrides = []): ClassSession
    {
        return ClassSession::factory()->create([
            'starts_at' => $start,
            'ends_at' => Carbon::parse($start)->addHour(),
            ...$overrides,
        ]);
    }

    private function todayIds(): array
    {
        return $this->getJson(route('api.class-sessions.today'))
            ->assertOk()
            ->assertJsonPath('date', '2026-12-16')
            ->json('data.*.id');
    }

    public function test_admin_sees_every_session_of_today_including_finished_and_cancelled(): void
    {
        $this->sessionAt('2026-12-15 23:00:00');
        $finished = $this->sessionAt('2026-12-16 00:00:00');
        $cancelled = $this->sessionAt('2026-12-16 23:00:00', ['status' => ClassSessionStatus::Cancelled]);
        $this->sessionAt('2026-12-17 00:00:00');

        $this->actingAs(User::factory()->admin()->create());

        $this->assertSame([$finished->id, $cancelled->id], $this->todayIds());
    }

    public function test_trainer_sees_only_own_sessions_of_today(): void
    {
        $trainer = Trainer::factory()->create();
        $mine = $this->sessionAt('2026-12-16 18:00:00', ['trainer_id' => $trainer->id]);
        $this->sessionAt('2026-12-16 18:00:00');
        $this->sessionAt('2026-12-17 18:00:00', ['trainer_id' => $trainer->id]);

        $this->actingAs($trainer->user);

        $this->assertSame([$mine->id], $this->todayIds());
    }

    public function test_member_sees_only_sessions_they_still_hold_a_booking_for(): void
    {
        $member = Member::factory()->create();
        $booked = $this->sessionAt('2026-12-16 08:00:00');
        $dropped = $this->sessionAt('2026-12-16 18:00:00');
        $other = $this->sessionAt('2026-12-16 19:00:00');
        $tomorrow = $this->sessionAt('2026-12-17 08:00:00');

        foreach ([[$booked, $member, BookingStatus::Booked], [$dropped, $member, BookingStatus::Cancelled], [$other, Member::factory()->create(), BookingStatus::Booked], [$tomorrow, $member, BookingStatus::Booked]] as [$session, $owner, $status]) {
            ClassBooking::factory()->create(['class_session_id' => $session->id, 'member_id' => $owner->id, 'status' => $status]);
        }

        $this->actingAs($member->user);

        $this->assertSame([$booked->id], $this->todayIds());
    }

    public function test_guest_cannot_read_today_sessions(): void
    {
        $this->getJson(route('api.class-sessions.today'))->assertUnauthorized();
    }
}
