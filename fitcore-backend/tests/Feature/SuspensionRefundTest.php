<?php

namespace Tests\Feature;

use App\Enums\PaymentStatus;
use App\Enums\SubscriptionStatus;
use App\Models\Member;
use App\Models\MembershipPlan;
use App\Models\Payment;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class SuspensionRefundTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Member $member;

    private MembershipPlan $plan;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-08 10:00:00');
        $this->admin = User::factory()->admin()->create();
        $this->member = Member::factory()->create();
        $this->plan = MembershipPlan::factory()->create(['duration_days' => 30, 'price' => 500000]);
        $this->actingAs($this->admin);
    }

    private function register(): TestResponse
    {
        return $this->postJson(route('api.admin.members.subscriptions.store', $this->member), ['membership_plan_id' => $this->plan->id]);
    }

    private function record(int $subscription): int
    {
        return $this->postJson(route('api.admin.subscriptions.payments.store', $subscription), [
            'method' => 'cash', 'idempotency_key' => 'key-for-subscription-'.$subscription,
        ])->assertCreated()->json('data.id');
    }

    private function buy(): Subscription
    {
        $id = $this->register()->assertCreated()->json('data.id');
        $this->postJson(route('api.admin.payments.confirm', $this->record($id)))->assertOk();

        return Subscription::findOrFail($id);
    }

    private function suspend(Subscription $subscription): TestResponse
    {
        return $this->postJson(route('api.admin.subscriptions.suspend', $subscription), ['reason' => 'Đi công tác']);
    }

    private function resume(Subscription $subscription): TestResponse
    {
        return $this->postJson(route('api.admin.subscriptions.resume', $subscription));
    }

    private function refund(Payment $payment, string $reason = 'Hội viên yêu cầu'): TestResponse
    {
        return $this->postJson(route('api.admin.payments.refund', $payment), ['reason' => $reason]);
    }

    private function assertPeriod(Subscription $subscription, string $start, string $end): void
    {
        $subscription->refresh();
        $this->assertSame([$start, $end], [$subscription->start_date->toDateString(), $subscription->end_date->toDateString()]);
    }

    public function test_suspending_stops_the_current_and_the_queued_packages(): void
    {
        $current = $this->buy();
        $queued = $this->buy();

        $this->suspend($current)->assertOk()
            ->assertJsonPath('data.state.value', 'suspended')
            ->assertJsonPath('data.suspension.since', '2026-12-08');

        $this->assertSame(SubscriptionStatus::Suspended, $queued->refresh()->status);
        $this->assertDatabaseCount('subscription_events', 2);

        // Ngày gói nối tiếp lẽ ra bắt đầu cũng không có hiệu lực.
        $this->travelTo('2027-01-10 10:00:00');
        $this->assertFalse(Subscription::query()->activeOn()->exists());
        $this->getJson(route('api.admin.members.subscriptions.index', $this->member))
            ->assertJsonPath('summary.active', [])
            ->assertJsonPath('summary.suspended.id', $current->id);
    }

    public function test_resuming_gives_back_the_days_and_shifts_queued_packages(): void
    {
        $current = $this->buy();
        $queued = $this->buy();
        $this->travelTo('2026-12-18 10:00:00');
        $this->suspend($current)->assertOk();

        $this->travelTo('2026-12-28 10:00:00');
        $this->resume($current)->assertOk()->assertJsonPath('data.state.value', 'current');

        $this->assertPeriod($current, '2026-12-08', '2027-01-16');
        $this->assertPeriod($queued, '2027-01-17', '2027-02-15');
        $this->assertSame(SubscriptionStatus::Active, $queued->refresh()->status);
    }

    public function test_a_long_suspension_does_not_expire_the_package(): void
    {
        $current = $this->buy();
        $this->suspend($current);

        $this->travelTo('2027-03-01 10:00:00');
        $this->resume($current)->assertOk();

        // Còn nguyên 30 ngày kể từ ngày mở lại.
        $this->assertPeriod($current, '2026-12-08', '2027-03-30');
    }

    public function test_resuming_the_same_day_changes_no_dates(): void
    {
        $current = $this->buy();
        $this->suspend($current);
        $this->resume($current)->assertOk();
        $this->suspend($current)->assertOk();
        $this->resume($current)->assertOk();

        $this->assertPeriod($current, '2026-12-08', '2027-01-06');
    }

    public function test_only_the_current_package_can_be_suspended_and_only_suspended_ones_resumed(): void
    {
        $current = $this->buy();
        $queued = $this->buy();

        $this->suspend($queued)->assertJsonValidationErrors('reason');
        $this->resume($current)->assertJsonValidationErrors('subscription');
        $this->postJson(route('api.admin.subscriptions.suspend', $current), [])->assertJsonValidationErrors('reason');

        $this->travelTo('2027-03-01 10:00:00');
        $this->suspend($current)->assertJsonValidationErrors('reason');
        $this->assertDatabaseCount('subscription_events', 0);
    }

    public function test_nothing_new_is_registered_or_activated_while_suspended(): void
    {
        $current = $this->buy();
        $pending = $this->register()->json('data.id');
        $payment = $this->record($pending);
        $this->suspend($current);

        $this->postJson(route('api.admin.payments.confirm', $payment))->assertJsonValidationErrors('payment');
        $this->postJson(route('api.admin.subscriptions.cancel', $pending), ['reason' => 'Bỏ'])->assertOk();
        $this->register()->assertJsonValidationErrors('membership_plan_id');
    }

    public function test_a_suspended_package_can_be_cancelled_and_the_rest_resumed(): void
    {
        $current = $this->buy();
        $queued = $this->buy();
        $this->suspend($current);
        $this->postJson(route('api.admin.subscriptions.cancel', $current), ['reason' => 'Nghỉ hẳn gói này'])->assertOk();

        $this->travelTo('2026-12-13 10:00:00');
        $this->resume($queued)->assertOk();

        $this->assertPeriod($queued, '2027-01-12', '2027-02-10');
        $this->assertSame(SubscriptionStatus::Cancelled, $current->refresh()->status);
    }

    private function cancel(Subscription $subscription): void
    {
        $this->postJson(route('api.admin.subscriptions.cancel', $subscription), ['reason' => 'Đổi gói'])->assertOk();
    }

    public function test_cancelling_the_running_package_pulls_the_queued_one_forward(): void
    {
        $current = $this->buy();
        $queued = $this->buy();
        $this->travelTo('2026-12-18 10:00:00');

        $this->cancel($current);

        // Gói đang chạy trả lại từ hôm nay (18/12 đến 06/01 = 20 ngày): gói nối tiếp bắt đầu ngay hôm nay.
        $this->assertPeriod($queued, '2026-12-18', '2027-01-16');
        $this->assertSame(SubscriptionStatus::Active, $queued->refresh()->status);
    }

    public function test_a_package_bought_after_cancelling_starts_right_away(): void
    {
        $old = $this->buy();
        $this->travelTo('2026-12-12 10:00:00');
        $this->cancel($old);

        $new = $this->buy();

        $this->assertPeriod($new, '2026-12-12', '2027-01-10');
    }

    public function test_a_package_bought_after_cancelling_the_whole_queue_still_starts_right_away(): void
    {
        [$first, $second, $third] = [$this->buy(), $this->buy(), $this->buy()];
        $this->cancel($first);
        $this->cancel($second);
        $this->cancel($third);

        $new = $this->buy();

        $this->assertPeriod($new, '2026-12-08', '2027-01-06');
    }

    public function test_cancelling_a_queued_package_closes_only_its_own_gap(): void
    {
        $current = $this->buy();
        $middle = $this->buy();
        $last = $this->buy();

        $this->cancel($middle);

        $this->assertPeriod($current, '2026-12-08', '2027-01-06');
        $this->assertPeriod($last, '2027-01-07', '2027-02-05');
        $this->assertPeriod($middle, '2027-01-07', '2027-02-05');
    }

    public function test_cancelling_the_last_package_leaves_the_others_untouched(): void
    {
        $current = $this->buy();
        $queued = $this->buy();

        $this->cancel($queued);

        $this->assertPeriod($current, '2026-12-08', '2027-01-06');
    }

    public function test_refunding_cancels_the_package_and_records_who_and_why(): void
    {
        $subscription = $this->buy();
        $payment = Payment::firstOrFail();

        $this->refund($payment)->assertOk()
            ->assertJsonPath('data.status.value', 'refunded')
            ->assertJsonPath('data.closure.reason', 'Hội viên yêu cầu')
            ->assertJsonPath('data.closure.by', $this->admin->name)
            ->assertJsonPath('data.can_refund', false);

        $this->assertSame(SubscriptionStatus::Cancelled, $subscription->refresh()->status);
        $this->assertNotNull($payment->refresh()->paid_at);
        $this->assertDatabaseHas('subscription_events', ['subscription_id' => $subscription->id, 'reason' => "Hoàn tiền {$payment->code}: Hội viên yêu cầu"]);
        $this->assertDatabaseHas('activity_logs', ['action' => 'payment.refunded', 'subject_id' => $payment->id, 'user_id' => $this->admin->id]);

        $this->refund($payment)->assertJsonValidationErrors('reason');
        $this->assertDatabaseCount('subscription_events', 1);
    }

    public function test_money_of_an_already_cancelled_package_can_still_be_refunded(): void
    {
        $subscription = $this->buy();
        $this->postJson(route('api.admin.subscriptions.cancel', $subscription), ['reason' => 'Hủy trước']);

        $this->refund(Payment::firstOrFail())->assertOk();
        $this->assertDatabaseCount('subscription_events', 1);
    }

    public function test_refund_is_refused_for_unpaid_or_used_up_packages_and_bad_input(): void
    {
        $this->buy();
        $paid = Payment::firstOrFail();
        $pending = Payment::findOrFail($this->record($this->register()->json('data.id')));

        $this->refund($pending)->assertJsonValidationErrors('reason');
        $this->refund($paid, '')->assertJsonValidationErrors('reason');
        $this->refund($paid, str_repeat('a', 201))->assertJsonValidationErrors('reason');

        $this->travelTo('2027-03-01 10:00:00');
        $this->refund($paid)->assertJsonValidationErrors('reason');
        $this->assertSame(PaymentStatus::Paid, $paid->refresh()->status);
    }

    public function test_closing_a_payment_records_who_did_it(): void
    {
        $payment = $this->record($this->register()->json('data.id'));

        $this->postJson(route('api.admin.payments.close', $payment), ['status' => 'failed', 'note' => 'Sai số tiền'])
            ->assertOk()->assertJsonPath('data.closure.by', $this->admin->name);

        $this->assertDatabaseHas('activity_logs', ['action' => 'payment.failed', 'subject_id' => $payment, 'user_id' => $this->admin->id]);
    }

    public function test_member_does_not_see_internal_reasons(): void
    {
        $current = $this->buy();
        $this->buy();
        $this->refund(Payment::query()->latest('id')->firstOrFail());
        $this->suspend($current);
        $this->actingAs($this->member->user);

        $this->getJson(route('api.my.subscriptions'))->assertOk()
            ->assertJsonPath('summary.suspended.suspension.since', '2026-12-08')
            ->assertJsonMissingPath('summary.suspended.suspension.reason')
            ->assertJsonMissingPath('summary.suspended.can_suspend');
        $this->getJson(route('api.my.payments'))->assertOk()
            ->assertJsonPath('data.0.status.value', 'refunded')
            ->assertJsonMissingPath('data.0.closure.reason')
            ->assertJsonMissingPath('data.0.closure.by')
            ->assertJsonMissingPath('data.0.can_refund');
    }
}
