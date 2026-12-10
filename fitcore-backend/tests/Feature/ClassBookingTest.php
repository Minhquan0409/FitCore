<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Enums\CatalogStatus;
use App\Enums\ClassSessionStatus;
use App\Enums\SubscriptionStatus;
use App\Events\ClassBooked;
use App\Events\ClassBookingCancelled;
use App\Models\ClassBooking;
use App\Models\ClassSession;
use App\Models\GymClass;
use App\Models\Member;
use App\Models\Subscription;
use App\Models\User;
use App\Services\SubscriptionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

class ClassBookingTest extends TestCase
{
    use RefreshDatabase;

    private Member $member;

    private GymClass $class;

    private ClassSession $classSession;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::parse('2026-12-10 08:00:00'));

        $this->member = Member::factory()->create();
        $this->class = GymClass::factory()->create(['name' => 'Yoga']);
        $this->classSession = $this->makeSession();
        $this->actingAs($this->member->user);
    }

    private function makeSession(array $overrides = []): ClassSession
    {
        return ClassSession::factory()->create([
            'gym_class_id' => $this->class->id,
            'starts_at' => '2026-12-12 09:00:00',
            'ends_at' => '2026-12-12 10:00:00',
            'capacity' => 10,
            ...$overrides,
        ]);
    }

    private function subscribe(?Member $member = null, array $overrides = []): Subscription
    {
        return Subscription::factory()->active()->create([
            'member_id' => ($member ?? $this->member)->id,
            'category' => 'class',
            'gym_class_id' => $this->class->id,
            ...$overrides,
        ]);
    }

    private function book(?ClassSession $session = null)
    {
        return $this->postJson(route('api.my.class-sessions.book', $session ?? $this->classSession));
    }

    private function booking(?ClassSession $session = null, ?Member $member = null, BookingStatus $status = BookingStatus::Booked): ClassBooking
    {
        return ClassBooking::factory()->create([
            'class_session_id' => ($session ?? $this->classSession)->id,
            'member_id' => ($member ?? $this->member)->id,
            'status' => $status,
        ]);
    }

    // ----- Đặt chỗ -----

    public function test_a_member_with_the_matching_plan_books_a_seat(): void
    {
        Event::fake([ClassBooked::class]);
        $this->subscribe();

        $this->book()
            ->assertCreated()
            ->assertJsonPath('data.status.value', 'booked')
            ->assertJsonPath('data.session.gym_class', 'Yoga')
            ->assertJsonPath('data.can_cancel', true);

        $this->assertDatabaseHas('class_bookings', ['class_session_id' => $this->classSession->id, 'member_id' => $this->member->id, 'status' => 'booked']);
        $this->assertDatabaseHas('activity_logs', ['action' => 'class_booking.created']);
        Event::assertDispatchedTimes(ClassBooked::class, 1);
    }

    public function test_booking_needs_a_plan_of_the_same_class_valid_on_the_session_date(): void
    {
        $this->book()->assertJsonValidationErrors(['session' => 'Yoga']);

        // Gói bộ môn khác, gói Gym thường, gói chưa thanh toán, đã hủy, tạm ngưng đều không đủ điều kiện.
        $this->subscribe(overrides: ['gym_class_id' => GymClass::factory()->create()->id]);
        $this->subscribe(overrides: ['category' => 'gym', 'gym_class_id' => null]);
        $this->subscribe(overrides: ['status' => SubscriptionStatus::Pending, 'start_date' => null, 'end_date' => null]);
        $this->subscribe(overrides: ['status' => SubscriptionStatus::Cancelled]);
        $this->subscribe(overrides: ['status' => SubscriptionStatus::Suspended]);
        $this->book()->assertJsonValidationErrors('session');

        // Hết hạn trước ngày học (còn hạn hôm nay nhưng không còn vào ngày 12/12).
        $this->subscribe(overrides: ['start_date' => '2026-12-01', 'end_date' => '2026-12-11']);
        $this->book()->assertJsonValidationErrors('session');

        $this->assertDatabaseCount('class_bookings', 0);
    }

    public function test_a_plan_that_starts_before_the_session_but_after_today_counts(): void
    {
        $this->subscribe(overrides: ['start_date' => '2026-12-11', 'end_date' => '2027-01-09']);

        $this->book()->assertCreated();
    }

    public function test_the_same_seat_cannot_be_booked_twice(): void
    {
        $this->subscribe();

        $this->book()->assertCreated();
        $this->book()->assertJsonValidationErrors(['session' => 'đã đặt']);
        $this->assertDatabaseCount('class_bookings', 1);
    }

    public function test_a_full_session_rejects_new_bookings_but_cancelled_seats_free_up(): void
    {
        $session = $this->makeSession(['capacity' => 2, 'starts_at' => '2026-12-13 09:00:00', 'ends_at' => '2026-12-13 10:00:00']);
        $this->subscribe();
        $first = $this->booking($session, Member::factory()->create());
        $this->booking($session, Member::factory()->create());

        $this->book($session)->assertJsonValidationErrors(['session' => 'đủ chỗ']);

        $first->update(['status' => BookingStatus::Cancelled, 'cancelled_at' => now()]);
        $this->book($session)->assertCreated();
    }

    public function test_overlapping_sessions_cannot_both_be_booked(): void
    {
        $this->subscribe();
        $overlap = $this->makeSession(['starts_at' => '2026-12-12 09:30:00', 'ends_at' => '2026-12-12 10:30:00']);
        $after = $this->makeSession(['starts_at' => '2026-12-12 10:00:00', 'ends_at' => '2026-12-12 11:00:00']);

        $this->book()->assertCreated();
        $this->book($overlap)->assertJsonValidationErrors(['session' => 'trùng giờ']);
        $this->book($after)->assertCreated();
    }

    public function test_cancelled_started_and_inactive_class_sessions_cannot_be_booked(): void
    {
        $this->subscribe(overrides: ['start_date' => '2026-12-01', 'end_date' => '2026-12-31']);

        $cancelled = $this->makeSession(['status' => ClassSessionStatus::Cancelled, 'starts_at' => '2026-12-14 09:00:00', 'ends_at' => '2026-12-14 10:00:00']);
        $started = $this->makeSession(['starts_at' => '2026-12-10 07:00:00', 'ends_at' => '2026-12-10 09:00:00']);

        $this->book($cancelled)->assertJsonValidationErrors('session');
        $this->book($started)->assertJsonValidationErrors('session');

        $this->class->update(['status' => CatalogStatus::Inactive]);
        $this->book()->assertJsonValidationErrors('session');
        $this->assertDatabaseCount('class_bookings', 0);
    }

    public function test_an_inactive_account_cannot_book(): void
    {
        $this->subscribe();
        $this->member->user->forceFill(['status' => 'inactive'])->save();

        // Middleware tài khoản chặn trước (401, phiên bị thu hồi).
        $this->book()->assertUnauthorized();
        $this->assertDatabaseCount('class_bookings', 0);
    }

    public function test_only_members_book_and_the_booking_is_always_for_the_caller(): void
    {
        $other = Member::factory()->create();
        $this->subscribe($other);

        $this->actingAs(User::factory()->admin()->create());
        $this->book()->assertForbidden();

        $this->actingAs($other->user);
        $this->book()->assertCreated();
        $this->assertSame($other->id, ClassBooking::sole()->member_id);
    }

    // ----- Hủy chỗ -----

    public function test_a_member_cancels_before_the_deadline_and_can_book_again_on_the_same_row(): void
    {
        $this->subscribe();
        $this->book()->assertCreated();
        $booking = ClassBooking::sole();

        $this->postJson(route('api.my.class-bookings.cancel', $booking))
            ->assertOk()->assertJsonPath('data.status.value', 'cancelled');
        $this->assertNotNull($booking->refresh()->cancelled_at);

        $this->postJson(route('api.my.class-bookings.cancel', $booking))->assertJsonValidationErrors('booking');

        $this->book()->assertCreated();
        $this->assertDatabaseCount('class_bookings', 1);
        $this->assertNull($booking->refresh()->cancelled_at);
        $this->assertSame(3, $booking->logs()->count());
    }

    public function test_cancelling_inside_the_two_hour_window_is_refused(): void
    {
        $session = $this->makeSession(['starts_at' => '2026-12-10 09:30:00', 'ends_at' => '2026-12-10 10:30:00']);
        $booking = $this->booking($session);

        $this->postJson(route('api.my.class-bookings.cancel', $booking))->assertJsonValidationErrors(['booking' => '2 giờ']);
        $this->assertSame(BookingStatus::Booked, $booking->refresh()->status);

        // Đúng hạn chót (07:30, trước giờ học 2 giờ) vẫn hủy được.
        $this->travelTo(Carbon::parse('2026-12-10 07:30:00'));
        $this->postJson(route('api.my.class-bookings.cancel', $booking))->assertOk();
    }

    public function test_cancelling_a_started_session_is_refused_even_for_admin(): void
    {
        $session = $this->makeSession(['starts_at' => '2026-12-10 07:00:00', 'ends_at' => '2026-12-10 09:00:00']);
        $booking = $this->booking($session);

        $this->postJson(route('api.my.class-bookings.cancel', $booking))->assertJsonValidationErrors('booking');

        $this->actingAs(User::factory()->admin()->create());
        $this->postJson(route('api.admin.class-bookings.cancel', $booking))->assertJsonValidationErrors('booking');
    }

    public function test_a_member_cannot_cancel_someone_elses_booking(): void
    {
        $booking = $this->booking(member: Member::factory()->create());

        $this->postJson(route('api.my.class-bookings.cancel', $booking))->assertForbidden();
        $this->assertSame(BookingStatus::Booked, $booking->refresh()->status);
    }

    public function test_admin_cancels_inside_the_window_and_the_member_is_told(): void
    {
        Event::fake([ClassBookingCancelled::class]);
        $session = $this->makeSession(['starts_at' => '2026-12-10 09:00:00', 'ends_at' => '2026-12-10 10:00:00']);
        $booking = $this->booking($session);

        $this->actingAs(User::factory()->admin()->create());
        $this->postJson(route('api.admin.class-bookings.cancel', $booking))->assertOk()->assertJsonPath('data.status.value', 'cancelled');

        Event::assertDispatched(ClassBookingCancelled::class, fn ($event) => $event->cause === ClassBookingCancelled::BY_STAFF);
    }

    // ----- Gói mất hiệu lực -----

    public function test_cancelling_the_plan_releases_the_seats_it_covered(): void
    {
        Event::fake([ClassBookingCancelled::class]);
        $subscription = $this->subscribe();
        $other = $this->makeSession(['starts_at' => '2026-12-13 09:00:00', 'ends_at' => '2026-12-13 10:00:00']);
        $this->booking();
        $this->booking($other);

        app(SubscriptionService::class)->cancel($subscription, 'Hội viên yêu cầu', User::factory()->admin()->create());

        $this->assertSame(0, ClassBooking::where('status', BookingStatus::Booked)->count());
        Event::assertDispatchedTimes(ClassBookingCancelled::class, 2);
        Event::assertDispatched(ClassBookingCancelled::class, fn ($event) => $event->cause === ClassBookingCancelled::BY_SUBSCRIPTION);
    }

    public function test_another_valid_plan_keeps_the_seat(): void
    {
        $first = $this->subscribe();
        $this->subscribe(overrides: ['start_date' => '2026-12-10', 'end_date' => '2027-01-08']);
        $booking = $this->booking();

        app(SubscriptionService::class)->cancel($first, 'Nhầm gói', User::factory()->admin()->create());

        $this->assertSame(BookingStatus::Booked, $booking->refresh()->status);
    }

    public function test_suspending_releases_the_seats_but_other_members_are_untouched(): void
    {
        $subscription = $this->subscribe();
        $mine = $this->booking();
        $someoneElse = Member::factory()->create();
        $this->subscribe($someoneElse);
        $theirs = $this->booking(member: $someoneElse);

        app(SubscriptionService::class)->suspend($subscription, 'Chấn thương', User::factory()->admin()->create());

        $this->assertSame(BookingStatus::Cancelled, $mine->refresh()->status);
        $this->assertSame(BookingStatus::Booked, $theirs->refresh()->status);
    }

    // ----- Danh sách của hội viên -----

    public function test_the_schedule_flags_what_can_be_booked_and_why_not(): void
    {
        $this->subscribe();
        $booked = $this->makeSession(['starts_at' => '2026-12-13 09:00:00', 'ends_at' => '2026-12-13 10:00:00']);
        $this->booking($booked);
        $full = $this->makeSession(['capacity' => 1, 'starts_at' => '2026-12-14 09:00:00', 'ends_at' => '2026-12-14 10:00:00']);
        $this->booking($full, Member::factory()->create());
        $stranger = $this->makeSession(['gym_class_id' => GymClass::factory()->create(['name' => 'Zumba'])->id, 'starts_at' => '2026-12-15 09:00:00', 'ends_at' => '2026-12-15 10:00:00']);
        $this->makeSession(['status' => ClassSessionStatus::Cancelled, 'starts_at' => '2026-12-16 09:00:00', 'ends_at' => '2026-12-16 10:00:00']);
        $this->makeSession(['starts_at' => '2026-12-09 09:00:00', 'ends_at' => '2026-12-09 10:00:00']);

        $rows = collect($this->getJson(route('api.my.class-sessions.index'))->assertOk()->assertJsonCount(4, 'data')->json('data'))->keyBy('id');

        $this->assertTrue($rows[$this->classSession->id]['can_book']);
        $this->assertNull($rows[$this->classSession->id]['unavailable_reason']);
        $this->assertSame(BookingStatus::Booked->value, ClassBooking::find($rows[$booked->id]['my_booking_id'])->status->value);
        $this->assertFalse($rows[$booked->id]['can_book']);
        $this->assertStringContainsString('đủ chỗ', $rows[$full->id]['unavailable_reason']);
        $this->assertStringContainsString('Zumba', $rows[$stranger->id]['unavailable_reason']);
        $this->assertSame(1, $rows[$full->id]['booked_count']);
    }

    public function test_the_schedule_filters_by_class_and_date(): void
    {
        $zumba = GymClass::factory()->create();
        $this->makeSession(['gym_class_id' => $zumba->id, 'starts_at' => '2026-12-20 09:00:00', 'ends_at' => '2026-12-20 10:00:00']);

        $this->getJson(route('api.my.class-sessions.index', ['gym_class_id' => $zumba->id]))->assertJsonCount(1, 'data');
        $this->getJson(route('api.my.class-sessions.index', ['from' => '2026-12-20']))->assertJsonCount(1, 'data');
    }

    public function test_my_bookings_split_into_upcoming_and_history_and_hide_other_members(): void
    {
        $past = $this->makeSession(['starts_at' => '2026-12-09 09:00:00', 'ends_at' => '2026-12-09 10:00:00']);
        $cancelledSession = $this->makeSession(['status' => ClassSessionStatus::Cancelled, 'starts_at' => '2026-12-14 09:00:00', 'ends_at' => '2026-12-14 10:00:00']);
        $this->booking();
        $this->booking($past);
        $this->booking($cancelledSession, status: BookingStatus::Cancelled);
        $this->booking(member: Member::factory()->create());

        $this->getJson(route('api.my.class-bookings.index'))
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.session.id', $this->classSession->id);

        $history = $this->getJson(route('api.my.class-bookings.index', ['scope' => 'history']))->assertOk()->assertJsonCount(2, 'data');
        $this->assertSame([$cancelledSession->id, $past->id], array_column($history->json('data.*.session'), 'id'));

        $this->getJson(route('api.my.class-bookings.index', ['scope' => 'other']))->assertJsonValidationErrors('scope');
    }
}
