<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Enums\CatalogStatus;
use App\Enums\ClassSessionStatus;
use App\Events\ClassSessionCancelled;
use App\Models\ClassBooking;
use App\Models\ClassSession;
use App\Models\GymClass;
use App\Models\Member;
use App\Models\Trainer;
use App\Models\TrainerAssignment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

class ClassSessionTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private GymClass $class;

    private Trainer $trainer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::parse('2026-12-10 08:00:00'));

        $this->admin = User::factory()->admin()->create();
        $this->class = GymClass::factory()->create(['name' => 'Yoga']);
        $this->trainer = Trainer::factory()->create();
        $this->actingAs($this->admin);
    }

    private function payload(array $overrides = []): array
    {
        return [
            'gym_class_id' => $this->class->id,
            'trainer_id' => $this->trainer->id,
            'starts_at' => '2026-12-12T09:00',
            'ends_at' => '2026-12-12T10:00',
            'room' => 'Phòng 1',
            'capacity' => 10,
            ...$overrides,
        ];
    }

    private function makeSession(array $overrides = []): ClassSession
    {
        return ClassSession::factory()->create([
            'gym_class_id' => $this->class->id,
            'trainer_id' => $this->trainer->id,
            'starts_at' => '2026-12-12 09:00:00',
            'ends_at' => '2026-12-12 10:00:00',
            'room' => 'Phòng 1',
            'capacity' => 10,
            ...$overrides,
        ]);
    }

    private function book(ClassSession $session, ?Member $member = null): ClassBooking
    {
        return ClassBooking::factory()->create(['class_session_id' => $session->id, 'member_id' => ($member ?? Member::factory()->create())->id]);
    }

    // ----- Bộ môn -----

    public function test_admin_manages_gym_classes_and_names_stay_unique(): void
    {
        $this->postJson(route('api.admin.gym-classes.store'), ['name' => 'Zumba', 'description' => 'Nhảy'])
            ->assertCreated()->assertJsonPath('data.status.value', 'active');

        $this->postJson(route('api.admin.gym-classes.store'), ['name' => 'Zumba'])->assertJsonValidationErrors('name');
        $this->postJson(route('api.admin.gym-classes.store'), ['name' => 'Pilates', 'status' => 'inactive'])->assertJsonValidationErrors('status');

        $zumba = GymClass::where('name', 'Zumba')->sole();
        $this->putJson(route('api.admin.gym-classes.update', $zumba), ['name' => 'Zumba Fit', 'status' => 'inactive'])
            ->assertOk()->assertJsonPath('data.status.value', 'inactive');
        $this->putJson(route('api.admin.gym-classes.update', $zumba), ['name' => 'Yoga', 'status' => 'active'])->assertJsonValidationErrors('name');

        $this->getJson(route('api.admin.gym-classes.index', ['status' => 'inactive']))->assertOk()->assertJsonCount(1, 'data');

        $this->makeSession();
        $this->getJson(route('api.admin.gym-classes.index', ['search' => 'Yoga']))->assertJsonPath('data.0.sessions_count', 1);

        // Ô lọc lịch lớp của mọi vai trò chỉ gồm bộ môn đang áp dụng.
        $this->getJson(route('api.meta'))->assertJsonPath('gym_classes', [['value' => $this->class->id, 'label' => 'Yoga']]);
    }

    public function test_only_admin_reaches_the_class_management_routes(): void
    {
        $session = $this->makeSession();

        foreach ([User::factory()->trainer()->create(), User::factory()->create()] as $user) {
            Member::factory()->create(['user_id' => $user->id]);
            $this->actingAs($user);

            $this->getJson(route('api.admin.gym-classes.index'))->assertForbidden();
            $this->postJson(route('api.admin.class-sessions.store'), $this->payload())->assertForbidden();
            $this->putJson(route('api.admin.class-sessions.update', $session), $this->payload())->assertForbidden();
            $this->postJson(route('api.admin.class-sessions.cancel', $session), ['reason' => 'x'])->assertForbidden();
        }

        $this->assertDatabaseCount('class_sessions', 1);
    }

    // ----- Tạo và sửa buổi học -----

    public function test_admin_creates_a_session_and_the_response_has_the_booked_count(): void
    {
        $this->postJson(route('api.admin.class-sessions.store'), $this->payload())
            ->assertCreated()
            ->assertJsonPath('data.gym_class.name', 'Yoga')
            ->assertJsonPath('data.trainer.name', $this->trainer->user->name)
            ->assertJsonPath('data.starts_at', '2026-12-12T09:00:00+07:00')
            ->assertJsonPath('data.booked_count', 0)
            ->assertJsonPath('data.status.value', 'scheduled')
            ->assertJsonPath('data.open', true);

        $this->assertDatabaseHas('activity_logs', ['action' => 'class_session.created']);
    }

    public function test_invalid_schedules_are_rejected(): void
    {
        $cases = [
            'quá khứ' => [['starts_at' => '2026-12-09T09:00', 'ends_at' => '2026-12-09T10:00'], 'starts_at'],
            'kết thúc trước bắt đầu' => [['ends_at' => '2026-12-12T08:00'], 'ends_at'],
            'qua ngày' => [['ends_at' => '2026-12-13T07:00'], 'ends_at'],
            'trước giờ mở cửa' => [['starts_at' => '2026-12-12T05:00', 'ends_at' => '2026-12-12T06:00'], 'starts_at'],
            'sau giờ đóng cửa' => [['starts_at' => '2026-12-12T21:30', 'ends_at' => '2026-12-12T22:30'], 'starts_at'],
            'sức chứa 0' => [['capacity' => 0], 'capacity'],
            'sai định dạng' => [['starts_at' => '12/12/2026 09:00'], 'starts_at'],
            'bộ môn không có' => [['gym_class_id' => 9999], 'gym_class_id'],
            'huấn luyện viên không có' => [['trainer_id' => 9999], 'trainer_id'],
        ];

        foreach ($cases as $name => [$override, $field]) {
            $this->postJson(route('api.admin.class-sessions.store'), $this->payload($override))
                ->assertJsonValidationErrors($field, responseKey: 'errors');
        }

        $this->assertDatabaseCount('class_sessions', 0);
    }

    public function test_inactive_class_and_inactive_trainer_cannot_get_new_sessions(): void
    {
        $this->class->update(['status' => CatalogStatus::Inactive]);
        $this->postJson(route('api.admin.class-sessions.store'), $this->payload())->assertJsonValidationErrors('gym_class_id');

        $this->class->update(['status' => CatalogStatus::Active]);
        $this->trainer->user->forceFill(['status' => 'inactive'])->save();
        $this->postJson(route('api.admin.class-sessions.store'), $this->payload())->assertJsonValidationErrors('trainer_id');
    }

    public function test_trainer_and_room_cannot_be_double_booked_but_back_to_back_is_fine(): void
    {
        $this->makeSession();

        $this->postJson(route('api.admin.class-sessions.store'), $this->payload(['starts_at' => '2026-12-12T09:30', 'ends_at' => '2026-12-12T10:30', 'room' => 'Phòng 2']))
            ->assertJsonValidationErrors('trainer_id');

        $other = Trainer::factory()->create();
        $this->postJson(route('api.admin.class-sessions.store'), $this->payload(['trainer_id' => $other->id, 'starts_at' => '2026-12-12T09:30', 'ends_at' => '2026-12-12T10:30']))
            ->assertJsonValidationErrors('room');

        $this->postJson(route('api.admin.class-sessions.store'), $this->payload(['starts_at' => '2026-12-12T10:00', 'ends_at' => '2026-12-12T11:00']))
            ->assertCreated();

        // Buổi đã hủy không giữ lịch.
        $this->makeSession(['starts_at' => '2026-12-13 09:00:00', 'ends_at' => '2026-12-13 10:00:00', 'status' => ClassSessionStatus::Cancelled]);
        $this->postJson(route('api.admin.class-sessions.store'), $this->payload(['starts_at' => '2026-12-13T09:00', 'ends_at' => '2026-12-13T10:00']))->assertCreated();
    }

    public function test_a_session_can_be_updated_without_conflicting_with_itself(): void
    {
        $session = $this->makeSession();

        $this->putJson(route('api.admin.class-sessions.update', $session), $this->payload(['capacity' => 15, 'room' => 'Phòng 3']))
            ->assertOk()->assertJsonPath('data.capacity', 15)->assertJsonPath('data.room', 'Phòng 3');

        $this->assertDatabaseHas('activity_logs', ['action' => 'class_session.updated']);
    }

    public function test_a_session_with_bookings_only_changes_room_and_capacity(): void
    {
        $session = $this->makeSession();
        $this->book($session);
        $this->book($session);

        $this->putJson(route('api.admin.class-sessions.update', $session), $this->payload(['starts_at' => '2026-12-12T11:00', 'ends_at' => '2026-12-12T12:00']))
            ->assertJsonValidationErrors('starts_at');
        $this->putJson(route('api.admin.class-sessions.update', $session), $this->payload(['trainer_id' => Trainer::factory()->create()->id]))
            ->assertJsonValidationErrors('trainer_id');
        $this->putJson(route('api.admin.class-sessions.update', $session), $this->payload(['capacity' => 1]))
            ->assertJsonValidationErrors('capacity');

        $this->putJson(route('api.admin.class-sessions.update', $session), $this->payload(['capacity' => 2, 'room' => 'Phòng 9']))
            ->assertOk()->assertJsonPath('data.booked_count', 2);
    }

    public function test_started_or_cancelled_sessions_cannot_be_edited(): void
    {
        $started = $this->makeSession(['starts_at' => '2026-12-10 06:00:00', 'ends_at' => '2026-12-10 07:00:00']);
        $this->putJson(route('api.admin.class-sessions.update', $started), $this->payload())->assertJsonValidationErrors('session');

        $cancelled = $this->makeSession(['starts_at' => '2026-12-14 09:00:00', 'ends_at' => '2026-12-14 10:00:00', 'status' => ClassSessionStatus::Cancelled]);
        $this->putJson(route('api.admin.class-sessions.update', $cancelled), $this->payload(['starts_at' => '2026-12-14T09:00', 'ends_at' => '2026-12-14T10:00']))
            ->assertJsonValidationErrors('session');
    }

    // ----- Hủy buổi học -----

    public function test_cancelling_a_session_cancels_every_booking_and_names_the_members(): void
    {
        Event::fake([ClassSessionCancelled::class]);
        $session = $this->makeSession();
        $first = $this->book($session);
        $second = $this->book($session);
        $already = $this->book($session);
        $already->update(['status' => BookingStatus::Cancelled, 'cancelled_at' => now()]);

        $this->postJson(route('api.admin.class-sessions.cancel', $session), ['reason' => 'HLV nghỉ ốm'])
            ->assertOk()->assertJsonPath('data.status.value', 'cancelled')->assertJsonPath('data.booked_count', 0);

        $this->assertSame(BookingStatus::Cancelled, $first->refresh()->status);
        $this->assertNotNull($second->refresh()->cancelled_at);
        $this->assertDatabaseCount('class_bookings', 3);
        $this->assertDatabaseHas('activity_logs', ['action' => 'class_session.cancelled']);

        Event::assertDispatched(ClassSessionCancelled::class, fn (ClassSessionCancelled $event) => $event->reason === 'HLV nghỉ ốm'
            && collect($event->memberIds)->sort()->values()->all() === collect([$first->member_id, $second->member_id])->sort()->values()->all());
    }

    public function test_cancelling_needs_a_reason_and_works_only_once_before_the_start(): void
    {
        $session = $this->makeSession();

        $this->postJson(route('api.admin.class-sessions.cancel', $session))->assertJsonValidationErrors('reason');
        $this->postJson(route('api.admin.class-sessions.cancel', $session), ['reason' => 'Bảo trì'])->assertOk();
        $this->postJson(route('api.admin.class-sessions.cancel', $session), ['reason' => 'Bảo trì'])->assertJsonValidationErrors('reason');

        $started = $this->makeSession(['starts_at' => '2026-12-10 07:00:00', 'ends_at' => '2026-12-10 09:00:00']);
        $this->postJson(route('api.admin.class-sessions.cancel', $started), ['reason' => 'Bảo trì'])->assertJsonValidationErrors('reason');
    }

    // ----- Danh sách và lọc -----

    public function test_admin_lists_sessions_with_filters(): void
    {
        $this->makeSession();
        $other = GymClass::factory()->create();
        $this->makeSession(['gym_class_id' => $other->id, 'starts_at' => '2026-12-20 09:00:00', 'ends_at' => '2026-12-20 10:00:00', 'trainer_id' => Trainer::factory()->create()->id]);

        $this->getJson(route('api.admin.class-sessions.index'))->assertOk()->assertJsonCount(2, 'data');
        $this->getJson(route('api.admin.class-sessions.index', ['gym_class_id' => $other->id]))->assertJsonCount(1, 'data');
        $this->getJson(route('api.admin.class-sessions.index', ['from' => '2026-12-12', 'to' => '2026-12-12']))->assertJsonCount(1, 'data');
        $this->getJson(route('api.admin.class-sessions.index', ['from' => '2026-12-13', 'to' => '2026-12-12']))->assertJsonValidationErrors('to');
    }

    // ----- Huấn luyện viên -----

    public function test_trainer_sees_only_own_sessions_and_own_booking_lists(): void
    {
        $mine = $this->makeSession();
        $other = $this->makeSession(['trainer_id' => Trainer::factory()->create()->id, 'room' => 'Phòng 5']);
        $member = Member::factory()->create();
        $this->book($mine, $member);
        $this->book($other);

        $this->actingAs($this->trainer->user);

        $this->getJson(route('api.trainer.class-sessions.index'))
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $mine->id)->assertJsonPath('data.0.booked_count', 1);

        $this->getJson(route('api.staff.class-sessions.bookings', $mine))
            ->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.member.member_code', $member->member_code)
            ->assertJsonMissingPath('data.0.member.email')
            ->assertJsonMissingPath('data.0.member.phone');

        $this->getJson(route('api.staff.class-sessions.bookings', $other))->assertForbidden();
    }

    public function test_trainer_cannot_manage_sessions_even_for_their_own_class(): void
    {
        $session = $this->makeSession();
        $this->actingAs($this->trainer->user);

        $this->putJson(route('api.admin.class-sessions.update', $session), $this->payload())->assertForbidden();
        $this->postJson(route('api.admin.class-sessions.cancel', $session), ['reason' => 'x'])->assertForbidden();
        $this->postJson(route('api.admin.class-bookings.cancel', $this->book($session)))->assertForbidden();
    }

    public function test_a_member_cannot_read_booking_lists_and_a_trainer_route_needs_the_trainer_role(): void
    {
        $session = $this->makeSession();
        $user = Member::factory()->create()->user;

        $this->actingAs($user);
        $this->getJson(route('api.staff.class-sessions.bookings', $session))->assertForbidden();
        $this->getJson(route('api.trainer.class-sessions.index'))->assertForbidden();

        $this->actingAs($this->admin);
        $this->getJson(route('api.staff.class-sessions.bookings', $session))->assertOk();
        $this->getJson(route('api.trainer.class-sessions.index'))->assertForbidden();
    }

    public function test_assignment_does_not_give_a_trainer_other_trainers_sessions(): void
    {
        $session = $this->makeSession(['trainer_id' => Trainer::factory()->create()->id, 'room' => 'Phòng 7']);
        $member = Member::factory()->create();
        TrainerAssignment::create(['trainer_id' => $this->trainer->id, 'member_id' => $member->id, 'assigned_by' => $this->admin->id, 'started_at' => now()]);
        $this->book($session, $member);

        $this->actingAs($this->trainer->user);

        $this->getJson(route('api.staff.class-sessions.bookings', $session))->assertForbidden();
    }
}
