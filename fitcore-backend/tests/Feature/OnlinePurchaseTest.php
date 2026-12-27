<?php

namespace Tests\Feature;

use App\Enums\PaymentStatus;
use App\Enums\SubscriptionStatus;
use App\Models\ActivityLog;
use App\Models\Member;
use App\Models\MembershipPlan;
use App\Models\Payment;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Payments\GatewayResult;
use App\Services\Payments\PaymentFactory;
use App\Services\Payments\PaymentGateway;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class OnlinePurchaseTest extends TestCase
{
    use RefreshDatabase;

    private const KEY = 'member-pay-key-0001';

    private Member $member;

    private MembershipPlan $plan;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'payments.simulation' => true,
            'payments.bank' => ['name' => 'Ngân hàng thử', 'account_number' => '000111', 'account_holder' => 'FITCORE TEST'],
        ]);
        // Cổng giả lập không được gọi ra ngoài.
        Http::preventStrayRequests();

        $this->member = Member::factory()->create();
        $this->plan = MembershipPlan::factory()->create(['duration_days' => 30, 'price' => 500000]);
        $this->actingAs($this->member->user);
    }

    private function order(): Subscription
    {
        $id = $this->postJson(route('api.my.subscriptions.store'), ['membership_plan_id' => $this->plan->id])
            ->assertCreated()->json('data.id');

        return Subscription::findOrFail($id);
    }

    private function pay(Subscription $subscription, string $method = 'vnpay', string $key = self::KEY, array $extra = []): TestResponse
    {
        return $this->postJson(route('api.my.subscriptions.pay', $subscription), [
            'method' => $method, 'idempotency_key' => $key, ...$extra,
        ]);
    }

    private function transfer(Subscription $subscription): TestResponse
    {
        return $this->postJson(route('api.my.subscriptions.bank-transfer', $subscription), [
            'reference' => 'FT-MEMBER-1', 'idempotency_key' => 'member-transfer-key-01',
        ]);
    }

    public function test_plans_list_only_the_open_methods(): void
    {
        MembershipPlan::factory()->create(['status' => 'inactive']);

        $this->getJson(route('api.my.plans'))->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('methods.online.0.value', 'vnpay')
            ->assertJsonPath('methods.online.1.value', 'momo')
            ->assertJsonPath('methods.bank_transfer.account_number', '000111');

        config(['payments.simulation' => false, 'payments.bank.account_number' => null]);
        $this->getJson(route('api.my.plans'))
            ->assertJsonPath('methods.online', [])
            ->assertJsonPath('methods.bank_transfer', null);
    }

    public static function gateways(): array
    {
        return ['VNPay' => ['vnpay', 'VNPAY-'], 'MoMo' => ['momo', 'MOMO-']];
    }

    #[DataProvider('gateways')]
    public function test_paying_activates_the_order_and_the_admin_sees_the_transaction(string $method, string $prefix): void
    {
        $subscription = $this->order();

        $this->pay($subscription, $method, extra: ['amount' => 1])->assertCreated()
            ->assertJsonPath('data.status.value', 'paid')
            ->assertJsonPath('data.method.value', $method)
            ->assertJsonPath('data.amount', '500000.00');

        $payment = Payment::sole();
        $this->assertSame($prefix.$payment->code, $payment->reference);
        // Không chữ nào hiển thị cho người dùng nói rõ đây là cổng mô phỏng.
        $this->assertDoesNotMatchRegularExpression(
            '/mô phỏng|giả lập|mock/iu',
            implode(' ', [$payment->method->label(), $payment->reference, $payment->note]),
        );
        $this->assertNull($payment->confirmed_by);
        $this->assertTrue($subscription->refresh()->isActiveOn());
        $this->assertSame(1, ActivityLog::where('action', 'payment.confirmed')->count());

        $this->actingAs(User::factory()->admin()->create());
        $this->getJson(route('api.admin.payments.index', ['method' => $method]))
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.status.value', 'paid')
            ->assertJsonPath('data.0.can_confirm', false)
            ->assertJsonPath('data.0.can_refund', true);
    }

    public function test_repeating_the_request_does_not_charge_twice(): void
    {
        $subscription = $this->order();
        $first = $this->pay($subscription)->assertCreated()->json('data.id');

        $this->pay($subscription)->assertOk()->assertJsonPath('data.id', $first);
        $this->pay($subscription, 'momo')->assertJsonValidationErrors('method');
        $this->pay($subscription, 'vnpay', 'member-pay-key-0002')->assertJsonValidationErrors('method');

        $this->assertDatabaseCount('payments', 1);
    }

    public function test_a_failed_charge_is_kept_and_the_order_can_be_paid_again(): void
    {
        $this->app->bind(PaymentFactory::class, fn () => new class extends PaymentFactory
        {
            public function gateway($method): PaymentGateway
            {
                return new class implements PaymentGateway
                {
                    public function charge(Payment $payment): GatewayResult
                    {
                        return new GatewayResult(false, 'DECLINED-'.$payment->code, 'Cổng từ chối');
                    }
                };
            }
        });
        $subscription = $this->order();

        $this->pay($subscription)->assertCreated()->assertJsonPath('data.status.value', 'failed');
        $this->pay($subscription, 'vnpay', 'member-pay-key-0002')->assertCreated();

        $this->assertDatabaseCount('payments', 2);
        $this->assertSame(SubscriptionStatus::Pending, $subscription->refresh()->status);
    }

    public function test_paying_is_refused_when_simulation_is_off_or_the_method_is_not_online(): void
    {
        $subscription = $this->order();

        foreach (['cash', 'bank_transfer', 'simulated', 'paypal'] as $method) {
            $this->pay($subscription, $method)->assertJsonValidationErrors('method');
        }

        config(['payments.simulation' => false]);
        $this->pay($subscription)->assertJsonValidationErrors('method');

        $this->assertDatabaseCount('payments', 0);
    }

    public function test_admin_cannot_record_an_online_payment_by_hand(): void
    {
        $subscription = $this->order();
        $this->actingAs(User::factory()->admin()->create());

        foreach (['vnpay', 'momo'] as $method) {
            $this->postJson(route('api.admin.subscriptions.payments.store', $subscription), [
                'method' => $method, 'idempotency_key' => 'admin-tries-online-01',
            ])->assertJsonValidationErrors('method');
        }

        $this->assertDatabaseCount('payments', 0);
    }

    public function test_member_reports_a_bank_transfer_that_waits_for_the_admin(): void
    {
        $subscription = $this->order();

        $this->postJson(route('api.my.subscriptions.bank-transfer', $subscription), ['idempotency_key' => 'member-transfer-key-01'])
            ->assertJsonValidationErrors('reference');
        $this->transfer($subscription)->assertCreated()->assertJsonPath('data.status.value', 'pending');
        $this->transfer($subscription)->assertOk();

        $this->assertSame(SubscriptionStatus::Pending, $subscription->refresh()->status);
        $this->getJson(route('api.my.subscriptions'))
            ->assertJsonPath('summary.pending.transfer_content', "FITCORE {$this->member->member_code} DK{$subscription->id}");
        // Đã báo chuyển tiền thì không tự hủy đơn và không trả chồng qua cổng.
        $this->postJson(route('api.my.subscriptions.cancel', $subscription))->assertJsonValidationErrors('subscription');
        $this->pay($subscription)->assertJsonValidationErrors('method');
        $this->assertSame(PaymentStatus::Pending, Payment::sole()->status);
    }

    public function test_an_unpaid_order_can_be_cancelled_and_then_not_paid(): void
    {
        $subscription = $this->order();

        $this->postJson(route('api.my.subscriptions.cancel', $subscription))->assertOk();
        $this->pay($subscription)->assertJsonValidationErrors('method');

        $this->assertDatabaseCount('payments', 0);
    }

    public function test_a_member_cannot_touch_another_members_order(): void
    {
        $subscription = $this->order();
        $this->actingAs(Member::factory()->create()->user);

        $this->pay($subscription)->assertForbidden();
        $this->transfer($subscription)->assertForbidden();
        $this->postJson(route('api.my.subscriptions.cancel', $subscription))->assertForbidden();

        $this->assertDatabaseCount('payments', 0);
    }

    public function test_only_members_can_buy_or_pay(): void
    {
        $subscription = $this->order();
        $this->actingAs(User::factory()->admin()->create());
        $this->postJson(route('api.my.subscriptions.store'), ['membership_plan_id' => $this->plan->id])->assertForbidden();
        $this->pay($subscription)->assertForbidden();

        $this->app['auth']->forgetGuards();
        $this->postJson(route('api.my.subscriptions.store'), [])->assertUnauthorized();
    }
}
