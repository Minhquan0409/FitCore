<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Enums\ClassSessionStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\SubscriptionStatus;
use App\Models\Attendance;
use App\Models\ClassBooking;
use App\Models\ClassSession;
use App\Models\GymClass;
use App\Models\Member;
use App\Models\Payment;
use App\Models\Subscription;
use App\Models\Trainer;
use App\Models\TrainerAssignment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ReportTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::parse('2026-12-10 10:00:00'));
        $this->admin = User::factory()->admin()->create();
        $this->actingAs($this->admin);
    }

    private function pay(string $paidAt, int $amount, PaymentStatus $status = PaymentStatus::Paid, PaymentMethod $method = PaymentMethod::Cash, array $subscription = []): Payment
    {
        return Payment::factory()->create([
            'subscription_id' => Subscription::factory()->create(['category' => 'gym', 'plan_name' => 'Gym 1 tháng', ...$subscription]),
            'amount' => $amount,
            'status' => $status,
            'method' => $method,
            'paid_at' => $status === PaymentStatus::Pending ? null : $paidAt,
        ]);
    }

    // ----- Doanh thu -----

    public function test_revenue_counts_only_paid_payments_inside_the_range(): void
    {
        $this->pay('2026-12-05 09:00:00', 500000);
        $this->pay('2026-12-05 18:00:00', 300000, method: PaymentMethod::BankTransfer, subscription: ['category' => 'class', 'plan_name' => 'Yoga 1 tháng', 'gym_class_id' => GymClass::factory()->create()->id]);
        $this->pay('2026-12-10 08:00:00', 200000);
        // Không được tính: ngoài khoảng, hoàn tiền, chờ, thất bại, đã hủy.
        $this->pay('2026-11-30 23:59:59', 111111);
        $this->pay('2026-12-06 09:00:00', 100000, PaymentStatus::Refunded);
        $this->pay('', 999999, PaymentStatus::Pending);
        $this->pay('2026-12-07 09:00:00', 888888, PaymentStatus::Failed);
        $this->pay('2026-12-07 09:00:00', 777777, PaymentStatus::Cancelled);

        $response = $this->getJson(route('api.admin.reports.revenue', ['from' => '2026-12-01', 'to' => '2026-12-10']))->assertOk();

        $response->assertJsonPath('range', ['from' => '2026-12-01', 'to' => '2026-12-10'])
            ->assertJsonPath('data.group', 'day')
            ->assertJsonPath('data.total', '1000000.00')
            ->assertJsonPath('data.payments', 3)
            ->assertJsonPath('data.average', '333333.33')
            ->assertJsonPath('data.refunded', ['total' => '100000.00', 'payments' => 1])
            ->assertJsonCount(10, 'data.series');

        $series = collect($response->json('data.series'))->pluck('amount', 'bucket');
        $this->assertSame('800000.00', $series['2026-12-05']);
        $this->assertSame('200000.00', $series['2026-12-10']);
        $this->assertSame('0.00', $series['2026-12-06']);

        $this->assertSame(['cash', 'bank_transfer'], array_column($response->json('data.by_method.*.method'), 'value'));
        $this->assertSame('700000.00', $response->json('data.by_method.0.amount'));
        $byCategory = collect($response->json('data.by_category'))->keyBy('category.value');
        $this->assertSame('700000.00', $byCategory['gym']['amount']);
        $this->assertSame('300000.00', $byCategory['class']['amount']);
        $this->assertSame('Gym 1 tháng', $response->json('data.top_plans.0.plan'));
    }

    public function test_revenue_includes_the_whole_last_day_and_groups_by_month_for_long_ranges(): void
    {
        $this->pay('2026-12-10 23:59:59', 100000);
        $this->pay('2026-10-15 12:00:00', 400000);

        $response = $this->getJson(route('api.admin.reports.revenue', ['from' => '2026-10-01', 'to' => '2026-12-10']))->assertOk();

        $response->assertJsonPath('data.group', 'month')->assertJsonPath('data.total', '500000.00');
        $this->assertSame([['bucket' => '2026-10', 'amount' => '400000.00'], ['bucket' => '2026-11', 'amount' => '0.00'], ['bucket' => '2026-12', 'amount' => '100000.00']], $response->json('data.series'));
    }

    public function test_an_empty_database_gives_zeroes_not_errors(): void
    {
        $this->getJson(route('api.admin.reports.revenue'))->assertOk()
            ->assertJsonPath('data.total', '0.00')->assertJsonPath('data.average', '0.00')->assertJsonPath('data.by_method', [])->assertJsonCount(30, 'data.series')
            ->assertJsonPath('range', ['from' => '2026-11-11', 'to' => '2026-12-10']);
        $this->getJson(route('api.admin.reports.attendance'))->assertOk()->assertJsonPath('data.visits', 0)->assertJsonPath('data.average_minutes', null);
        $this->getJson(route('api.admin.reports.classes'))->assertOk()->assertJsonPath('data.totals.fill_rate', null);
        $this->getJson(route('api.admin.reports.trainers'))->assertOk()->assertJsonPath('data.trainers', []);
        $this->getJson(route('api.admin.reports.members'))->assertOk()->assertJsonPath('data.total', 0);
    }

    public function test_range_validation(): void
    {
        $route = 'api.admin.reports.revenue';

        $this->getJson(route($route, ['from' => '10/12/2026']))->assertJsonValidationErrors('from');
        $this->getJson(route($route, ['from' => '2026-12-10', 'to' => '2026-12-01']))->assertJsonValidationErrors('to');
        $this->getJson(route($route, ['from' => '2025-01-01', 'to' => '2026-12-10']))->assertJsonValidationErrors(['to' => '366']);
        $this->getJson(route($route, ['from' => '2026-01-01', 'to' => '2026-12-10', 'group' => 'day']))->assertJsonValidationErrors('group');
        $this->getJson(route($route, ['group' => 'year']))->assertJsonValidationErrors('group');
        $this->getJson(route($route, ['from' => '2026-12-01', 'to' => '2026-12-10', 'group' => 'month']))->assertOk()->assertJsonCount(1, 'data.series');
    }

    // ----- Hội viên -----

    public function test_member_statistics_and_growth(): void
    {
        $withPlan = Member::factory()->create(['joined_at' => '2026-12-02', 'gender' => 'female']);
        Subscription::factory()->active()->create(['member_id' => $withPlan->id, 'category' => 'gym', 'end_date' => '2026-12-15']);
        Subscription::factory()->active()->create(['member_id' => $withPlan->id, 'category' => 'class', 'gym_class_id' => GymClass::factory()->create()->id, 'end_date' => '2027-01-20']);
        $expiredPlan = Member::factory()->create(['joined_at' => '2026-11-10', 'gender' => 'male']);
        Subscription::factory()->active()->create(['member_id' => $expiredPlan->id, 'start_date' => '2026-10-01', 'end_date' => '2026-11-30']);
        Member::factory()->create(['joined_at' => '2026-10-20', 'gender' => null]);
        Member::factory()->for(User::factory()->inactive())->create(['joined_at' => '2026-09-01', 'gender' => null]);
        Member::factory()->create(['joined_at' => '2026-08-05', 'gender' => null]);

        $response = $this->getJson(route('api.admin.reports.members', ['from' => '2026-10-01', 'to' => '2026-12-10']))->assertOk();

        $response->assertJsonPath('data.total', 5)->assertJsonPath('data.active', 4)->assertJsonPath('data.inactive', 1)
            ->assertJsonPath('data.new_in_range', 3)
            ->assertJsonPath('data.with_active_plan', 1)
            ->assertJsonPath('data.without_active_plan', 3)
            ->assertJsonPath('data.expiring_subscriptions', ['days' => 7, 'count' => 1]);

        // Tổng lũy kế bắt đầu từ số hội viên trước khoảng (2: tháng 8 và 9).
        $this->assertSame([
            ['bucket' => '2026-10', 'new' => 1, 'total' => 3],
            ['bucket' => '2026-11', 'new' => 1, 'total' => 4],
            ['bucket' => '2026-12', 'new' => 1, 'total' => 5],
        ], $response->json('data.growth'));

        $gender = collect($response->json('data.by_gender'))->mapWithKeys(fn ($row) => [$row['gender']['value'] => $row['count']]);
        $this->assertEquals(['female' => 1, 'male' => 1, 'unknown' => 3], $gender->only(['female', 'male', 'unknown'])->all());

        $plans = collect($response->json('data.plans_by_category'))->mapWithKeys(fn ($row) => [$row['category']['value'] => $row['count']]);
        $this->assertSame(1, $plans['gym']);
        $this->assertSame(1, $plans['class']);
    }

    // ----- Điểm danh -----

    public function test_attendance_statistics(): void
    {
        [$first, $second] = Member::factory()->count(2)->create();
        $visit = fn (Member $member, string $in, ?string $out = null) => Attendance::factory()->create(['member_id' => $member->id, 'checked_in_at' => $in, 'checked_out_at' => $out]);
        $visit($first, '2026-12-01 06:00:00', '2026-12-01 07:00:00');
        $visit($first, '2026-12-02 06:30:00', '2026-12-02 08:00:00');
        $visit($second, '2026-12-02 18:00:00');
        $visit($first, '2026-12-10 06:15:00');
        // Ngoài khoảng.
        $visit($second, '2026-11-20 06:00:00', '2026-11-20 07:00:00');

        $response = $this->getJson(route('api.admin.reports.attendance', ['from' => '2026-12-01', 'to' => '2026-12-10']))->assertOk();

        $response->assertJsonPath('data.visits', 4)->assertJsonPath('data.unique_members', 2)
            ->assertJsonPath('data.average_per_day', 0.4)->assertJsonPath('data.average_minutes', 75)
            // Lượt 12/02 18:00 chưa check-out và đã qua ngày; lượt hôm nay vẫn còn "đang tập".
            ->assertJsonPath('data.forgotten_check_outs', 1)
            ->assertJsonPath('data.top_members.0.visits', 3)->assertJsonPath('data.top_members.0.member_code', $first->member_code);

        $series = collect($response->json('data.series'))->pluck('visits', 'bucket');
        $this->assertSame([1, 2, 1], [$series['2026-12-01'], $series['2026-12-02'], $series['2026-12-10']]);

        $hours = collect($response->json('data.by_hour'))->pluck('visits', 'hour');
        $this->assertSame([3, 1], [$hours[6], $hours[18]]);
        $this->assertSame(0, $hours[7]);
    }

    // ----- Huấn luyện viên và lớp -----

    public function test_trainer_and_class_reports(): void
    {
        $busy = Trainer::factory()->create();
        $idle = Trainer::factory()->create();
        $members = Member::factory()->count(3)->create();
        foreach ($members as $member) {
            TrainerAssignment::create(['trainer_id' => $busy->id, 'member_id' => $member->id, 'assigned_by' => $this->admin->id, 'started_at' => now()]);
        }
        TrainerAssignment::create(['trainer_id' => $busy->id, 'member_id' => Member::factory()->create()->id, 'assigned_by' => $this->admin->id, 'started_at' => now()->subDay(), 'ended_at' => now()]);

        $subscription = Subscription::factory()->active()->create(['member_id' => $members[0]->id, 'category' => 'pt', 'pt_sessions' => 10]);
        $pt = fn (string $at, ?string $voided = null) => DB::table('pt_session_records')->insert([
            'subscription_id' => $subscription->id, 'member_id' => $members[0]->id, 'trainer_id' => $busy->id, 'performed_at' => $at,
            'idempotency_key' => fake()->unique()->sha256(), 'recorded_by' => $this->admin->id, 'voided_at' => $voided, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $pt('2026-12-03 09:00:00');
        $pt('2026-12-04 09:00:00');
        $pt('2026-12-05 09:00:00', '2026-12-05 10:00:00');
        $pt('2026-11-01 09:00:00');

        $yoga = GymClass::factory()->create(['name' => 'Yoga']);
        $zumba = GymClass::factory()->create(['name' => 'Zumba']);
        $session = fn (GymClass $class, string $at, int $capacity, ClassSessionStatus $status = ClassSessionStatus::Scheduled) => ClassSession::factory()->create([
            'gym_class_id' => $class->id, 'trainer_id' => $busy->id, 'starts_at' => $at, 'ends_at' => Carbon::parse($at)->addHour(), 'capacity' => $capacity, 'status' => $status,
        ]);
        $first = $session($yoga, '2026-12-06 09:00:00', 10);
        $second = $session($yoga, '2026-12-07 09:00:00', 10);
        $cancelled = $session($yoga, '2026-12-08 09:00:00', 10, ClassSessionStatus::Cancelled);
        $session($yoga, '2026-11-01 09:00:00', 10);
        $book = fn (ClassSession $session, BookingStatus $status = BookingStatus::Booked) => ClassBooking::factory()->create(['class_session_id' => $session->id, 'status' => $status]);
        $book($first);
        $book($first);
        $book($second);
        $book($second, BookingStatus::Cancelled);
        $book($cancelled, BookingStatus::Cancelled);

        $query = ['from' => '2026-12-01', 'to' => '2026-12-10'];

        $trainers = collect($this->getJson(route('api.admin.reports.trainers', $query))->assertOk()->json('data.trainers'))->keyBy('id');
        $this->assertCount(2, $trainers);
        $this->assertEquals(
            ['members' => 3, 'pt_sessions' => 2, 'class_sessions' => 2, 'class_booked' => 3, 'fill_rate' => 15],
            collect($trainers[$busy->id])->only(['members', 'pt_sessions', 'class_sessions', 'class_booked', 'fill_rate'])->all(),
        );
        $this->assertSame(['members' => 0, 'pt_sessions' => 0, 'class_sessions' => 0, 'fill_rate' => null], collect($trainers[$idle->id])->only(['members', 'pt_sessions', 'class_sessions', 'fill_rate'])->all());

        $classes = $this->getJson(route('api.admin.reports.classes', $query))->assertOk();
        $rows = collect($classes->json('data.classes'))->keyBy('name');
        $this->assertEquals(
            ['sessions' => 2, 'cancelled_sessions' => 1, 'capacity' => 20, 'booked' => 3, 'cancelled_bookings' => 1, 'fill_rate' => 15],
            collect($rows['Yoga'])->only(['sessions', 'cancelled_sessions', 'capacity', 'booked', 'cancelled_bookings', 'fill_rate'])->all(),
        );
        $this->assertSame(0, $rows['Zumba']['sessions']);
        $this->assertNull($rows['Zumba']['fill_rate']);
        $classes->assertJsonPath('data.totals.booked', 3)->assertJsonPath('data.totals.capacity', 20);
    }

    // ----- Quyền -----

    public function test_only_admin_reads_reports(): void
    {
        foreach (['revenue', 'members', 'attendance', 'trainers', 'classes'] as $report) {
            foreach ([Trainer::factory()->create()->user, Member::factory()->create()->user] as $user) {
                $this->actingAs($user)->getJson(route("api.admin.reports.{$report}"))->assertForbidden();
            }
        }

        $this->app['auth']->forgetGuards();
        $this->getJson(route('api.admin.reports.revenue'))->assertUnauthorized();
    }

    // ----- Dashboard -----

    public function test_dashboard_shows_real_revenue_attendance_and_subscription_numbers(): void
    {
        $this->pay('2026-12-02 09:00:00', 500000);
        $this->pay('2026-12-09 09:00:00', 250000);
        $this->pay('2026-11-12 09:00:00', 400000);
        $this->pay('2026-10-12 09:00:00', 100000);
        $this->pay('2026-12-03 09:00:00', 90000, PaymentStatus::Refunded);
        $this->pay('', 70000, PaymentStatus::Pending);
        Subscription::factory()->active()->create(['end_date' => '2026-12-14']);
        Subscription::factory()->active()->create(['end_date' => '2027-02-01']);
        Subscription::factory()->active()->create(['status' => SubscriptionStatus::Suspended]);
        Attendance::factory()->create(['checked_in_at' => '2026-12-10 06:00:00', 'checked_out_at' => '2026-12-10 07:00:00']);
        Attendance::factory()->create(['checked_in_at' => '2026-12-10 08:00:00']);
        Attendance::factory()->create(['checked_in_at' => '2026-12-09 08:00:00']);
        ClassSession::factory()->create(['starts_at' => '2026-12-10 17:00:00', 'ends_at' => '2026-12-10 18:00:00']);
        ClassSession::factory()->create(['starts_at' => '2026-12-10 18:00:00', 'ends_at' => '2026-12-10 19:00:00', 'status' => ClassSessionStatus::Cancelled]);
        ClassSession::factory()->create(['starts_at' => '2026-12-11 17:00:00', 'ends_at' => '2026-12-11 18:00:00']);

        $data = $this->getJson(route('api.admin.dashboard'))->assertOk()->json('data');

        $this->assertSame('750000.00', $data['revenue']['this_month']);
        $this->assertSame('400000.00', $data['revenue']['last_month']);
        $this->assertCount(6, $data['revenue']['series']);
        $this->assertSame([['bucket' => '2026-10', 'amount' => '100000.00'], ['bucket' => '2026-11', 'amount' => '400000.00'], ['bucket' => '2026-12', 'amount' => '750000.00']], array_slice($data['revenue']['series'], 3));
        $this->assertSame(['today' => 2, 'inside' => 1], $data['attendance']);
        $this->assertSame(['days' => 7, 'count' => 1], $data['subscriptions']['expiring']);
        $this->assertSame(1, $data['subscriptions']['pending_payments']);
        $this->assertSame(1, $data['classes']['sessions_today']);
    }
}
