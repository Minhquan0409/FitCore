<?php

namespace Tests\Feature;

use App\Enums\PtAppointmentStatus;
use App\Enums\PtScheduleStatus;
use App\Models\Member;
use App\Models\MembershipPlan;
use App\Models\PtAppointment;
use App\Models\PtSchedule;
use App\Models\PtSessionRecord;
use App\Models\Subscription;
use App\Models\Trainer;
use App\Models\User;
use App\Services\TrainerAssignmentService;
use Database\Seeders\PlanCatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** Báo nghỉ (mốc 6 tiếng), dạy bù và lịch PT cố định 3 ngày mỗi tuần. */
class PtAbsenceAndScheduleTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Member $member;

    private Trainer $trainer;

    protected function setUp(): void
    {
        parent::setUp();

        // Thứ Năm 10/12/2026, 08:00.
        $this->travelTo(Carbon::parse('2026-12-10 08:00:00'));
        $this->seed(PlanCatalogSeeder::class);

        $this->admin = User::factory()->admin()->create();
        $this->member = Member::factory()->create();
        $this->trainer = Trainer::factory()->create();
        $this->actingAs($this->admin);
        $this->assign($this->member, $this->trainer);
        $this->buy($this->member);
    }

    private function assign(Member $member, Trainer $trainer): void
    {
        app(TrainerAssignmentService::class)->assign($member, $trainer, $this->admin);
    }

    /** Gói PT 15 buổi, hạn 45 ngày. */
    private function buy(Member $member): void
    {
        $this->actingAs($this->admin);
        $plan = MembershipPlan::where('code', 'PT15')->firstOrFail();
        $id = $this->postJson(route('api.admin.members.subscriptions.store', $member), ['membership_plan_id' => $plan->id])
            ->assertCreated()->json('data.id');
        $payment = $this->postJson(route('api.admin.subscriptions.payments.store', $id), ['method' => 'cash', 'idempotency_key' => 'buy-key-000000-'.$id])
            ->assertCreated()->json('data.id');
        $this->postJson(route('api.admin.payments.confirm', $payment))->assertOk();
        $this->assertSame(15, Subscription::findOrFail($id)->pt_sessions);
    }

    private function book(string $startsAt, ?Member $member = null, ?int $makeupOf = null): TestResponse
    {
        return $this->actingAs($this->admin)->postJson(route('api.staff.pt-appointments.store'), [
            'member_id' => ($member ?? $this->member)->id,
            'starts_at' => $startsAt,
            'duration_minutes' => 60,
            'makeup_of_id' => $makeupOf,
        ]);
    }

    private function report(int $appointment, ?User $user = null): TestResponse
    {
        return $this->actingAs($user ?? $this->member->user)->postJson(route('api.my.pt-appointments.report-absence', $appointment));
    }

    private function request(array $data = []): TestResponse
    {
        return $this->actingAs($this->member->user)->postJson(route('api.my.pt-schedule.store'), [...$this->slot(), ...$data]);
    }

    private function slot(): array
    {
        return ['weekdays' => [1, 3, 5], 'start_time' => '09:00', 'duration_minutes' => 60, 'starts_on' => '2026-12-14'];
    }

    private function approve(int $schedule): TestResponse
    {
        return $this->actingAs($this->admin)->postJson(route('api.admin.pt-schedules.approve', $schedule));
    }

    private function kinds(User $user): array
    {
        return $user->notifications()->get()->pluck('data.kind')->all();
    }

    public function test_reporting_more_than_six_hours_ahead_keeps_the_session_and_owes_a_makeup(): void
    {
        // 14:01 là còn hơn 6 tiếng.
        $id = $this->book('2026-12-10T14:01')->assertCreated()->json('data.id');

        $this->report($id)->assertOk()
            ->assertJsonPath('data.status.value', 'cancelled')
            ->assertJsonPath('data.needs_makeup', true);
        $this->assertDatabaseCount('pt_session_records', 0);
        $this->assertContains('pt.absence', $this->kinds($this->trainer->user));
        // Hội viên tự báo nên không nhận thêm thông báo "lịch bị hủy".
        $this->assertNotContains('pt.cancelled', $this->kinds($this->member->user));

        $this->actingAs($this->trainer->user)->getJson(route('api.staff.pt-appointments.index', ['needs_makeup' => 1]))
            ->assertJsonPath('makeup_count', 1)
            ->assertJsonPath('data.0.id', $id);

        $makeup = $this->book('2026-12-12T09:00', makeupOf: $id)->assertCreated()->assertJsonPath('data.is_makeup', true)->json('data.id');
        $this->getJson(route('api.staff.pt-appointments.index'))->assertJsonPath('makeup_count', 0);
        $this->book('2026-12-13T09:00', makeupOf: $id)->assertJsonValidationErrors('member_id');

        // Phòng gym hủy buổi bù thì buổi gốc lại chờ xếp bù.
        $this->postJson(route('api.staff.pt-appointments.cancel', $makeup), ['reason' => 'HLV bận'])->assertOk();
        $this->getJson(route('api.staff.pt-appointments.index'))->assertJsonPath('makeup_count', 1);
    }

    public function test_reporting_six_hours_or_less_takes_the_session_and_pays_the_trainer(): void
    {
        $id = $this->book('2026-12-10T14:00')->assertCreated()->json('data.id');

        $this->actingAs($this->member->user)->getJson(route('api.my.pt-appointments', ['scope' => 'upcoming']))
            ->assertJsonPath('data.0.report_deducts', true)
            ->assertJsonPath('notice_hours', 6);
        $this->report($id)->assertOk()
            ->assertJsonPath('data.status.value', 'absent')
            ->assertJsonPath('data.needs_makeup', false);

        $record = PtSessionRecord::sole();
        $this->assertSame([$this->trainer->id, 40000], [$record->trainer_id, $record->commission_amount]);
        $this->getJson(route('api.my.pt-sessions'))
            ->assertJsonPath('balance.remaining', 14)
            ->assertJsonPath('data.0.missed', true);
        $this->getJson(route('api.my.pt-appointments', ['scope' => 'history']))->assertJsonPath('data.0.id', $id);
        $this->report($id)->assertJsonValidationErrors('appointment');
        $this->assertDatabaseCount('pt_session_records', 1);

        // Báo cáo hoạt động không tính buổi vắng là buổi đã dạy.
        $this->actingAs($this->admin)->getJson(route('api.admin.reports.trainers', ['from' => '2026-12-01', 'to' => '2026-12-31']))
            ->assertOk()->assertJsonPath('data.trainers.0.pt_sessions', 0);
    }

    public function test_not_showing_up_takes_the_session(): void
    {
        $id = $this->book('2026-12-10T09:00')->assertCreated()->json('data.id');
        $this->travelTo('2026-12-10 09:30:00');

        $this->report($id)->assertJsonValidationErrors('appointment');
        $this->actingAs($this->trainer->user)->postJson(route('api.staff.pt-appointments.absent', $id))->assertOk();

        $this->assertSame(PtAppointmentStatus::Absent, PtAppointment::findOrFail($id)->status);
        $this->assertDatabaseCount('pt_session_records', 1);
    }

    public function test_only_the_owner_can_report_an_absence(): void
    {
        $id = $this->book('2026-12-12T09:00')->assertCreated()->json('data.id');
        $stranger = Member::factory()->create();

        $this->report($id, $stranger->user)->assertForbidden();
        $this->report($id, $this->trainer->user)->assertForbidden();
        $this->assertSame(PtAppointmentStatus::Scheduled, PtAppointment::findOrFail($id)->status);
    }

    public function test_a_fixed_schedule_takes_exactly_three_days_and_waits_for_the_admin(): void
    {
        $this->request(['weekdays' => [1, 3]])->assertJsonValidationErrors('weekdays');
        $this->request(['weekdays' => [1, 2, 3, 4]])->assertJsonValidationErrors('weekdays');
        $this->request(['weekdays' => [1, 1, 3]])->assertJsonValidationErrors('weekdays.0');
        $this->request(['start_time' => '21:30'])->assertJsonValidationErrors('start_time');
        $this->request(['starts_on' => '2026-12-09'])->assertJsonValidationErrors('starts_on');

        $this->actingAs($this->member->user)->postJson(route('api.my.pt-schedule.preview'), $this->slot())
            ->assertOk()
            ->assertJsonPath('data.count', 15)
            ->assertJsonPath('data.first', '2026-12-14')
            ->assertJsonPath('data.last', '2027-01-15');
        $this->assertDatabaseCount('pt_appointments', 0);
        $this->assertDatabaseCount('pt_schedules', 0);

        $id = $this->request()->assertCreated()->assertJsonPath('data.status.value', 'pending')->json('data.id');
        $this->assertDatabaseCount('pt_appointments', 0);
        $this->assertContains('pt.schedule_requested', $this->kinds($this->admin));
        $this->request()->assertJsonValidationErrors('weekdays');

        $this->actingAs($this->trainer->user)->postJson(route('api.admin.pt-schedules.approve', $id))->assertForbidden();
        $this->approve($id)->assertOk()->assertJsonPath('data.count', 15);
        $this->approve($id)->assertJsonValidationErrors('schedule');

        $days = PtAppointment::query()->get()->map(fn (PtAppointment $item) => $item->starts_at->dayOfWeekIso)->unique()->sort()->values()->all();
        $this->assertSame([1, 3, 5], $days);
        $this->assertSame(1, count(array_keys($this->kinds($this->member->user), 'pt.schedule_approved')));
        $this->assertNotContains('pt.scheduled', $this->kinds($this->member->user));
        $this->actingAs($this->admin)->getJson(route('api.staff.pt-members'))
            ->assertJsonPath('data.0.fixed_schedule', 'Thứ 2, Thứ 4, Thứ 6 lúc 09:00 (60 phút)');
    }

    public function test_a_busy_day_is_skipped_and_moved_to_a_later_one(): void
    {
        $other = Member::factory()->create();
        $this->assign($other, $this->trainer);
        $this->buy($other);
        $this->book('2026-12-16T09:00', $other)->assertCreated();

        $this->actingAs($this->member->user)->postJson(route('api.my.pt-schedule.preview'), $this->slot())
            ->assertOk()
            ->assertJsonPath('data.count', 15)
            ->assertJsonPath('data.last', '2027-01-18')
            ->assertJsonCount(1, 'data.conflicts')
            ->assertJsonPath('data.conflicts.0.date', '2026-12-16');
    }

    public function test_a_new_schedule_replaces_the_old_one(): void
    {
        $this->approve($this->request()->json('data.id'))->assertOk();
        $second = $this->request(['weekdays' => [2, 4, 6]])->assertCreated()->json('data.id');
        $this->approve($second)->assertOk()->assertJsonPath('data.count', 15);

        $this->assertSame(15, PtAppointment::query()->scheduled()->where('pt_schedule_id', $second)->count());
        $this->assertSame(15, PtAppointment::query()->scheduled()->count());
        $this->assertSame([PtScheduleStatus::Replaced, PtScheduleStatus::Approved], PtSchedule::query()->orderBy('id')->get()->pluck('status')->all());
        $this->assertNotContains('pt.cancelled', $this->kinds($this->member->user));
    }

    public function test_withdrawing_rejecting_and_changing_trainer(): void
    {
        $id = $this->request()->json('data.id');
        $stranger = Member::factory()->create();
        $this->actingAs($stranger->user)->postJson(route('api.my.pt-schedule.withdraw', $id))->assertForbidden();
        $this->actingAs($this->member->user)->postJson(route('api.my.pt-schedule.withdraw', $id))->assertOk();

        $id = $this->request()->json('data.id');
        $this->actingAs($this->admin)->postJson(route('api.admin.pt-schedules.reject', $id))->assertJsonValidationErrors('reason');
        $this->postJson(route('api.admin.pt-schedules.reject', $id), ['reason' => 'HLV nghỉ phép'])->assertOk();
        $this->actingAs($this->member->user)->getJson(route('api.my.pt-schedule.show'))
            ->assertJsonPath('data.rejected.reject_reason', 'HLV nghỉ phép')
            ->assertJsonPath('data.pending', null);

        $this->approve($this->request()->json('data.id'))->assertOk();
        $this->assign($this->member, Trainer::factory()->create());

        $this->assertSame(0, PtAppointment::query()->scheduled()->count());
        $this->assertSame(PtScheduleStatus::Ended, PtSchedule::query()->latest('id')->first()->status);
    }
}
