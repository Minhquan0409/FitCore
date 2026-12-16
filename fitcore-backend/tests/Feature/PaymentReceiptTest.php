<?php

namespace Tests\Feature;

use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Models\Payment;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PaymentReceiptTest extends TestCase
{
    use RefreshDatabase;

    private function payment(PaymentStatus $status = PaymentStatus::Paid, array $data = []): Payment
    {
        return Payment::factory()->create([
            'subscription_id' => Subscription::factory()->active(),
            'status' => $status,
            'paid_at' => now(),
            ...$data,
        ]);
    }

    private function receipt(Payment $payment)
    {
        return $this->getJson(route('api.payments.receipt', $payment));
    }

    public function test_admin_and_the_paying_member_get_the_receipt(): void
    {
        $payment = $this->payment(data: ['note' => 'Ghi chú nội bộ']);

        foreach ([User::factory()->admin()->create(), $payment->member->user] as $user) {
            $this->actingAs($user);

            $this->receipt($payment)->assertOk()
                ->assertJsonPath('data.gym', ['name' => 'FITCORE GYM CENTER', 'address' => '87 Lĩnh Nam, Hà Nội', 'phone' => '0967650576'])
                ->assertJsonPath('data.code', $payment->code)
                ->assertJsonPath('data.member.member_code', $payment->member->member_code)
                ->assertJsonPath('data.plan_name', 'Gói 1 tháng')
                ->assertJsonPath('data.start_date', today()->toDateString())
                ->assertJsonPath('data.amount', '500000.00')
                ->assertJsonPath('data.amount_in_words', 'Năm trăm nghìn đồng')
                ->assertJsonPath('data.refunded_at', null)
                ->assertJsonMissingPath('data.note');
        }
    }

    public function test_others_cannot_see_the_receipt(): void
    {
        $payment = $this->payment();

        $this->receipt($payment)->assertUnauthorized();
        $this->actingAs($this->payment()->member->user);
        $this->receipt($payment)->assertForbidden();
        $this->actingAs(User::factory()->trainer()->create());
        $this->receipt($payment)->assertForbidden();
    }

    public function test_only_collected_money_has_a_receipt(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        foreach ([PaymentStatus::Pending, PaymentStatus::Failed, PaymentStatus::Cancelled] as $status) {
            $this->receipt($this->payment($status))->assertNotFound();
        }
    }

    public function test_a_refunded_receipt_says_when_it_was_refunded(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $payment = $this->payment();
        $this->postJson(route('api.admin.payments.refund', $payment), ['reason' => 'Đổi ý'])->assertOk();

        $response = $this->receipt($payment)->assertOk()->assertJsonPath('data.start_date', null);

        $this->assertNotNull($response->json('data.refunded_at'));
        $this->assertStringNotContainsString('Đổi ý', $response->getContent());
    }

    public function test_an_online_receipt_never_mentions_simulation(): void
    {
        $payment = $this->payment(data: ['method' => PaymentMethod::Vnpay, 'reference' => 'VNPAY-GD000001']);
        $this->actingAs($payment->member->user);

        $body = json_encode($this->receipt($payment)->assertOk()->json(), JSON_UNESCAPED_UNICODE);

        $this->assertDoesNotMatchRegularExpression('/mô phỏng|giả lập|simulat|mock/iu', $body);
    }
}
