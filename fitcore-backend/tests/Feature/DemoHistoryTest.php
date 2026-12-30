<?php

namespace Tests\Feature;

use App\Console\Commands\SimulateDemoHistory;
use App\Enums\PaymentStatus;
use App\Enums\PlanCategory;
use App\Enums\RetentionRisk;
use App\Models\Attendance;
use App\Models\GymClass;
use App\Models\Member;
use App\Models\MembershipPlan;
use App\Models\Payment;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Reports\RetentionReport;
use App\Services\SupportChatService;
use Database\Seeders\PlanCatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DemoHistoryTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-28 10:00:00');
        $this->admin = User::factory()->admin()->create();
        $this->seed(PlanCatalogSeeder::class);

        $plan = MembershipPlan::query()->where('code', 'GYM01')->sole();
        $yoga = MembershipPlan::query()->where('code', 'YOGA01')->sole();

        foreach (range(1, 20) as $i) {
            $member = Member::factory()->create(['joined_at' => '2026-01-05']);
            Subscription::factory()->active()->create([
                'member_id' => $member->id, 'membership_plan_id' => $plan->id,
                'start_date' => '2026-12-05', 'end_date' => '2027-01-03',
            ]);
            Subscription::factory()->active()->create([
                'member_id' => $member->id, 'membership_plan_id' => $yoga->id, 'category' => PlanCategory::GymClass,
                'gym_class_id' => GymClass::query()->value('id'), 'start_date' => '2026-12-10', 'end_date' => '2027-01-08',
            ]);
        }
    }

    /** Các gói lịch sử: có giao dịch và không thuộc hội viên demo nguy cơ. */
    private function history()
    {
        return Subscription::query()->whereHas('payments')
            ->whereHas('member', fn ($query) => $query->whereIn('user_id', User::query()
                ->where('email', 'not like', '%'.SimulateDemoHistory::RISK_DOMAIN)->select('id')));
    }

    /** @return array<string, int> */
    private function atRisk(): array
    {
        return collect(RetentionRisk::cases())
            ->mapWithKeys(fn (RetentionRisk $risk) => [$risk->value => app(RetentionReport::class)->atRisk($risk)->total()])
            ->all();
    }

    public function test_history_is_expired_paid_after_joining_and_never_overlaps(): void
    {
        $this->artisan('demo:history')->assertSuccessful();

        $this->assertGreaterThan(100, $this->history()->count());
        // Thêm 10 gói của hội viên demo nguy cơ, mỗi gói cũng có một giao dịch.
        $this->assertSame($this->history()->count() + 10, Payment::query()->where('status', PaymentStatus::Paid)->count());
        $this->assertSame(0, $this->history()->where(fn ($query) => $query
            ->where('end_date', '>=', today()->toDateString())
            ->orWhereNull('expired_notified_at')
            ->orWhere('start_date', '<', '2026-01-05'))->count());

        foreach ($this->history()->union(Subscription::query()->whereDoesntHave('payments'))->orderBy('start_date')->get()->groupBy(fn (Subscription $item) => $item->member_id.'-'.$item->gym_class_id) as $chain) {
            $chain->sliding(2)->each(fn ($pair) => $this->assertTrue($pair->first()->end_date->lt($pair->last()->start_date)));
        }
    }

    public function test_retention_report_gets_a_realistic_rate(): void
    {
        $this->artisan('demo:history')->assertSuccessful();

        $data = $this->actingAs($this->admin)->getJson(route('api.admin.reports.retention'))->assertOk()->json('data');

        $this->assertGreaterThan(0, $data['due']);
        $this->assertGreaterThan(40, $data['rate']);
        $this->assertLessThan(95, $data['rate']);
    }

    public function test_running_twice_adds_nothing_and_remove_keeps_real_packages(): void
    {
        $this->artisan('demo:history')->assertSuccessful();
        $count = Subscription::query()->count();
        $this->artisan('demo:history')->assertSuccessful();
        $this->assertSame($count, Subscription::query()->count());

        $this->artisan('demo:history', ['--remove' => true])->assertSuccessful();

        $this->assertSame(40, Subscription::query()->count());
        $this->assertSame(0, Payment::query()->count());
        $this->assertSame(20, Member::query()->count());
        $this->assertSame(0, Attendance::query()->count());
    }

    public function test_adds_ten_members_at_risk_who_stay_absent(): void
    {
        // 20 hội viên có sẵn chưa từng điểm danh nên đã thuộc diện lâu không đến.
        $before = $this->atRisk();

        $this->artisan('demo:history')->assertSuccessful();

        $after = $this->atRisk();
        $this->assertSame([4, 3, 3], [
            $after['inactive'] - $before['inactive'],
            $after['expiring'] - $before['expiring'],
            $after['lapsed'] - $before['lapsed'],
        ]);

        $risk = Member::query()->whereIn('user_id', User::query()->where('email', 'like', '%'.SimulateDemoHistory::RISK_DOMAIN)->select('id'))->pluck('id');
        $visits = Attendance::query()->whereIn('member_id', $risk)->count();
        $this->artisan('demo:attendance', ['--days' => 14])->assertSuccessful();

        $this->assertSame($visits, Attendance::query()->whereIn('member_id', $risk)->count());
    }

    public function test_remove_also_deletes_chats_with_demo_members(): void
    {
        $this->artisan('demo:history')->assertSuccessful();
        $demo = Member::query()->whereIn('user_id', User::query()->where('email', 'like', '%'.SimulateDemoHistory::RISK_DOMAIN)->select('id'))->firstOrFail();
        app(SupportChatService::class)->send($demo, $this->admin, 'Chào bạn', 'demo-1');

        $this->artisan('demo:history', ['--remove' => true])->assertSuccessful();

        $this->assertDatabaseCount('conversations', 0);
        $this->assertDatabaseCount('conversation_messages', 0);
    }

    public function test_it_refuses_to_run_in_production(): void
    {
        $this->app->detectEnvironment(fn () => 'production');

        $this->artisan('demo:history')->assertFailed();

        $this->assertSame(40, Subscription::query()->count());
        $this->assertSame(20, Member::query()->count());
    }
}
