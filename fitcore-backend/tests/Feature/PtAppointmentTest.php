<?php

namespace Tests\Feature;

use App\Enums\AccountStatus;
use App\Enums\PtAppointmentStatus;
use App\Models\ClassSession;
use App\Models\GymClass;
use App\Models\Member;
use App\Models\MembershipPlan;
use App\Models\PtAppointment;
use App\Models\PtSessionRecord;
use App\Models\Subscription;
use App\Models\Trainer;
use App\Models\User;
use App\Services\AccountService;
use App\Services\TrainerAssignmentService;
use Database\Seeders\PlanCatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** Lịch hẹn PT: chỉ hoàn thành mới trừ buổi; vắng mặt và hủy không trừ. */
class PtAppointmentTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Member $member;

    private Trainer $trainer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::parse('2026-12-10 08:00:00'));
        $this->seed(PlanCatalogSeeder::class);
        // Gói ít buổi để kịch bản dùng hết buổi gọn; gói thật trong danh mục nhiều buổi hơn.
        MembershipPlan::where('code', 'PT15')->update(['pt_sessions' => 5]);

        $this->admin = User::factory()->admin()->create();
        $this->member = Member::factory()->create();
        $this->trainer = Trainer::factory()->create();
        $this->actingAs($this->admin);
        $this->assign($this->member, $this->trainer);
    }

    private function assign(Member $member, Trainer $trainer): void
    {
        app(TrainerAssignmentService::class)->assign($member, $trainer, $this->admin);
    }

    private function buy(string $code = 'PT15', ?Member $member = null): Subscription
    {
        $this->actingAs($this->admin);
        $plan = MembershipPlan::where('code', $code)->firstOrFail();
        $id = $this->postJson(route('api.admin.members.subscriptions.store', $member ?? $this->member), ['membership_plan_id' => $plan->id])
            ->assertCreated()->json('data.id');
        $payment = $this->postJson(route('api.admin.subscriptions.payments.store', $id), ['method' => 'cash', 'idempotency_key' => 'buy-key-000000-'.$id])
            ->assertCreated()->json('data.id');
        $this->postJson(route('api.admin.payments.confirm', $payment))->assertOk();

        return Subscription::findOrFail($id);
    }

    private function schedule(string $startsAt = '2026-12-11T09:00', ?Member $member = null, int $minutes = 60): TestResponse
    {
        return $this->postJson(route('api.staff.pt-appointments.store'), [
            'member_id' => ($member ?? $this->member)->id,
            'starts_at' => $startsAt,
            'duration_minutes' => $minutes,
        ]);
    }

    private function act(string $action, int $id, array $data = []): TestResponse
    {
        return $this->postJson(route("api.staff.pt-appointments.{$action}", $id), $data);
    }

    private function statusOf(int $id): PtAppointmentStatus
    {
        return PtAppointment::findOrFail($id)->status;
    }

    private function classSession(Trainer $trainer, string $startsAt, string $endsAt): TestResponse
    {
        return $this->postJson(route('api.admin.class-sessions.store'), [
            'gym_class_id' => GymClass::firstOrFail()->id,
            'trainer_id' => $trainer->id,
            'starts_at' => $startsAt,
            'ends_at' => $endsAt,
            'capacity' => 10,
        ]);
    }

    public function test_only_completing_takes_a_session_and_each_appointment_takes_one(): void
    {
        $package = $this->buy();
        $id = $this->schedule()->assertCreated()
            ->assertJsonPath('data.trainer_name', $this->trainer->user->name)
            ->assertJsonPath('data.status.value', 'scheduled')
            ->assertJsonPath('data.duration_minutes', 60)
            ->assertJsonPath('data.can_confirm', false)
            ->json('data.id');

        $this->assertSame(0, $package->ptUsed());
        $this->act('complete', $id)->assertJsonValidationErrors(['appointment' => 'chưa bắt đầu']);
        $this->act('absent', $id)->assertJsonValidationErrors('appointment');

        // Xác nhận muộn một ngày vẫn ghi theo giờ hẹn.
        $this->travelTo(Carbon::parse('2026-12-12 10:00:00'));
        $this->act('complete', $id)->assertOk()->assertJsonPath('data.status.value', 'completed');
        $this->act('complete', $id)->assertJsonValidationErrors(['appointment' => 'đã được xử lý']);
        $this->act('cancel', $id, ['reason' => 'Nhầm'])->assertJsonValidationErrors('appointment');

        $record = PtSessionRecord::sole();
        $this->assertSame(1, $package->ptUsed());
        $this->assertSame('2026-12-11 09:00:00', $record->performed_at->toDateTimeString());
        $this->assertSame($this->trainer->id, $record->trainer_id);

        // Admin hoàn buổi: lịch vẫn là hoàn thành nhưng được đánh dấu đã hoàn.
        $this->postJson(route('api.admin.pt-sessions.void', $record), ['reason' => 'Ghi nhầm'])->assertOk();
        $this->getJson(route('api.staff.pt-appointments.index'))->assertJsonPath('data.0.refunded', true);
        $this->assertSame(0, $package->ptUsed());
    }

    public function test_absence_takes_the_session_while_cancellation_keeps_it(): void
    {
        $package = $this->buy();
        $absent = $this->schedule()->json('data.id');
        $cancelled = $this->schedule('2026-12-11T15:00')->json('data.id');

        $this->act('cancel', $cancelled)->assertJsonValidationErrors('reason');
        $this->act('cancel', $cancelled, ['reason' => 'Hội viên bận'])->assertOk()->assertJsonPath('data.cancel_reason', 'Hội viên bận');

        $this->travelTo(Carbon::parse('2026-12-11 09:30:00'));
        $this->act('absent', $absent)->assertOk()->assertJsonPath('data.status.value', 'absent');
        $this->act('complete', $absent)->assertJsonValidationErrors('appointment');

        $this->assertSame(1, $package->ptUsed());
        $this->assertDatabaseCount('pt_session_records', 1);
    }

    public function test_appointments_never_exceed_the_remaining_sessions_or_the_package_period(): void
    {
        $this->schedule()->assertJsonValidationErrors(['starts_at' => 'không còn buổi PT']);
        $package = $this->buy();

        foreach (range(11, 15) as $day) {
            $this->schedule("2026-12-{$day}T09:00")->assertCreated();
        }

        $this->schedule('2026-12-16T09:00')->assertJsonValidationErrors('starts_at');

        PtAppointment::query()->latest('id')->first()->delete();
        $this->schedule($package->end_date->copy()->addDay()->format('Y-m-d').'T09:00')->assertJsonValidationErrors('starts_at');
        $this->schedule($package->end_date->format('Y-m-d').'T09:00')->assertCreated();
    }

    public function test_time_must_be_future_open_hours_and_a_listed_duration(): void
    {
        $this->buy();

        $this->schedule('2026-12-10T07:00')->assertJsonValidationErrors(['starts_at' => 'tương lai']);
        $this->schedule('2026-12-11T05:00')->assertJsonValidationErrors(['starts_at' => 'giờ mở cửa']);
        $this->schedule('2026-12-11T21:30')->assertJsonValidationErrors('starts_at');
        $this->schedule(minutes: 75)->assertJsonValidationErrors('duration_minutes');

        $unassigned = Member::factory()->create();
        $this->buy('PT15', $unassigned);
        $this->schedule(member: $unassigned)->assertJsonValidationErrors(['member_id' => 'chưa được phân công']);
    }

    public function test_the_trainer_and_member_cannot_be_double_booked(): void
    {
        $this->buy();
        $other = Member::factory()->create();
        $this->assign($other, $this->trainer);
        $this->buy('PT15', $other);
        $this->schedule('2026-12-11T09:00')->assertCreated();

        $this->schedule('2026-12-11T09:30', $other)->assertJsonValidationErrors(['starts_at' => 'Huấn luyện viên đã có lịch PT']);
        $this->schedule('2026-12-11T10:00', $other)->assertCreated();

        // Lớp và PT chặn nhau theo cả hai chiều.
        $this->classSession($this->trainer, '2026-12-11T09:30', '2026-12-11T10:30')->assertJsonValidationErrors(['trainer_id' => 'lịch PT']);
        $this->classSession($this->trainer, '2026-12-11T14:00', '2026-12-11T15:00')->assertCreated();
        $this->schedule('2026-12-11T14:30')->assertJsonValidationErrors(['starts_at' => 'lớp học trùng giờ']);
    }

    public function test_a_member_cannot_book_a_class_over_a_pt_appointment_or_the_reverse(): void
    {
        $this->buy();
        $this->buy('YOGA01');
        $class = MembershipPlan::where('code', 'YOGA01')->firstOrFail()->gym_class_id;
        $session = ClassSession::create([
            'gym_class_id' => $class, 'trainer_id' => Trainer::factory()->create()->id,
            'starts_at' => '2026-12-11 09:00', 'ends_at' => '2026-12-11 10:00', 'capacity' => 10,
        ]);
        $id = $this->actingAs($this->admin)->schedule('2026-12-11T09:00')->assertCreated()->json('data.id');

        $this->actingAs($this->member->user)->postJson(route('api.my.class-sessions.book', $session))
            ->assertJsonValidationErrors(['session' => 'lịch PT trùng giờ']);

        $this->actingAs($this->admin)->act('cancel', $id, ['reason' => 'Đổi giờ'])->assertOk();
        $this->actingAs($this->member->user)->postJson(route('api.my.class-sessions.book', $session))->assertCreated();
        $this->actingAs($this->admin)->schedule('2026-12-11T09:30')->assertJsonValidationErrors(['starts_at' => 'đã đặt lớp học']);
    }

    public function test_a_walk_in_record_is_refused_while_an_appointment_is_waiting_today(): void
    {
        $this->buy();
        $id = $this->schedule('2026-12-10T09:00')->assertCreated()->json('data.id');
        $record = fn (string $key) => $this->postJson(route('api.admin.members.pt-sessions.store', $this->member), ['idempotency_key' => $key]);

        $record('walk-in-key-000001')->assertJsonValidationErrors(['member' => 'lịch PT lúc 09:00']);
        // Trình duyệt không thể chiếm trước khóa dành cho lịch hẹn.
        $record("appointment:{$id}")->assertJsonValidationErrors('idempotency_key');

        $this->travelTo(Carbon::parse('2026-12-10 09:05:00'));
        $this->act('complete', $id)->assertOk();
        $record('walk-in-key-000001')->assertCreated();
        $this->assertDatabaseCount('pt_session_records', 2);
    }

    public function test_using_the_last_sessions_cancels_appointments_that_can_no_longer_be_served(): void
    {
        $this->buy();
        $first = $this->schedule('2026-12-11T09:00')->json('data.id');
        $last = $this->schedule('2026-12-12T09:00')->json('data.id');

        foreach (range(1, 4) as $i) {
            $this->postJson(route('api.admin.members.pt-sessions.store', $this->member), ['idempotency_key' => "walk-in-key-00000{$i}"])->assertCreated();
        }

        $this->assertSame(PtAppointmentStatus::Scheduled, $this->statusOf($first));
        $this->assertSame(PtAppointmentStatus::Cancelled, $this->statusOf($last));
        $this->assertStringContainsString('Không còn đủ buổi', PtAppointment::find($last)->cancel_reason);
    }

    public function test_cancelling_or_suspending_the_package_cancels_future_appointments_and_tells_the_member(): void
    {
        $package = $this->buy();
        $id = $this->schedule()->json('data.id');

        $this->postJson(route('api.admin.subscriptions.suspend', $package), ['reason' => 'Đi công tác'])->assertOk();
        $this->assertSame(PtAppointmentStatus::Cancelled, $this->statusOf($id));

        $this->postJson(route('api.admin.subscriptions.resume', $package))->assertOk();
        $next = $this->schedule()->assertCreated()->json('data.id');
        $this->postJson(route('api.admin.subscriptions.cancel', $package), ['reason' => 'Chuyển nơi ở'])->assertOk();
        $this->assertSame(PtAppointmentStatus::Cancelled, $this->statusOf($next));

        $kinds = $this->member->user->notifications()->get()->pluck('data.kind');
        $this->assertSame(2, $kinds->filter(fn ($kind) => $kind === 'pt.scheduled')->count());
        $this->assertSame(2, $kinds->filter(fn ($kind) => $kind === 'pt.cancelled')->count());
    }

    public function test_changing_the_trainer_or_locking_the_member_cancels_only_future_appointments(): void
    {
        $this->buy();
        $past = $this->schedule('2026-12-10T09:00')->json('data.id');
        $future = $this->schedule('2026-12-12T09:00')->json('data.id');
        $this->travelTo(Carbon::parse('2026-12-10 11:00:00'));

        $this->assign($this->member, Trainer::factory()->create());
        $this->assertSame(PtAppointmentStatus::Scheduled, $this->statusOf($past));
        $this->assertSame(PtAppointmentStatus::Cancelled, $this->statusOf($future));

        // Huấn luyện viên cũ không còn thao tác được; Admin vẫn xác nhận và buổi ghi cho người đã hẹn.
        $this->actingAs($this->trainer->user)->act('complete', $past)->assertForbidden();
        $this->actingAs($this->admin)->act('complete', $past)->assertOk();
        $this->assertSame($this->trainer->id, PtSessionRecord::sole()->trainer_id);

        $another = $this->schedule('2026-12-13T09:00')->assertCreated()->json('data.id');
        app(AccountService::class)->changeStatus($this->member->user, AccountStatus::Inactive);
        $this->assertSame(PtAppointmentStatus::Cancelled, $this->statusOf($another));
    }

    public function test_a_trainer_only_reaches_their_assigned_members(): void
    {
        $this->buy();
        $stranger = Member::factory()->create();
        $other = Trainer::factory()->create();
        $this->assign($stranger, $other);
        $this->buy('PT30', $stranger);
        $theirs = $this->schedule('2026-12-11T09:00', $stranger)->json('data.id');

        $this->actingAs($this->trainer->user);
        $this->schedule('2026-12-11T09:00', $stranger)->assertForbidden();
        $this->act('cancel', $theirs, ['reason' => 'x'])->assertForbidden();
        $mine = $this->schedule('2026-12-11T09:00')->assertCreated()->json('data.id');
        $this->getJson(route('api.staff.pt-appointments.index'))->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $mine);
        $this->getJson(route('api.staff.pt-members'))->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $this->member->id);

        $this->actingAs($this->admin)->getJson(route('api.staff.pt-appointments.index'))->assertJsonPath('meta.total', 2);
        $this->getJson(route('api.staff.pt-appointments.index', ['trainer_id' => $other->id]))->assertJsonPath('meta.total', 1);
    }

    public function test_the_list_reports_unconfirmed_sessions_even_outside_the_date_filter(): void
    {
        $this->buy();
        $id = $this->schedule('2026-12-10T09:00')->json('data.id');
        $this->schedule('2026-12-20T09:00');
        $this->travelTo(Carbon::parse('2026-12-15 08:00:00'));

        $this->getJson(route('api.staff.pt-appointments.index', ['from' => '2026-12-15']))
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('overdue_count', 1);
        $this->getJson(route('api.staff.pt-appointments.index', ['from' => '2026-12-15', 'overdue' => 1]))
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $id)
            ->assertJsonPath('data.0.can_confirm', true);
        $this->getJson(route('api.staff.pt-appointments.index', ['status' => 'completed']))->assertJsonPath('meta.total', 0);
    }

    public function test_the_member_list_shows_balance_and_what_can_still_be_scheduled(): void
    {
        $package = $this->buy();
        $this->schedule();

        $this->getJson(route('api.staff.pt-members'))
            ->assertOk()
            ->assertJsonPath('data.0.total', 5)
            ->assertJsonPath('data.0.used', 0)
            ->assertJsonPath('data.0.remaining', 5)
            ->assertJsonPath('data.0.scheduled', 1)
            ->assertJsonPath('data.0.can_schedule', true)
            ->assertJsonPath('data.0.expiring_soon', false)
            ->assertJsonPath('data.0.end_date', $package->end_date->toDateString());

        $this->travelTo($package->end_date->copy()->subDays(2)->setTime(8, 0));
        $this->getJson(route('api.staff.pt-members'))->assertJsonPath('data.0.expiring_soon', true);
    }

    public function test_a_member_reads_only_their_appointments_and_cannot_change_them(): void
    {
        $this->buy();
        $this->postJson(route('api.staff.pt-appointments.store'), [
            'member_id' => $this->member->id, 'starts_at' => '2026-12-11T09:00', 'duration_minutes' => 60, 'note' => 'Nội bộ',
        ])->assertCreated();
        $id = PtAppointment::sole()->id;

        $this->actingAs($this->member->user)->getJson(route('api.my.pt-appointments'))
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.trainer_name', $this->trainer->user->name)
            ->assertJsonMissingPath('data.0.note')
            ->assertJsonMissingPath('data.0.can_cancel');
        $this->act('cancel', $id, ['reason' => 'x'])->assertForbidden();
        $this->getJson(route('api.staff.pt-appointments.index'))->assertForbidden();

        $this->actingAs(Member::factory()->create()->user)->getJson(route('api.my.pt-appointments'))->assertJsonPath('meta.total', 0);
    }

    public function test_the_activity_log_names_the_appointment_and_reason(): void
    {
        $this->buy();
        $id = $this->schedule()->json('data.id');
        $this->act('cancel', $id, ['reason' => 'Hội viên bận']);

        $this->getJson(route('api.admin.activity-logs.index', ['group' => 'training']))
            ->assertOk()
            ->assertJsonPath('data.0.action_label', 'Hủy lịch PT')
            ->assertJsonPath('data.0.reason', 'Hội viên bận')
            ->assertJsonPath('data.0.subject', "Lịch PT 11/12/2026 09:00 · {$this->member->member_code} · {$this->member->user->name}");
    }
}
