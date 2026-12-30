<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Payroll;
use App\Models\Trainer;
use App\Models\TrainerAttendance;
use App\Models\User;
use App\Services\PayrollService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class TrainerAttendanceTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Trainer $trainer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::parse('2026-11-10 08:00:00'));
        $this->admin = User::factory()->admin()->create();
        $this->trainer = Trainer::factory()->create();
        $this->actingAs($this->admin);
    }

    private function mark(string $date, ?string $status, ?string $checkIn = null, ?Trainer $trainer = null): TestResponse
    {
        return $this->putJson(route('api.admin.trainer-attendances.save', $trainer ?? $this->trainer), [
            'date' => $date, 'status' => $status, 'check_in' => $checkIn,
        ]);
    }

    public function test_the_grid_shows_each_day_and_counts_the_month(): void
    {
        $this->mark('2026-11-02', 'present')->assertOk();
        $this->mark('2026-11-03', 'late')->assertOk();
        $this->mark('2026-11-04', 'absent')->assertOk();
        $this->mark('2026-11-05', 'paid_leave')->assertOk();
        $this->mark('2026-11-06', 'unpaid_leave')->assertOk();

        $this->getJson(route('api.admin.trainer-attendances.index'))->assertOk()
            ->assertJsonPath('data.month', '2026-11')
            ->assertJsonPath('data.locked', false)
            ->assertJsonCount(30, 'data.days')
            ->assertJsonPath('data.days.0.sunday', true)
            ->assertJsonPath('data.days.10.future', true)
            ->assertJsonPath('data.trainers.0.records.2026-11-03.status', 'late')
            ->assertJsonPath('data.trainers.0.work_days', 3)
            ->assertJsonPath('data.trainers.0.late_days', 1)
            ->assertJsonPath('data.trainers.0.absent_days', 1)
            // Đến ngày 10 có 8 ngày thứ Hai đến thứ Bảy, đã chấm 5.
            ->assertJsonPath('data.trainers.0.missing_days', 3);
    }

    public function test_the_check_in_time_decides_whether_the_day_is_late(): void
    {
        $this->mark('2026-11-02', 'present', '08:15')->assertOk()->assertJsonPath('data.trainers.0.records.2026-11-02.status', 'present');
        $this->mark('2026-11-02', 'present', '08:16')->assertOk()->assertJsonPath('data.trainers.0.records.2026-11-02.status', 'late');
        $this->mark('2026-11-02', 'late', '07:50')->assertOk()->assertJsonPath('data.trainers.0.records.2026-11-02.status', 'present');
        // Vắng thì không lưu giờ vào.
        $this->mark('2026-11-02', 'absent', '08:00')->assertOk()->assertJsonPath('data.trainers.0.records.2026-11-02.check_in', null);

        $this->assertSame(1, TrainerAttendance::count());
    }

    public function test_a_cell_can_be_cleared_and_changes_are_logged(): void
    {
        $this->mark('2026-11-02', 'late')->assertOk();
        $this->mark('2026-11-02', null)->assertOk();

        $this->assertSame(0, TrainerAttendance::count());
        $this->assertSame(2, ActivityLog::where('action', 'trainer_attendance.saved')->count());
        $this->getJson(route('api.admin.activity-logs.index', ['group' => 'payroll']))->assertOk()
            ->assertJsonPath('data.0.changes.0', ['label' => 'Chấm công', 'before' => 'Đi muộn', 'after' => null]);
    }

    public function test_marking_a_whole_day_keeps_what_was_already_marked_and_skips_inactive_trainers(): void
    {
        $other = Trainer::factory()->create();
        $gone = Trainer::factory()->create();
        $gone->user->forceFill(['status' => 'inactive'])->save();
        $this->mark('2026-11-09', 'absent')->assertOk();

        $this->postJson(route('api.admin.trainer-attendances.mark-day'), ['date' => '2026-11-09'])->assertOk();

        $this->assertSame(2, TrainerAttendance::count());
        $this->assertSame('absent', TrainerAttendance::where('trainer_id', $this->trainer->id)->first()->status->value);
        $this->assertSame('present', TrainerAttendance::where('trainer_id', $other->id)->first()->status->value);
    }

    public function test_input_is_validated_and_future_days_are_refused(): void
    {
        $this->mark('2026-11-11', 'present')->assertJsonValidationErrors('date');
        $this->postJson(route('api.admin.trainer-attendances.mark-day'), ['date' => '2026-11-11'])->assertJsonValidationErrors('date');
        $this->mark('10/11/2026', 'present')->assertJsonValidationErrors('date');
        $this->mark('2026-11-02', 'khong-co')->assertJsonValidationErrors('status');
        $this->mark('2026-11-02', 'present', '8 giờ')->assertJsonValidationErrors('check_in');
        $this->mark('2026-11-02', 'present', trainer: null)->assertOk();
        $this->getJson(route('api.admin.trainer-attendances.index', ['month' => '11-2026']))->assertJsonValidationErrors('month');
    }

    public function test_only_admins_reach_the_timesheet(): void
    {
        $this->actingAs($this->trainer->user);

        $this->getJson(route('api.admin.trainer-attendances.index'))->assertForbidden();
        $this->mark('2026-11-02', 'present')->assertForbidden();
        $this->assertSame(0, TrainerAttendance::count());
    }

    public function test_payroll_counts_paid_leave_but_not_unpaid_leave_and_keeps_the_bonus(): void
    {
        $this->mark('2026-11-02', 'present')->assertOk();
        $this->mark('2026-11-03', 'paid_leave')->assertOk();
        $this->mark('2026-11-04', 'unpaid_leave')->assertOk();

        $payroll = app(PayrollService::class)->create('2026-11', 25, $this->admin);
        $row = app(PayrollService::class)->sheet(Payroll::findOrFail($payroll->id))['rows']->first();

        $this->assertSame(2, $row['work_days']);
        $this->assertSame(560_000, $row['salary_by_days']);
        $this->assertSame(300_000, $row['attendance_bonus']);
        $this->assertSame(22, $row['missing_days']);
    }
}
