<?php

namespace Tests\Feature;

use App\Enums\AccountStatus;
use App\Enums\SubscriptionStatus;
use App\Models\Attendance;
use App\Models\GymClass;
use App\Models\Member;
use App\Models\Subscription;
use App\Models\Trainer;
use App\Models\TrainerAssignment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** Hôm nay là 10/12/2026: thời gian chờ gia hạn 30 ngày, không đến 14 ngày, sắp hết hạn 7 ngày. */
class RetentionReportTest extends TestCase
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

    private function subscribe(Member $member, string $start, string $end, string $category = 'gym', SubscriptionStatus $status = SubscriptionStatus::Active, array $extra = []): Subscription
    {
        return Subscription::factory()->create([
            'member_id' => $member->id,
            'category' => $category,
            'pt_sessions' => in_array($category, ['pt', 'combo'], true) ? 5 : null,
            'start_date' => $start,
            'end_date' => $end,
            'status' => $status,
            ...$extra,
        ]);
    }

    private function visit(Member $member, string $at): void
    {
        Attendance::factory()->create(['member_id' => $member->id, 'checked_in_at' => $at, 'checked_out_at' => $at, 'recorded_by' => $this->admin->id]);
    }

    // ----- Tỷ lệ gia hạn -----

    public function test_renewal_rate_follows_the_package_groups_and_the_waiting_period(): void
    {
        $yoga = GymClass::factory()->create()->id;
        $boxing = GymClass::factory()->create()->id;
        $ended = function (string $category = 'gym', string $end = '2026-10-31', array $extra = []) {
            $member = Member::factory()->create();
            $this->subscribe($member, '2026-10-01', $end, $category, extra: $extra);

            return $member;
        };
        $next = fn (Member $member, string $start, string $category = 'gym', SubscriptionStatus $status = SubscriptionStatus::Active, array $extra = []) => $this->subscribe($member, $start, '2027-01-31', $category, $status, $extra);

        $next($ended(), '2026-11-01');
        $next($ended(), '2026-11-30'); // đúng ngày thứ 30
        $next($ended(), '2026-12-01'); // quá thời gian chờ
        $next($ended('combo'), '2026-11-01'); // Combo và Gym cùng nhóm
        $next($ended('class', extra: ['gym_class_id' => $yoga]), '2026-11-01', 'class', extra: ['gym_class_id' => $boxing]);
        $next($ended(), '2026-11-01', status: SubscriptionStatus::Pending); // chưa trả tiền
        // Không tính đến hạn: đã hủy, gói PT.
        $this->subscribe(Member::factory()->create(), '2026-10-01', '2026-10-31', status: SubscriptionStatus::Cancelled);
        $ended('pt');
        // Hết hạn chưa đủ 30 ngày.
        $ended(end: '2026-11-10');

        $data = $this->getJson(route('api.admin.reports.retention', ['from' => '2026-10-01', 'to' => '2026-11-30']))
            ->assertOk()->json('data');

        $this->assertSame(['due' => 6, 'renewed' => 3, 'pending' => 1], array_intersect_key($data, array_flip(['due', 'renewed', 'pending'])));
        $this->assertEquals(50, $data['rate']);
        $this->assertSame(['2026-10', '2026-11'], array_column($data['series'], 'bucket'));
        $this->assertSame([6, 0], array_column($data['series'], 'due'));
        $this->assertNull($data['series'][1]['rate']);
        $this->assertSame([4, 1, 1], array_column($data['by_category'], 'due'));
        $this->assertSame([2, 1, 0], array_column($data['by_category'], 'renewed'));
    }

    public function test_the_default_range_ends_where_the_waiting_period_has_closed(): void
    {
        $this->getJson(route('api.admin.reports.retention'))->assertOk()
            ->assertJsonPath('range', ['from' => '2026-08-12', 'to' => '2026-11-09'])
            ->assertJsonPath('data.due', 0)
            ->assertJsonPath('data.rate', null);

        $this->getJson(route('api.admin.reports.retention', ['from' => '2026-12-01']))->assertOk()
            ->assertJsonPath('range', ['from' => '2026-12-01', 'to' => '2026-12-10']);
    }

    // ----- Nguy cơ nghỉ tập -----

    /** @return list<int> */
    private function atRisk(string $reason): array
    {
        $ids = $this->getJson(route('api.admin.reports.retention.at-risk', ['reason' => $reason]))->assertOk()->json('data.*.id');
        sort($ids);

        return $ids;
    }

    private function training(string $start, string $end, ?string $lastVisit = null): Member
    {
        $member = Member::factory()->create();
        $this->subscribe($member, $start, $end);

        if ($lastVisit) {
            $this->visit($member, $lastVisit);
        }

        return $member;
    }

    public function test_members_who_have_not_visited_for_fourteen_days_are_listed(): void
    {
        $gone = $this->training('2026-11-01', '2027-01-31', '2026-11-26 21:00:00');
        $this->training('2026-11-01', '2027-01-31', '2026-11-27 06:00:00');
        $never = $this->training('2026-11-26', '2027-01-31');
        $this->training('2026-11-27', '2027-01-31');
        // Gói PT hết buổi thì không còn được vào tập.
        $used = Member::factory()->create();
        $package = $this->subscribe($used, '2026-11-01', '2027-01-31', 'pt', extra: ['pt_sessions' => 1]);
        $used->ptRecords()->create(['subscription_id' => $package->id, 'performed_at' => now(), 'idempotency_key' => 'k1', 'recorded_by' => $this->admin->id]);

        $this->assertSame([$gone->id, $never->id], $this->atRisk('inactive'));
    }

    public function test_packages_ending_within_seven_days_without_a_next_one_are_listed(): void
    {
        $expiring = $this->training('2026-11-18', '2026-12-17', '2026-12-09 08:00:00');
        $this->training('2026-11-19', '2026-12-18', '2026-12-09 08:00:00');
        $renewed = $this->training('2026-11-16', '2026-12-15', '2026-12-09 08:00:00');
        $this->subscribe($renewed, '2026-12-16', '2027-01-14');

        $this->assertSame([$expiring->id], $this->atRisk('expiring'));
    }

    public function test_recently_lapsed_members_are_listed_but_not_suspended_or_locked_ones(): void
    {
        $limit = $this->training('2026-10-12', '2026-11-10');
        $yesterday = $this->training('2026-11-10', '2026-12-09');
        $this->training('2026-10-11', '2026-11-09');

        $suspended = $this->training('2026-11-01', '2026-12-09');
        $this->subscribe($suspended, '2026-11-01', '2027-01-31', status: SubscriptionStatus::Suspended);
        $locked = $this->training('2026-11-01', '2026-12-09');
        $locked->user->forceFill(['status' => AccountStatus::Inactive])->save();

        $this->assertSame([$limit->id, $yesterday->id], $this->atRisk('lapsed'));
    }

    public function test_the_list_shows_contact_details_trainer_and_every_reason(): void
    {
        $member = $this->training('2026-11-01', '2026-12-12', '2026-11-20 07:00:00');
        $trainer = Trainer::factory()->create();
        TrainerAssignment::create(['trainer_id' => $trainer->id, 'member_id' => $member->id, 'assigned_by' => $this->admin->id, 'started_at' => now()]);

        $this->getJson(route('api.admin.reports.retention.at-risk'))->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.name', $member->user->name)
            ->assertJsonPath('data.0.trainer', $trainer->user->name)
            ->assertJsonPath('data.0.end_date', '2026-12-12')
            ->assertJsonPath('data.0.last_visit', '2026-11-20T07:00:00+07:00')
            ->assertJsonPath('data.0.reasons.*.value', ['inactive', 'expiring'])
            ->assertJsonPath('thresholds.inactive_days', 14);
    }

    public function test_only_admins_can_see_the_report_and_the_reason_is_validated(): void
    {
        $this->getJson(route('api.admin.reports.retention.at-risk', ['reason' => 'khong-co']))->assertUnprocessable();

        foreach ([Trainer::factory()->create()->user, Member::factory()->create()->user] as $user) {
            $this->actingAs($user)->getJson(route('api.admin.reports.retention'))->assertForbidden();
            $this->actingAs($user)->getJson(route('api.admin.reports.retention.at-risk'))->assertForbidden();
        }
    }
}
