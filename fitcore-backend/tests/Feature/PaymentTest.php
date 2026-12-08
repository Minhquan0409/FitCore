<?php

namespace Tests\Feature;

use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\SubscriptionStatus;
use App\Events\MembershipActivated;
use App\Events\PaymentCompleted;
use App\Models\Payment;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Payments\BankTransferPayment;
use App\Services\Payments\CashPayment;
use App\Services\Payments\PaymentFactory;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Testing\TestResponse;
use RuntimeException;
use Tests\TestCase;

class PaymentTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Subscription $subscription;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->admin()->create();
        $this->subscription = Subscription::factory()->create();
        $this->actingAs($this->admin);
    }

    private function record(array $data = [], ?Subscription $subscription = null): TestResponse
    {
        return $this->postJson(route('api.admin.subscriptions.payments.store', $subscription ?? $this->subscription), [
            'method' => 'cash',
            'idempotency_key' => 'first-request-key-001',
            ...$data,
        ]);
    }

    private function confirm(int $payment): TestResponse
    {
        return $this->postJson(route('api.admin.payments.confirm', $payment));
    }

    public function test_the_factory_picks_a_strategy_for_every_method(): void
    {
        $factory = new PaymentFactory;

        $this->assertInstanceOf(CashPayment::class, $factory->make(PaymentMethod::Cash));
        $this->assertInstanceOf(BankTransferPayment::class, $factory->make(PaymentMethod::BankTransfer));
    }

    public function test_amount_comes_from_the_subscription_not_the_browser(): void
    {
        $this->record(['amount' => 1, 'status' => 'paid'])->assertCreated()
            ->assertJsonPath('data.amount', '500000.00')
            ->assertJsonPath('data.status.value', 'pending');

        $payment = Payment::firstOrFail();
        $this->assertSame(sprintf('GD%06d', $payment->id), $payment->code);
        $this->assertSame(SubscriptionStatus::Pending, $this->subscription->refresh()->status);
    }

    public function test_resending_the_same_request_does_not_create_a_second_payment(): void
    {
        $first = $this->record()->assertCreated()->json('data.id');

        $this->record()->assertOk()->assertJsonPath('data.id', $first);
        $this->record(['idempotency_key' => 'second-request-key-02'])->assertJsonValidationErrors('method');
        $this->record([], Subscription::factory()->create())->assertJsonValidationErrors('method');

        $this->assertDatabaseCount('payments', 1);
    }

    public function test_invalid_payment_input_is_rejected(): void
    {
        $this->record(['method' => 'card'])->assertJsonValidationErrors('method');
        $this->record(['method' => ['cash']])->assertJsonValidationErrors('method');
        $this->record(['idempotency_key' => 'short'])->assertJsonValidationErrors('idempotency_key');
        $this->record(['method' => 'bank_transfer'])->assertJsonValidationErrors('reference');
        $this->assertDatabaseCount('payments', 0);
    }

    public function test_confirming_marks_paid_activates_and_raises_events(): void
    {
        Event::fake([PaymentCompleted::class, MembershipActivated::class]);
        $id = $this->record()->json('data.id');

        $this->confirm($id)->assertOk()
            ->assertJsonPath('data.status.value', 'paid')
            ->assertJsonPath('data.confirmed_by', $this->admin->name);

        $this->assertNotNull(Payment::findOrFail($id)->paid_at);
        $this->assertTrue($this->subscription->refresh()->isActiveOn());
        Event::assertDispatchedTimes(PaymentCompleted::class, 1);
        Event::assertDispatchedTimes(MembershipActivated::class, 1);
    }

    public function test_confirming_twice_is_refused_and_changes_nothing(): void
    {
        $id = $this->record()->json('data.id');
        $this->confirm($id)->assertOk();
        $end = $this->subscription->refresh()->end_date;
        Event::fake([PaymentCompleted::class, MembershipActivated::class]);

        $this->travel(3)->days();
        $this->confirm($id)->assertJsonValidationErrors('payment');

        $this->assertEquals($end, $this->subscription->refresh()->end_date);
        Event::assertNothingDispatched();
    }

    public function test_a_failure_during_activation_rolls_back_the_payment(): void
    {
        $id = $this->record()->json('data.id');
        Subscription::updating(fn () => throw new RuntimeException('Lỗi giả lập khi kích hoạt'));
        Event::fake([PaymentCompleted::class]);

        $this->confirm($id)->assertServerError();

        $this->assertSame(PaymentStatus::Pending, Payment::findOrFail($id)->status);
        $this->assertNull(Payment::findOrFail($id)->paid_at);
        $this->assertSame(SubscriptionStatus::Pending, $this->subscription->refresh()->status);
        Event::assertNotDispatched(PaymentCompleted::class);
    }

    public function test_closed_payments_cannot_change_again_and_can_be_replaced(): void
    {
        $id = $this->record()->json('data.id');
        $close = route('api.admin.payments.close', $id);

        $this->postJson($close, ['status' => 'paid'])->assertJsonValidationErrors('status');
        $this->postJson($close, ['status' => 'failed', 'note' => 'Không nhận được tiền'])->assertOk()
            ->assertJsonPath('data.status.value', 'failed');
        $this->postJson($close, ['status' => 'cancelled'])->assertJsonValidationErrors('status');
        $this->confirm($id)->assertJsonValidationErrors('payment');

        $this->record(['idempotency_key' => 'replacement-request-1'])->assertCreated();
        $this->assertSame(SubscriptionStatus::Pending, $this->subscription->refresh()->status);
    }

    public function test_a_paid_payment_cannot_be_closed(): void
    {
        $id = $this->record()->json('data.id');
        $this->confirm($id);

        $this->postJson(route('api.admin.payments.close', $id), ['status' => 'cancelled'])->assertJsonValidationErrors('status');
        $this->assertSame(PaymentStatus::Paid, Payment::findOrFail($id)->status);
    }

    public function test_cannot_pay_for_a_subscription_that_is_not_pending(): void
    {
        $this->record([], Subscription::factory()->active()->create())->assertJsonValidationErrors('method');
    }

    public function test_cannot_confirm_for_an_inactive_member(): void
    {
        $id = $this->record()->json('data.id');
        $this->subscription->member->user->forceFill(['status' => 'inactive'])->save();

        $this->confirm($id)->assertJsonValidationErrors('payment');
        $this->assertSame(PaymentStatus::Pending, Payment::findOrFail($id)->status);
    }

    public function test_a_bank_reference_is_confirmed_only_once(): void
    {
        $bank = ['method' => 'bank_transfer', 'reference' => 'FT123456'];
        $first = $this->record($bank)->assertCreated()->json('data.id');
        $second = $this->record([...$bank, 'idempotency_key' => 'second-member-key-01'], Subscription::factory()->create())
            ->assertCreated()->json('data.id');

        $this->confirm($first)->assertOk();
        $this->confirm($second)->assertJsonValidationErrors('payment');
        $this->record([...$bank, 'idempotency_key' => 'third-member-key-001'], Subscription::factory()->create())
            ->assertJsonValidationErrors('reference');

        // Database cũng chặn, phòng khi hai yêu cầu vượt qua kiểm tra cùng lúc.
        $this->expectException(UniqueConstraintViolationException::class);
        Payment::findOrFail($second)->forceFill(['status' => PaymentStatus::Paid])->save();
    }

    public function test_history_can_be_searched_and_filtered(): void
    {
        $this->record()->assertCreated();
        $other = $this->record(
            ['method' => 'bank_transfer', 'reference' => 'FT999', 'idempotency_key' => 'other-request-key-01'],
            Subscription::factory()->create(),
        )->json('data.id');

        $this->getJson(route('api.admin.payments.index'))->assertOk()->assertJsonCount(2, 'data');
        $this->getJson(route('api.admin.payments.index', ['method' => 'bank_transfer']))->assertJsonPath('data.0.id', $other)->assertJsonCount(1, 'data');
        $this->getJson(route('api.admin.payments.index', ['search' => 'FT999']))->assertJsonCount(1, 'data');
        $this->getJson(route('api.admin.payments.index', ['search' => $this->subscription->member->member_code]))->assertJsonCount(1, 'data');
        $this->getJson(route('api.admin.payments.index', ['status' => 'paid']))->assertJsonCount(0, 'data');
        $this->getJson(route('api.admin.payments.index', ['status' => 'xyz']))->assertJsonValidationErrors('status');
    }
}
