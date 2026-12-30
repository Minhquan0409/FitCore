<?php

namespace Tests\Feature;

use App\Enums\PlanCategory;
use App\Enums\SubscriptionStatus;
use App\Models\GymClass;
use App\Models\Member;
use App\Models\MembershipPlan;
use App\Models\PtSessionRecord;
use App\Models\Subscription;
use App\Models\Trainer;
use App\Models\TrainerAssignment;
use App\Models\User;
use Database\Seeders\PlanCatalogSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** Gói Gym, PT, Combo, lớp bộ môn và việc trừ buổi PT. */
class PackageTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Member $member;

    private int $keys = 0;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::parse('2026-12-10 15:00:00'));
        $this->seed(PlanCatalogSeeder::class);

        $this->admin = User::factory()->admin()->create();
        $this->member = Member::factory()->create();
        $this->actingAs($this->admin);
    }

    private function plan(string $code): MembershipPlan
    {
        return MembershipPlan::where('code', $code)->firstOrFail();
    }

    /** Đăng ký, thu tiền mặt và xác nhận qua API thật. */
    private function buy(string $code, ?Member $member = null): Subscription
    {
        $this->actingAs($this->admin);
        $id = $this->postJson(route('api.admin.members.subscriptions.store', $member ?? $this->member), ['membership_plan_id' => $this->plan($code)->id])
            ->assertCreated()->json('data.id');
        $payment = $this->postJson(route('api.admin.subscriptions.payments.store', $id), ['method' => 'cash', 'idempotency_key' => 'buy-key-000000-'.$id])
            ->assertCreated()->json('data.id');
        $this->postJson(route('api.admin.payments.confirm', $payment))->assertOk();

        return Subscription::findOrFail($id);
    }

    private function period(Subscription $subscription): array
    {
        return [$subscription->start_date->toDateString(), $subscription->end_date->toDateString()];
    }

    private function record(?Member $member = null, ?string $key = null, string $route = 'api.admin.members.pt-sessions.store'): TestResponse
    {
        return $this->postJson(route($route, $member ?? $this->member), [
            'idempotency_key' => $key ?? 'pt-session-key-'.str_pad((string) ++$this->keys, 4, '0', STR_PAD_LEFT),
        ]);
    }

    private function assignedTrainer(?Member $member = null): User
    {
        $trainer = Trainer::factory()->create();
        TrainerAssignment::create([
            'trainer_id' => $trainer->id,
            'member_id' => ($member ?? $this->member)->id,
            'assigned_by' => $this->admin->id,
            'started_at' => now(),
        ]);

        return $trainer->user;
    }

    private function checkIn(): TestResponse
    {
        return $this->actingAs($this->admin)->postJson(route('api.admin.members.attendances.store', $this->member));
    }

    public function test_the_catalog_has_every_package_and_keeps_edited_prices(): void
    {
        $this->plan('GYM01')->update(['price' => 650000]);
        $this->seed(PlanCatalogSeeder::class);

        $this->assertDatabaseCount('membership_plans', 15);
        $this->assertSame('650000.00', $this->plan('GYM01')->price);
        $this->assertSame([15, 45, 'combo'], [$this->plan('COMBO01')->pt_sessions, $this->plan('COMBO01')->duration_days, $this->plan('COMBO01')->category->value]);
        $this->assertSame('Zumba', $this->plan('ZUMBA01')->gymClass->name);

        $this->getJson(route('api.admin.plans.options'))
            ->assertJsonPath('data.0.code', 'GYM01')
            ->assertJsonPath('data.4.code', 'PT15')
            ->assertJsonPath('data.4.pt_sessions', 15);
        $this->getJson(route('api.admin.plans.index', ['category' => 'class']))->assertJsonPath('meta.total', 3);
        $this->getJson(route('api.admin.plans.index', ['search' => 'COMBO']))->assertJsonPath('meta.total', 4);
        $this->getJson(route('api.admin.gym-classes.options'))->assertJsonCount(3, 'data');
    }

    public function test_each_category_only_accepts_its_own_fields(): void
    {
        $class = GymClass::firstOrFail();
        $post = fn (array $data) => $this->postJson(route('api.admin.plans.store'), [
            'name' => 'Gói thử', 'duration_days' => 30, 'price' => 100000, ...$data,
        ]);

        $post([])->assertJsonValidationErrors('category');
        $post(['category' => 'pt'])->assertJsonValidationErrors('pt_sessions');
        $post(['category' => 'combo', 'pt_sessions' => 0])->assertJsonValidationErrors('pt_sessions');
        $post(['category' => 'gym', 'pt_sessions' => 5])->assertJsonValidationErrors('pt_sessions');
        $post(['category' => 'class'])->assertJsonValidationErrors('gym_class_id');
        $post(['category' => 'pt', 'pt_sessions' => 5, 'gym_class_id' => $class->id])->assertJsonValidationErrors('gym_class_id');
        $post(['category' => 'gym', 'code' => 'GYM01'])->assertJsonValidationErrors('code');
        $post(['category' => 'gym', 'code' => 'a b'])->assertJsonValidationErrors('code');

        $id = $post(['category' => 'pt', 'pt_sessions' => 8])->assertCreated()->json('data.id');

        // Đổi sang Gym thì số buổi cũ bị xóa.
        $this->putJson(route('api.admin.plans.update', $id), ['name' => 'Gói thử', 'category' => 'gym', 'duration_days' => 30, 'price' => 100000])
            ->assertOk()->assertJsonPath('data.pt_sessions', null);
    }

    public function test_the_database_rejects_a_pt_plan_without_sessions(): void
    {
        $this->expectException(QueryException::class);

        MembershipPlan::factory()->create(['category' => PlanCategory::Pt]);
    }

    public function test_pt_and_class_packages_run_beside_the_gym_while_the_same_group_chains(): void
    {
        $gym = $this->buy('GYM01');
        $pt = $this->buy('PT15');
        $yoga = $this->buy('YOGA01');
        $zumba = $this->buy('ZUMBA01');
        $morePt = $this->buy('PT30');

        $this->assertSame(['2026-12-10', '2027-01-08'], $this->period($gym));
        $this->assertSame(['2026-12-10', '2027-01-23'], $this->period($pt));
        $this->assertSame('2026-12-10', $yoga->start_date->toDateString());
        $this->assertSame('2026-12-10', $zumba->start_date->toDateString());
        $this->assertSame('2026-12-10', $morePt->start_date->toDateString());

        // Combo nối sau Gym; Yoga nối sau Yoga.
        $combo = $this->buy('COMBO01');
        $nextYoga = $this->buy('YOGA01');
        $this->assertSame('2027-01-09', $combo->start_date->toDateString());
        $this->assertSame('2027-01-09', $nextYoga->start_date->toDateString());

        $this->assertSame('new', $pt->type->value);
        $this->assertSame('renewal', $morePt->type->value);
        $this->assertSame('new', $zumba->type->value);
        $this->assertSame('renewal', $combo->type->value);

        $this->getJson(route('api.admin.members.subscriptions.index', $this->member))->assertJsonCount(5, 'summary.active');
    }

    public function test_a_new_pt_package_starts_now_and_extends_the_remaining_sessions(): void
    {
        $first = $this->buy('PT15');
        $second = $this->buy('PT30');
        $third = $this->buy('PT15');

        $this->assertSame(['2026-12-10', '2027-01-23'], $this->period($first));
        $this->assertSame(['2026-12-10', '2027-04-23'], $this->period($second));
        $this->assertSame(['2026-12-10', '2027-06-07'], $this->period($third));
        $this->record()->assertCreated()->assertJsonPath('data.plan_name', 'PT 15 buổi');
        $this->assertSame(1, $first->ptUsed());
    }

    public function test_a_used_up_package_does_not_extend_the_next_one(): void
    {
        $this->buy('PT15');

        foreach (range(1, 15) as $i) {
            $this->record()->assertCreated();
        }

        $this->assertSame(['2026-12-10', '2027-01-23'], $this->period($this->buy('PT15')));
    }

    public function test_sessions_left_in_a_running_combo_extend_pt_but_a_waiting_combo_does_not(): void
    {
        $this->buy('COMBO02');
        $this->buy('COMBO01');

        // COMBO02 đang chạy đến 09/03; COMBO01 xếp sau chưa bắt đầu nên không tính.
        $this->assertSame(['2026-12-10', '2027-04-23'], $this->period($this->buy('PT15')));
    }

    public function test_cancelling_a_package_withdraws_the_days_it_gave_to_later_pt_packages(): void
    {
        $first = $this->buy('PT15');
        $second = $this->buy('PT30');
        $third = $this->buy('PT15');

        // Đã qua 10 ngày: gói đầu còn 35 ngày chưa dùng.
        $this->travelTo(Carbon::parse('2026-12-20 09:00:00'));
        $this->cancelPackage($first);

        $this->assertSame(['2026-12-10', '2027-03-19'], $this->period($second->refresh()));
        $this->assertSame(['2026-12-10', '2027-05-03'], $this->period($third->refresh()));
    }

    public function test_cancelling_a_suspended_package_counts_unused_days_from_the_suspension(): void
    {
        $first = $this->buy('PT15');
        $second = $this->buy('PT30');
        $this->postJson(route('api.admin.subscriptions.suspend', $first), ['reason' => 'Bận'])->assertOk();

        $this->travelTo(Carbon::parse('2026-12-30 09:00:00'));
        $this->cancelPackage($first);

        $this->assertSame('2027-03-09', $second->refresh()->end_date->toDateString());
    }

    public function test_the_receipt_names_the_package_a_pt_term_was_extended_from(): void
    {
        $first = $this->buy('PT15');
        $second = $this->buy('PT15');
        $receipt = fn (Subscription $subscription) => $this->getJson(route('api.payments.receipt', $subscription->payments()->sole()))->assertOk();

        $receipt($first)->assertJsonPath('data.extended_from', null);
        $receipt($second)->assertJsonPath('data.extended_from', ['plan_name' => 'PT 15 buổi', 'end_date' => '2027-01-23']);

        // Gói mua sau khi các gói cũ đã hết hạn thì không cộng nối, dù chỉ cách một ngày.
        $this->travelTo(Carbon::parse('2027-03-10 09:00:00'));
        $receipt($this->buy('PT15'))->assertJsonPath('data.extended_from', null);
    }

    public function test_the_shop_tells_when_a_combo_would_start(): void
    {
        $this->actingAs($this->member->user)->getJson(route('api.my.plans'))->assertOk()->assertJsonPath('combo_starts_on', null);

        $this->buy('GYM01');

        $this->actingAs($this->member->user)->getJson(route('api.my.plans'))->assertJsonPath('combo_starts_on', '2027-01-09');
    }

    private function cancelPackage(Subscription $subscription): void
    {
        $this->actingAs($this->admin)
            ->postJson(route('api.admin.subscriptions.cancel', $subscription), ['reason' => 'Đổi ý'])
            ->assertOk();
    }

    public function test_editing_a_plan_does_not_change_sessions_already_bought(): void
    {
        $pt = $this->buy('PT15');
        $this->plan('PT15')->update(['pt_sessions' => 50]);

        $this->assertSame(15, $pt->refresh()->pt_sessions);
    }

    public function test_sessions_are_taken_from_the_package_that_expires_first_and_never_overdrawn(): void
    {
        $this->record()->assertJsonValidationErrors(['member' => 'không còn buổi PT']);

        $later = $this->buy('PT30');
        $sooner = $this->buy('PT15');
        // Gói mua trước khi có quy tắc cộng nối: gói mua sau lại hết hạn sớm hơn.
        $sooner->forceFill(['end_date' => '2027-01-23'])->save();

        foreach (range(1, 15) as $i) {
            $this->record()->assertCreated()->assertJsonPath('data.plan_name', 'PT 15 buổi');
        }

        $this->record()->assertCreated()->assertJsonPath('data.plan_name', 'PT 30 buổi');
        $this->assertSame([15, 1], [$sooner->ptUsed(), $later->ptUsed()]);

        $this->getJson(route('api.admin.members.pt-sessions.index', $this->member))
            ->assertOk()
            ->assertJsonPath('balance.remaining', 29)
            ->assertJsonPath('balance.packages.0.remaining', 0)
            ->assertJsonPath('meta.total', 16);

        foreach (range(1, 29) as $i) {
            $this->record()->assertCreated();
        }

        $this->record()->assertJsonValidationErrors('member');
        $this->assertDatabaseCount('pt_session_records', 45);
    }

    public function test_repeating_a_request_takes_one_session(): void
    {
        $this->buy('PT15');
        $first = $this->record(key: 'same-pt-request-0001')->assertCreated()->json('data.id');

        $this->record(key: 'same-pt-request-0001')->assertOk()->assertJsonPath('data.id', $first);

        $other = Member::factory()->create();
        $this->record($other, 'same-pt-request-0001')->assertJsonValidationErrors('member');
        $this->assertDatabaseCount('pt_session_records', 1);
    }

    public function test_expired_unpaid_suspended_and_cancelled_packages_give_no_sessions(): void
    {
        $this->postJson(route('api.admin.members.subscriptions.store', $this->member), ['membership_plan_id' => $this->plan('PT15')->id])->assertCreated();
        $this->record()->assertJsonValidationErrors('member');

        $pending = Subscription::sole();
        $pending->forceFill(['status' => SubscriptionStatus::Active, 'start_date' => '2026-10-01', 'end_date' => '2026-12-09'])->save();
        $this->record()->assertJsonValidationErrors('member');

        foreach ([SubscriptionStatus::Suspended, SubscriptionStatus::Cancelled] as $status) {
            $pending->forceFill(['status' => $status, 'end_date' => '2027-01-01'])->save();
            $this->record()->assertJsonValidationErrors('member');
        }
    }

    public function test_only_the_admin_restores_a_session_and_the_trail_is_kept(): void
    {
        $pt = $this->buy('PT15');
        $trainer = $this->assignedTrainer();
        $id = $this->record()->json('data.id');

        $this->actingAs($trainer)->postJson(route('api.admin.pt-sessions.void', $id), ['reason' => 'Nhầm'])->assertForbidden();

        $this->actingAs($this->admin);
        $this->postJson(route('api.admin.pt-sessions.void', $id))->assertJsonValidationErrors('reason');
        $this->postJson(route('api.admin.pt-sessions.void', $id), ['reason' => 'Ghi nhầm'])
            ->assertOk()
            ->assertJsonPath('data.voided.reason', 'Ghi nhầm')
            ->assertJsonPath('data.voided.by', $this->admin->name)
            ->assertJsonPath('data.can_void', false);
        $this->postJson(route('api.admin.pt-sessions.void', $id), ['reason' => 'Lần nữa'])->assertJsonValidationErrors('reason');

        $this->assertSame(0, $pt->ptUsed());
        $this->assertDatabaseCount('pt_session_records', 1);
    }

    public function test_a_trainer_records_only_for_assigned_members(): void
    {
        $this->buy('PT15');
        $trainer = $this->assignedTrainer();
        $stranger = Member::factory()->create();
        $this->buy('PT15', $stranger);

        $this->actingAs($trainer);
        $this->getJson(route('api.trainer.members.index'))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $this->member->id)
            ->assertJsonPath('data.0.pt_remaining', 15);
        $this->record(route: 'api.trainer.members.pt-sessions.store')
            ->assertCreated()
            ->assertJsonPath('data.trainer_name', $trainer->name)
            ->assertJsonMissingPath('data.can_void');
        $this->getJson(route('api.trainer.members.pt-sessions.index', $this->member))->assertJsonPath('balance.remaining', 14);

        $this->record($stranger, route: 'api.trainer.members.pt-sessions.store')->assertForbidden();
        $this->getJson(route('api.trainer.members.pt-sessions.index', $stranger))->assertForbidden();
        $this->record(route: 'api.admin.members.pt-sessions.store')->assertForbidden();

        TrainerAssignment::query()->update(['ended_at' => now()]);
        $this->record(route: 'api.trainer.members.pt-sessions.store')->assertForbidden();
        $this->assertDatabaseCount('pt_session_records', 1);
    }

    public function test_a_member_sees_their_sessions_without_internal_details(): void
    {
        $this->buy('PT15');
        $this->postJson(route('api.admin.members.pt-sessions.store', $this->member), ['idempotency_key' => 'noted-session-key-1', 'note' => 'Nội bộ'])->assertCreated();

        $this->actingAs($this->member->user)->getJson(route('api.my.pt-sessions'))
            ->assertOk()
            ->assertJsonPath('balance.remaining', 14)
            ->assertJsonMissingPath('data.0.note')
            ->assertJsonMissingPath('data.0.recorded_by');
        $this->record()->assertForbidden();
        $this->getJson(route('api.trainer.members.index'))->assertForbidden();
        $this->assertSame(1, PtSessionRecord::count());
    }

    public function test_a_pt_only_package_allows_entry_while_sessions_remain(): void
    {
        $this->buy('PT15');
        $attendanceId = $this->checkIn()->assertCreated()->json('data.id');
        $this->postJson(route('api.admin.attendances.check-out', $attendanceId))->assertOk();

        foreach (range(1, 15) as $i) {
            $this->record()->assertCreated();
        }

        $this->checkIn()->assertJsonValidationErrors(['member' => 'hết buổi']);

        // Còn gói Gym thì vẫn vào được dù hết buổi PT.
        $this->buy('GYM01');
        $this->checkIn()->assertCreated();
    }

    public function test_a_used_up_combo_or_a_class_package_still_allows_entry(): void
    {
        $this->buy('YOGA01');
        $this->checkIn()->assertCreated();

        $other = Member::factory()->create();
        $this->buy('COMBO01', $other);

        foreach (range(1, 15) as $i) {
            $this->record($other)->assertCreated();
        }

        $this->postJson(route('api.admin.members.attendances.store', $other))->assertCreated();
    }
}
