<?php

namespace Tests\Feature;

use App\Models\ClassSession;
use App\Models\GymClass;
use App\Models\Member;
use App\Models\MembershipPlan;
use App\Models\Payroll;
use App\Models\PtSessionRecord;
use App\Models\Subscription;
use App\Models\Trainer;
use App\Models\TrainerAttendance;
use App\Models\User;
use App\Services\TrainerAssignmentService;
use App\Services\TrainerAttendanceService;
use Database\Seeders\PlanCatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** Lương huấn luyện viên theo docs/07: mỗi buổi trả đúng một lần, bảng đã duyệt bị khóa. */
class PayrollTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Trainer $trainer;

    private Member $member;

    private Subscription $package;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::parse('2026-11-01 08:00:00'));
        $this->seed(PlanCatalogSeeder::class);
        // Đơn giá riêng của kịch bản, để đổi mặc định không làm lệch các con số bên dưới.
        config(['payroll.defaults.pt_rate' => 100_000]);

        $this->admin = User::factory()->admin()->create();
        $this->trainer = Trainer::factory()->create();
        $this->member = Member::factory()->create();
        $this->actingAs($this->admin);
        app(TrainerAssignmentService::class)->assign($this->member, $this->trainer, $this->admin);
        $this->package = $this->buy('PT30');
    }

    private function buy(string $code): Subscription
    {
        $plan = MembershipPlan::where('code', $code)->firstOrFail();
        $id = $this->postJson(route('api.admin.members.subscriptions.store', $this->member), ['membership_plan_id' => $plan->id])
            ->assertCreated()->json('data.id');
        $payment = $this->postJson(route('api.admin.subscriptions.payments.store', $id), ['method' => 'cash', 'idempotency_key' => 'buy-key-000000-'.$id])
            ->assertCreated()->json('data.id');
        $this->postJson(route('api.admin.payments.confirm', $payment))->assertOk();

        return Subscription::findOrFail($id);
    }

    private function ptSession(string $at, ?Trainer $trainer = null): PtSessionRecord
    {
        static $sequence = 0;

        return PtSessionRecord::create([
            'subscription_id' => $this->package->id,
            'member_id' => $this->member->id,
            'trainer_id' => ($trainer ?? $this->trainer)->id,
            'performed_at' => $at,
            'idempotency_key' => 'payroll-key-'.str_pad((string) ++$sequence, 8, '0', STR_PAD_LEFT),
            'recorded_by' => $this->admin->id,
        ]);
    }

    private function classSession(string $class, string $startsAt): ClassSession
    {
        $start = Carbon::parse($startsAt);

        return ClassSession::factory()->create([
            'gym_class_id' => GymClass::where('name', $class)->firstOrFail()->id,
            'trainer_id' => $this->trainer->id,
            'starts_at' => $start,
            'ends_at' => $start->copy()->addHour(),
        ]);
    }

    private function createPayroll(string $month, int $standardDays = 25): int
    {
        return $this->actingAs($this->admin)
            ->postJson(route('api.admin.payrolls.store'), ['month' => $month, 'standard_days' => $standardDays])
            ->assertCreated()->json('data.id');
    }

    /** Chấm mọi ngày thứ Hai đến thứ Bảy của tháng; số ngày muộn, vắng lấy từ đầu tháng, còn lại đúng giờ. */
    private function attend(string $month = '2026-11', int $late = 0, int $absent = 0, int $unpaid = 0, ?Trainer $trainer = null): void
    {
        $statuses = [...array_fill(0, $late, 'late'), ...array_fill(0, $absent, 'absent'), ...array_fill(0, $unpaid, 'unpaid_leave')];
        $days = app(TrainerAttendanceService::class)->workingDays(Carbon::createFromFormat('!Y-m', $month));

        foreach ($days as $index => $date) {
            TrainerAttendance::create([
                'trainer_id' => ($trainer ?? $this->trainer)->id,
                'work_date' => $date,
                'status' => $statuses[$index] ?? 'present',
                'recorded_by' => $this->admin->id,
            ]);
        }
    }

    private function sheet(int $payroll): TestResponse
    {
        return $this->actingAs($this->admin)->getJson(route('api.admin.payrolls.show', $payroll))->assertOk();
    }

    private function approve(int $payroll, ?int $total = null): TestResponse
    {
        $total ??= $this->sheet($payroll)->json('total');

        return $this->postJson(route('api.admin.payrolls.approve', $payroll), ['expected_total' => $total]);
    }

    public function test_the_documented_example_is_calculated_and_kept_after_approval(): void
    {
        for ($day = 1; $day <= 20; $day++) {
            $this->ptSession(sprintf('2026-11-%02d 09:00', $day));
        }

        $yoga = [];
        foreach (range(1, 8) as $day) {
            $yoga[] = $this->classSession('Yoga cơ bản', "2026-11-{$day} 17:00");
            $this->classSession('Zumba', "2026-11-{$day} 18:00");
        }
        foreach (range(1, 4) as $day) {
            $this->classSession('Kickboxing', "2026-11-{$day} 19:00");
        }

        $this->travelTo(Carbon::parse('2026-12-02 08:00:00'));
        $this->patchJson(route('api.admin.class-sessions.pay', $yoga[0]), ['trainer_late' => true])
            ->assertOk()->assertJsonPath('data.pay.trainer_late', true);

        $this->attend(late: 1);
        $payroll = $this->createPayroll('2026-11', 26);

        $this->sheet($payroll)
            ->assertJsonPath('rows.0.salary_by_days', 6_730_769)
            ->assertJsonPath('rows.0.allowance', 500_000)
            ->assertJsonPath('rows.0.pt_amount', 2_000_000)
            ->assertJsonPath('rows.0.teaching_amount', 2_080_000)
            ->assertJsonPath('rows.0.on_time_amount', 570_000)
            ->assertJsonPath('rows.0.attendance_bonus', 250_000)
            ->assertJsonPath('rows.0.total', 12_130_769)
            ->assertJsonPath('warnings', []);

        $this->approve($payroll)->assertOk()->assertJsonPath('data.status.value', 'approved')->assertJsonPath('data.total', 12_130_769);

        // Đổi tham số sau khi duyệt không làm đổi bảng đã chốt.
        $this->putJson(route('api.admin.payroll-settings.update'), [
            'base_salary' => 9_000_000, 'allowance' => 0, 'pt_rate' => 200_000, 'attendance_bonus' => 0, 'late_deduction' => 0,
        ])->assertOk()->assertJsonPath('data.base_salary', 9_000_000);
        $this->sheet($payroll)->assertJsonPath('rows.0.total', 12_130_769);
        $this->getJson(route('api.admin.payrolls.items.lines', [$payroll, $this->trainer]))->assertOk()
            ->assertJsonCount(20, 'data.pt_sessions')->assertJsonCount(20, 'data.class_sessions');
    }

    public function test_only_sessions_of_the_month_that_really_happened_are_counted(): void
    {
        $this->ptSession('2026-11-01 00:00');
        $this->ptSession('2026-11-30 23:59');
        $this->ptSession('2026-12-01 00:00');
        $excluded = $this->classSession('Zumba', '2026-11-05 18:00');
        $cancelled = $this->classSession('Zumba', '2026-11-06 18:00');
        $this->classSession('Zumba', '2026-11-07 18:00');
        $future = $this->classSession('Zumba', '2026-11-28 18:00');
        $this->postJson(route('api.admin.class-sessions.cancel', $cancelled), ['reason' => 'Mất điện'])->assertOk();

        $this->travelTo(Carbon::parse('2026-11-20 08:00:00'));
        $this->patchJson(route('api.admin.class-sessions.pay', $excluded), ['trainer_late' => false, 'pay_excluded_reason' => 'Không diễn ra'])->assertOk();
        $this->patchJson(route('api.admin.class-sessions.pay', $future), ['trainer_late' => true])->assertJsonValidationErrors('session');
        $this->patchJson(route('api.admin.class-sessions.pay', $cancelled), ['trainer_late' => true])->assertJsonValidationErrors('session');

        $payroll = $this->createPayroll('2026-11');

        $this->sheet($payroll)->assertJsonPath('rows.0.class_count', 1)->assertJsonPath('rows.0.pt_count', 2);
    }

    public function test_approval_needs_a_finished_month_complete_inputs_rates_and_the_total_seen(): void
    {
        $this->attend();
        $payroll = $this->createPayroll('2026-11');
        $this->approve($payroll)->assertJsonValidationErrors('payroll');

        $this->travelTo(Carbon::parse('2026-12-02 08:00:00'));
        $other = Trainer::factory()->create();
        // Tạo sau khi tháng kết thúc thì không thuộc kỳ này.
        $this->assertCount(1, $this->sheet($payroll)->json('rows'));
        $this->attend(trainer: $other);

        // Còn một ngày chưa chấm thì chưa duyệt được.
        $last = TrainerAttendance::query()->where('trainer_id', $other->id)->where('work_date', '2026-11-30')->firstOrFail();
        $last->delete();
        $this->sheet($payroll)->assertJsonPath('warnings.0', '1 huấn luyện viên còn ngày chưa chấm công.');
        $this->approve($payroll)->assertJsonValidationErrors('payroll');
        $last->replicate()->save();

        $this->approve($payroll, 1)->assertJsonValidationErrors('payroll');

        $boxing = GymClass::factory()->create(['name' => 'Boxing']);
        ClassSession::factory()->create([
            'gym_class_id' => $boxing->id, 'trainer_id' => $this->trainer->id,
            'starts_at' => '2026-11-10 10:00', 'ends_at' => '2026-11-10 11:00',
        ]);
        $this->approve($payroll)->assertJsonValidationErrors('payroll');

        // Đặt đơn giá cho bộ môn thì buổi còn trống giá được điền.
        $this->putJson(route('api.admin.gym-classes.update', $boxing), ['name' => 'Boxing', 'status' => 'active', 'teaching_fee' => 100_000, 'on_time_bonus' => 20_000])->assertOk();
        $this->approve($payroll)->assertOk()->assertJsonPath('data.status.value', 'approved');

        $next = $this->createPayroll('2026-12');
        $this->travelTo(Carbon::parse('2027-01-02 08:00:00'));
        $this->approve($next)->assertJsonValidationErrors('payroll');
    }

    public function test_an_approved_payroll_and_its_sessions_are_locked(): void
    {
        $session = $this->classSession('Zumba', '2026-11-05 18:00');
        $this->travelTo(Carbon::parse('2026-12-02 08:00:00'));
        $this->attend();
        $payroll = $this->createPayroll('2026-11');
        $this->approve($payroll)->assertOk();

        $this->putJson(route('api.admin.trainer-attendances.save', $this->trainer), ['date' => '2026-11-05', 'status' => 'absent'])->assertJsonValidationErrors('date');
        $this->postJson(route('api.admin.trainer-attendances.mark-day'), ['date' => '2026-11-05'])->assertJsonValidationErrors('date');
        $this->getJson(route('api.admin.trainer-attendances.index', ['month' => '2026-11']))->assertJsonPath('data.locked', true);
        $this->patchJson(route('api.admin.payrolls.update', $payroll), ['standard_days' => 24])->assertJsonValidationErrors('payroll');
        $this->approve($payroll)->assertJsonValidationErrors('payroll');
        $this->patchJson(route('api.admin.class-sessions.pay', $session), ['trainer_late' => true])->assertJsonValidationErrors('session');
    }

    public function test_voided_and_late_recorded_sessions_are_settled_once_in_a_later_payroll(): void
    {
        $paid = $this->ptSession('2026-11-05 09:00');
        $this->travelTo(Carbon::parse('2026-12-02 08:00:00'));
        $this->attend();
        $november = $this->createPayroll('2026-11');
        $this->approve($november)->assertOk()->assertJsonPath('rows.0.pt_amount', 100_000);

        $this->postJson(route('api.admin.pt-sessions.void', $paid), ['reason' => 'Ghi nhầm'])->assertOk();
        // Buổi tháng 11 xác nhận muộn, sau khi tháng 11 đã duyệt.
        $this->ptSession('2026-11-29 09:00');
        $this->ptSession('2026-11-30 09:00');

        $this->attend('2026-12');
        $december = $this->createPayroll('2026-12');
        $this->sheet($december)
            ->assertJsonPath('rows.0.pt_count', 2)
            ->assertJsonPath('rows.0.deduction_amount', 100_000);

        $this->travelTo(Carbon::parse('2027-01-02 08:00:00'));
        $this->approve($december)->assertOk()->assertJsonPath('rows.0.total', 7_000_000 + 500_000 + 200_000 + 300_000 - 100_000);

        $january = $this->createPayroll('2027-01');
        $this->sheet($january)->assertJsonPath('rows.0.pt_count', 0)->assertJsonPath('rows.0.deduction_amount', 0);
    }

    public function test_changing_rates_keeps_sessions_already_scheduled_or_recorded(): void
    {
        $old = $this->classSession('Zumba', '2026-11-05 18:00');
        $oldRecord = $this->ptSession('2026-11-05 09:00');
        $zumba = $old->gymClass;

        $this->putJson(route('api.admin.gym-classes.update', $zumba), ['name' => 'Zumba', 'status' => 'active', 'teaching_fee' => 200_000, 'on_time_bonus' => 0])->assertOk();
        $this->putJson(route('api.admin.payroll-settings.update'), [
            'base_salary' => 7_000_000, 'allowance' => 500_000, 'pt_rate' => 150_000, 'attendance_bonus' => 300_000, 'late_deduction' => 50_000,
        ])->assertOk();

        $this->assertSame(90_000, $old->fresh()->teaching_fee);
        $this->assertSame(200_000, $this->classSession('Zumba', '2026-11-06 18:00')->teaching_fee);
        $this->assertSame(100_000, $oldRecord->fresh()->commission_amount);
        $this->assertSame(150_000, $this->ptSession('2026-11-06 09:00')->commission_amount);
    }

    public function test_drafts_are_hidden_and_each_trainer_sees_only_their_own_slip(): void
    {
        $other = Trainer::factory()->create();
        $this->travelTo(Carbon::parse('2026-12-02 08:00:00'));
        $this->attend();
        $this->attend(unpaid: 5, trainer: $other);
        $payroll = $this->createPayroll('2026-11');

        $this->actingAs($this->trainer->user);
        $this->getJson(route('api.trainer.payslips.index'))->assertOk()->assertJsonCount(0, 'data');
        $this->getJson(route('api.trainer.payslips.show', $payroll))->assertNotFound();
        $this->getJson(route('api.admin.payrolls.show', $payroll))->assertForbidden();

        $this->actingAs($this->admin);
        $this->approve($payroll)->assertOk();

        $this->actingAs($this->trainer->user);
        $this->getJson(route('api.trainer.payslips.index'))->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.trainer_id', $this->trainer->id)->assertJsonPath('data.0.total', 7_800_000);
        $this->getJson(route('api.trainer.payslips.show', $payroll))->assertOk()->assertJsonPath('data.work_days', 25);

        $this->actingAs($this->member->user)->getJson(route('api.trainer.payslips.index'))->assertForbidden();
        $this->getJson(route('api.admin.payrolls.index'))->assertForbidden();
    }

    public function test_months_are_validated(): void
    {
        $this->postJson(route('api.admin.payrolls.store'), ['month' => '2026-12', 'standard_days' => 26])->assertJsonValidationErrors('month');
        $this->createPayroll('2026-11');
        $this->postJson(route('api.admin.payrolls.store'), ['month' => '2026-11', 'standard_days' => 26])->assertJsonValidationErrors('month');
        $this->assertSame(1, Payroll::count());
    }

    public function test_the_class_pay_fields_are_hidden_from_non_admins(): void
    {
        $this->classSession('Zumba', '2026-11-05 18:00');

        $this->getJson(route('api.admin.class-sessions.index'))->assertJsonPath('data.0.pay.teaching_fee', 90_000);
        $this->actingAs($this->trainer->user)->getJson(route('api.trainer.class-sessions.index'))
            ->assertOk()->assertJsonMissingPath('data.0.pay');
    }

    public function test_a_trainer_records_one_walk_in_per_member_per_day_and_the_member_is_told(): void
    {
        $record = fn (string $route, string $key) => $this->postJson(route($route, $this->member), ['idempotency_key' => $key]);

        $this->actingAs($this->trainer->user);
        $record('api.trainer.members.pt-sessions.store', 'walk-in-key-000001')->assertCreated();
        $record('api.trainer.members.pt-sessions.store', 'walk-in-key-000002')->assertJsonValidationErrors('member');

        $this->actingAs($this->admin);
        $record('api.admin.members.pt-sessions.store', 'walk-in-key-000003')->assertCreated();

        $this->travelTo(Carbon::parse('2026-11-02 08:00:00'));
        $this->actingAs($this->trainer->user);
        $record('api.trainer.members.pt-sessions.store', 'walk-in-key-000004')->assertCreated();

        $this->assertCount(3, $this->member->user->notifications()->get()->where('data.kind', 'pt.deducted'));
    }
}
