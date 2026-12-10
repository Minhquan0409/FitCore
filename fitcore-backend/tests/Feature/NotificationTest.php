<?php

namespace Tests\Feature;

use App\Enums\SubscriptionStatus;
use App\Events\MembershipActivated;
use App\Events\MembershipExpired;
use App\Events\PaymentCompleted;
use App\Models\ClassBooking;
use App\Models\ClassSession;
use App\Models\GymClass;
use App\Models\Member;
use App\Models\Payment;
use App\Models\Subscription;
use App\Models\Trainer;
use App\Models\TrainerAssignment;
use App\Models\User;
use App\Notifications\InAppNotification;
use App\Services\ClassBookingService;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class NotificationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::parse('2026-12-10 08:00:00'));
    }

    private function notify(User $user, string $title = 'Tiêu đề', string $kind = 'test'): void
    {
        $user->notify(new InAppNotification($kind, $title, 'Nội dung', '/my/classes', null));
    }

    private function titlesOf(User $user): array
    {
        return $user->notifications()->pluck('data')->pluck('title')->sort()->values()->all();
    }

    // ----- Đọc và đánh dấu -----

    public function test_a_user_lists_only_their_own_notifications_with_the_unread_count(): void
    {
        $me = User::factory()->create();
        $other = User::factory()->create();
        $this->notify($me, 'Một');
        $this->notify($me, 'Hai');
        $this->notify($other, 'Của người khác');
        $me->notifications->firstWhere(fn ($notification) => $notification->data['title'] === 'Một')->markAsRead();

        $this->actingAs($me);

        $this->getJson(route('api.notifications.index'))
            ->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('unread_count', 1)
            ->assertJsonMissing(['title' => 'Của người khác']);
        $this->getJson(route('api.notifications.index', ['unread' => 1]))->assertJsonCount(1, 'data')->assertJsonPath('data.0.title', 'Hai');
        $this->getJson(route('api.notifications.unread-count'))->assertOk()->assertJsonPath('unread_count', 1);
    }

    public function test_every_role_has_a_notification_inbox_and_guests_do_not(): void
    {
        $this->getJson(route('api.notifications.index'))->assertUnauthorized();

        foreach ([User::factory()->admin()->create(), User::factory()->trainer()->create(), User::factory()->create()] as $user) {
            $this->notify($user);
            $this->actingAs($user)->getJson(route('api.notifications.index'))->assertOk()->assertJsonCount(1, 'data');
        }
    }

    public function test_marking_read_works_for_own_notifications_and_is_404_for_others(): void
    {
        $me = User::factory()->create();
        $other = User::factory()->create();
        $this->notify($me);
        $this->notify($other);
        $mine = $me->notifications()->sole();
        $theirs = $other->notifications()->sole();

        $this->actingAs($me);
        $this->postJson(route('api.notifications.read', $theirs->id))->assertNotFound();
        $this->assertNull($theirs->refresh()->read_at);

        $this->postJson(route('api.notifications.read', $mine->id))->assertOk()->assertJsonPath('data.read', true);
        $this->assertNotNull($mine->refresh()->read_at);
        $this->postJson(route('api.notifications.read', 'khong-ton-tai'))->assertNotFound();
    }

    public function test_read_all_only_touches_the_callers_notifications(): void
    {
        $me = User::factory()->create();
        $other = User::factory()->create();
        $this->notify($me);
        $this->notify($me);
        $this->notify($other);

        $this->actingAs($me)->postJson(route('api.notifications.read-all'))->assertOk()->assertJsonPath('unread_count', 0);

        $this->assertSame(0, $me->unreadNotifications()->count());
        $this->assertSame(1, $other->unreadNotifications()->count());
    }

    public function test_the_list_is_paginated(): void
    {
        $me = User::factory()->create();
        foreach (range(1, 17) as $i) {
            $this->notify($me, "Tin {$i}");
        }

        $this->actingAs($me)->getJson(route('api.notifications.index'))->assertJsonCount(15, 'data')->assertJsonPath('meta.last_page', 2);
    }

    // ----- Tự động tạo từ sự kiện nghiệp vụ -----

    public function test_payment_and_activation_events_notify_the_member(): void
    {
        $payment = Payment::factory()->create();
        $subscription = $payment->subscription->forceFill(['status' => SubscriptionStatus::Active, 'start_date' => '2026-12-10', 'end_date' => '2027-01-08']);
        $subscription->save();

        PaymentCompleted::dispatch($payment);
        MembershipActivated::dispatch($subscription);

        $user = $payment->member->user;
        $this->assertSame(['Gói tập đã được kích hoạt', 'Thanh toán thành công'], $this->titlesOf($user));
        $this->assertStringContainsString('10/12/2026 đến 08/01/2027', $user->notifications->firstWhere(fn ($notification) => $notification->data['kind'] === 'membership.activated')->data['body']);
    }

    public function test_booking_notifies_the_member_but_a_self_cancel_does_not(): void
    {
        [$member, $class] = [Member::factory()->create(), GymClass::factory()->create(['name' => 'Yoga'])];
        $session = ClassSession::factory()->create(['gym_class_id' => $class->id, 'starts_at' => '2026-12-12 09:00:00', 'ends_at' => '2026-12-12 10:00:00']);
        Subscription::factory()->active()->create(['member_id' => $member->id, 'category' => 'class', 'gym_class_id' => $class->id]);
        $this->actingAs($member->user);

        $booking = ClassBooking::findOrFail($this->postJson(route('api.my.class-sessions.book', $session))->assertCreated()->json('data.id'));
        $this->assertSame(['Đặt chỗ thành công'], $this->titlesOf($member->user));

        $this->postJson(route('api.my.class-bookings.cancel', $booking))->assertOk();
        $this->assertSame(['Đặt chỗ thành công'], $this->titlesOf($member->user));
    }

    public function test_cancelling_a_session_notifies_every_booked_member_with_the_reason(): void
    {
        $admin = User::factory()->admin()->create();
        $session = ClassSession::factory()->create(['starts_at' => '2026-12-12 09:00:00', 'ends_at' => '2026-12-12 10:00:00']);
        $booked = ClassBooking::factory()->count(2)->create(['class_session_id' => $session->id]);
        $bystander = Member::factory()->create();

        $this->actingAs($admin)->postJson(route('api.admin.class-sessions.cancel', $session), ['reason' => 'Mất điện'])->assertOk();

        foreach ($booked as $booking) {
            $notification = $booking->member->user->notifications()->sole();
            $this->assertSame('Buổi học bị hủy', $notification->data['title']);
            $this->assertStringContainsString('Mất điện', $notification->data['body']);
        }
        $this->assertSame(0, $bystander->user->notifications()->count());
    }

    public function test_an_admin_cancelling_a_booking_notifies_the_member(): void
    {
        $session = ClassSession::factory()->create(['starts_at' => '2026-12-12 09:00:00', 'ends_at' => '2026-12-12 10:00:00']);
        $booking = ClassBooking::factory()->create(['class_session_id' => $session->id]);

        $this->actingAs(User::factory()->admin()->create())->postJson(route('api.admin.class-bookings.cancel', $booking))->assertOk();

        $this->assertSame(['Chỗ đã đặt bị hủy'], $this->titlesOf($booking->member->user));
    }

    public function test_the_service_itself_refuses_an_inactive_account(): void
    {
        $member = Member::factory()->create();
        $session = ClassSession::factory()->create();
        $member->user->forceFill(['status' => 'inactive'])->save();

        $this->expectException(ValidationException::class);
        app(ClassBookingService::class)->book($member, $session, $member->user);
    }

    // ----- Gói hết hạn -----

    public function test_expiry_is_announced_once_per_subscription(): void
    {
        $expired = Subscription::factory()->active()->create(['start_date' => '2026-11-01', 'end_date' => '2026-12-09']);
        Subscription::factory()->active()->create(['start_date' => '2026-11-10', 'end_date' => '2026-12-10']);
        Subscription::factory()->active()->create(['start_date' => '2026-11-01', 'end_date' => '2026-12-05', 'status' => SubscriptionStatus::Cancelled]);
        Subscription::factory()->active()->create(['start_date' => '2026-11-01', 'end_date' => '2026-12-05', 'status' => SubscriptionStatus::Suspended]);
        Subscription::factory()->create();

        $this->artisan('memberships:notify-expired')->assertSuccessful();
        $this->artisan('memberships:notify-expired')->assertSuccessful();

        $this->assertNotNull($expired->refresh()->expired_notified_at);
        $this->assertSame(1, DatabaseNotification::count());
        $this->assertSame(['Gói tập đã hết hạn'], $this->titlesOf($expired->member->user));
    }

    public function test_expiry_dispatches_the_event_once(): void
    {
        Event::fake([MembershipExpired::class]);
        Subscription::factory()->active()->create(['start_date' => '2026-11-01', 'end_date' => '2026-12-09']);

        $this->artisan('memberships:notify-expired');
        $this->artisan('memberships:notify-expired');

        Event::assertDispatchedTimes(MembershipExpired::class, 1);
    }

    public function test_the_command_is_scheduled_daily(): void
    {
        $event = collect(app(Schedule::class)->events())
            ->first(fn ($event) => str_contains($event->command, 'memberships:notify-expired'));

        $this->assertNotNull($event);
        $this->assertSame('10 0 * * *', $event->expression);
    }

    // ----- Gửi thông báo -----

    private function announcement(array $overrides = []): array
    {
        return ['audience' => 'members', 'title' => 'Nghỉ lễ', 'body' => 'Phòng tập nghỉ ngày 25/12.', ...$overrides];
    }

    public function test_admin_announces_to_a_group_and_inactive_accounts_and_the_sender_are_skipped(): void
    {
        $admin = User::factory()->admin()->create();
        $members = Member::factory()->count(2)->create();
        $inactive = Member::factory()->create();
        $inactive->user->forceFill(['status' => 'inactive'])->save();
        $trainer = Trainer::factory()->create();

        $this->actingAs($admin);

        $this->postJson(route('api.announcements.store'), $this->announcement())->assertCreated()->assertJsonPath('recipients', 2);
        foreach ($members as $member) {
            $this->assertSame(['Nghỉ lễ'], $this->titlesOf($member->user));
            $this->assertSame($admin->name, $member->user->notifications()->sole()->data['sender']);
        }
        $this->assertSame(0, $inactive->user->notifications()->count());
        $this->assertSame(0, $trainer->user->notifications()->count());

        $this->postJson(route('api.announcements.store'), $this->announcement(['audience' => 'trainers']))->assertJsonPath('recipients', 1);
        $this->postJson(route('api.announcements.store'), $this->announcement(['audience' => 'everyone']))->assertJsonPath('recipients', 3);
        $this->assertSame(0, $admin->notifications()->count());
        $this->assertDatabaseHas('activity_logs', ['action' => 'announcement.sent', 'user_id' => $admin->id]);
    }

    public function test_announcement_validation(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        $this->postJson(route('api.announcements.store'), [])->assertJsonValidationErrors(['audience', 'title', 'body']);
        // Nhóm của huấn luyện viên không dùng được cho Admin và ngược lại.
        $this->postJson(route('api.announcements.store'), $this->announcement(['audience' => 'assigned']))->assertJsonValidationErrors('audience');
        $this->postJson(route('api.announcements.store'), $this->announcement(['title' => str_repeat('a', 121)]))->assertJsonValidationErrors('title');
        $this->postJson(route('api.announcements.store'), $this->announcement(['body' => str_repeat('a', 1001)]))->assertJsonValidationErrors('body');
    }

    public function test_a_trainer_announces_only_to_assigned_members(): void
    {
        $admin = User::factory()->admin()->create();
        $trainer = Trainer::factory()->create();
        $mine = Member::factory()->count(2)->create();
        $stranger = Member::factory()->create();
        foreach ($mine as $member) {
            TrainerAssignment::create(['trainer_id' => $trainer->id, 'member_id' => $member->id, 'assigned_by' => $admin->id, 'started_at' => now()]);
        }
        $ended = Member::factory()->create();
        TrainerAssignment::create(['trainer_id' => $trainer->id, 'member_id' => $ended->id, 'assigned_by' => $admin->id, 'started_at' => now()->subDay(), 'ended_at' => now()]);

        $this->actingAs($trainer->user);

        $this->postJson(route('api.announcements.store'), $this->announcement(['audience' => 'assigned']))->assertCreated()->assertJsonPath('recipients', 2);
        $this->assertSame(0, $stranger->user->notifications()->count());
        $this->assertSame(0, $ended->user->notifications()->count());

        $this->postJson(route('api.announcements.store'), $this->announcement(['audience' => 'selected', 'member_ids' => [$mine[0]->id]]))->assertJsonPath('recipients', 1);
        $this->assertSame(2, $mine[0]->user->notifications()->count());
        $this->assertSame(1, $mine[1]->user->notifications()->count());
    }

    public function test_a_trainer_cannot_target_members_outside_their_scope(): void
    {
        $trainer = Trainer::factory()->create();
        $mine = Member::factory()->create();
        $stranger = Member::factory()->create();
        TrainerAssignment::create(['trainer_id' => $trainer->id, 'member_id' => $mine->id, 'assigned_by' => User::factory()->admin()->create()->id, 'started_at' => now()]);

        $this->actingAs($trainer->user);

        $this->postJson(route('api.announcements.store'), $this->announcement(['audience' => 'selected', 'member_ids' => [$mine->id, $stranger->id]]))->assertForbidden();
        $this->postJson(route('api.announcements.store'), $this->announcement(['audience' => 'selected']))->assertJsonValidationErrors('member_ids');
        $this->postJson(route('api.announcements.store'), $this->announcement(['audience' => 'everyone']))->assertJsonValidationErrors('audience');
        $this->assertDatabaseCount('notifications', 0);
    }

    public function test_members_and_guests_cannot_send_announcements(): void
    {
        $this->postJson(route('api.announcements.store'), $this->announcement())->assertUnauthorized();

        $this->actingAs(Member::factory()->create()->user)->postJson(route('api.announcements.store'), $this->announcement())->assertForbidden();
    }

    public function test_a_trainer_lists_only_their_assigned_members_as_recipients(): void
    {
        $trainer = Trainer::factory()->create();
        $mine = Member::factory()->create();
        Member::factory()->create();
        TrainerAssignment::create(['trainer_id' => $trainer->id, 'member_id' => $mine->id, 'assigned_by' => User::factory()->admin()->create()->id, 'started_at' => now()]);

        $this->actingAs($trainer->user)->getJson(route('api.trainer.members.options'))
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $mine->id)->assertJsonMissingPath('data.0.email');

        $this->actingAs(Member::factory()->create()->user)->getJson(route('api.trainer.members.options'))->assertForbidden();
    }
}
