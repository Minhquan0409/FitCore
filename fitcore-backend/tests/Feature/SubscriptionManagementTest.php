<?php

namespace Tests\Feature;

use App\Enums\CatalogStatus;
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

class SubscriptionManagementTest extends TestCase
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
        $this->plan = MembershipPlan::factory()->create(['name' => 'Gói 30 ngày', 'duration_days' => 30, 'price' => 500000]);
        $this->actingAs($this->admin);
    }

    private function register(?int $planId = null): TestResponse
    {
        return $this->postJson(route('api.admin.members.subscriptions.store', $this->member), [
            'membership_plan_id' => $planId ?? $this->plan->id,
        ]);
    }

    /** Đăng ký, ghi nhận tiền mặt rồi xác nhận. */
    private function buy(): Subscription
    {
        $id = $this->register()->assertCreated()->json('data.id');
        $payment = $this->postJson(route('api.admin.subscriptions.payments.store', $id), [
            'method' => 'cash', 'idempotency_key' => 'key-for-subscription-'.$id,
        ])->assertCreated()->json('data.id');
        $this->postJson(route('api.admin.payments.confirm', $payment))->assertOk();

        return Subscription::findOrFail($id);
    }

    private function assertPeriod(Subscription $subscription, string $start, string $end): void
    {
        $this->assertSame([$start, $end], [$subscription->start_date->toDateString(), $subscription->end_date->toDateString()]);
    }

    public function test_registration_snapshots_the_plan_and_waits_for_payment(): void
    {
        $this->register()->assertCreated()
            ->assertJsonPath('data.state.value', 'pending')
            ->assertJsonPath('data.type.value', 'new')
            ->assertJsonPath('data.price', '500000.00')
            ->assertJsonPath('data.start_date', null)
            ->assertJsonPath('data.can_pay', true);

        $this->plan->update(['price' => 900000, 'name' => 'Tên mới']);

        $this->assertDatabaseHas('subscriptions', ['member_id' => $this->member->id, 'price' => 500000, 'plan_name' => 'Gói 30 ngày']);
    }

    public function test_first_package_starts_on_the_confirmation_day(): void
    {
        $id = $this->register()->json('data.id');
        $payment = $this->postJson(route('api.admin.subscriptions.payments.store', $id), [
            'method' => 'cash', 'idempotency_key' => 'key-confirm-later-001',
        ])->json('data.id');

        $this->travelTo('2026-12-10 09:00:00');
        $this->postJson(route('api.admin.payments.confirm', $payment))->assertOk();

        $subscription = Subscription::findOrFail($id);
        $this->assertPeriod($subscription, '2026-12-10', '2027-01-08');
        $this->assertTrue($subscription->isActiveOn());
    }

    public function test_renewals_follow_each_other_without_overlap(): void
    {
        $first = $this->buy();
        $second = $this->buy();
        $third = $this->buy();

        $this->assertPeriod($first, '2026-12-08', '2027-01-06');
        $this->assertPeriod($second, '2027-01-07', '2027-02-05');
        $this->assertPeriod($third, '2027-02-06', '2027-03-07');
        $this->assertSame('renewal', $second->type->value);

        $this->getJson(route('api.admin.members.subscriptions.index', $this->member))->assertOk()
            ->assertJsonPath('summary.active.0.id', $first->id)
            ->assertJsonPath('summary.next_type', 'renewal')
            ->assertJsonPath('data.0.state.value', 'upcoming');
    }

    public function test_renewal_on_the_last_day_starts_the_next_day(): void
    {
        $this->buy();

        $this->travelTo('2027-01-06 23:00:00');

        $this->assertPeriod($this->buy(), '2027-01-07', '2027-02-05');
    }

    public function test_renewal_after_expiry_starts_today(): void
    {
        $first = $this->buy();

        $this->travelTo('2027-03-01 08:00:00');
        $second = $this->buy();

        $this->assertPeriod($second, '2027-03-01', '2027-03-30');
        $this->assertSame('renewal', $second->type->value);
        $this->getJson(route('api.admin.members.subscriptions.index', $this->member))
            ->assertJsonPath('data.1.id', $first->id)
            ->assertJsonPath('data.1.state.value', 'expired')
            ->assertJsonPath('data.1.can_cancel', false);
    }

    public function test_only_one_pending_registration_at_a_time(): void
    {
        $this->register()->assertCreated();

        $this->register()->assertUnprocessable()->assertJsonValidationErrors('membership_plan_id');
        $this->assertDatabaseCount('subscriptions', 1);
    }

    public function test_cannot_register_a_stopped_plan_an_unknown_plan_or_an_inactive_member(): void
    {
        $this->register(999999)->assertJsonValidationErrors('membership_plan_id');

        $this->plan->update(['status' => CatalogStatus::Inactive]);
        $this->register()->assertJsonValidationErrors('membership_plan_id');

        $this->plan->update(['status' => CatalogStatus::Active]);
        $this->member->user->forceFill(['status' => 'inactive'])->save();
        $this->register()->assertJsonValidationErrors('membership_plan_id');

        $this->assertDatabaseCount('subscriptions', 0);
    }

    public function test_cancelling_a_pending_registration_also_cancels_its_payment(): void
    {
        $id = $this->register()->json('data.id');
        $this->postJson(route('api.admin.subscriptions.payments.store', $id), ['method' => 'cash', 'idempotency_key' => 'key-to-be-cancelled']);

        $this->postJson(route('api.admin.subscriptions.cancel', $id), ['reason' => 'Đăng ký nhầm'])->assertOk()
            ->assertJsonPath('data.state.value', 'cancelled')
            ->assertJsonPath('data.cancellation.reason', 'Đăng ký nhầm');

        $this->assertSame(PaymentStatus::Cancelled, Payment::firstOrFail()->status);
        $this->assertDatabaseHas('subscription_events', ['subscription_id' => $id, 'action' => 'cancelled', 'performed_by' => $this->admin->id]);
        $this->register()->assertCreated();
    }

    public function test_cancelling_an_active_package_keeps_the_money_record(): void
    {
        $subscription = $this->buy();

        $this->postJson(route('api.admin.subscriptions.cancel', $subscription), ['reason' => 'Hội viên chuyển nơi ở'])->assertOk();

        $this->assertSame(SubscriptionStatus::Cancelled, $subscription->refresh()->status);
        $this->assertFalse($subscription->isActiveOn());
        $this->assertSame(PaymentStatus::Paid, Payment::firstOrFail()->status);
    }

    public function test_cancellation_needs_a_reason_and_a_cancellable_package(): void
    {
        $subscription = $this->buy();
        $url = route('api.admin.subscriptions.cancel', $subscription);

        $this->postJson($url, [])->assertJsonValidationErrors('reason');

        $this->travelTo('2027-01-07 08:00:00');
        $this->postJson($url, ['reason' => 'Đã hết hạn'])->assertJsonValidationErrors('reason');

        $this->travelTo('2026-12-09 08:00:00');
        $this->postJson($url, ['reason' => 'Lần một'])->assertOk();
        $this->postJson($url, ['reason' => 'Lần hai'])->assertJsonValidationErrors('reason');
        $this->assertDatabaseCount('subscription_events', 1);
    }
}
