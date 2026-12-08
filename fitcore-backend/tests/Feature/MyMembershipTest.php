<?php

namespace Tests\Feature;

use App\Models\Member;
use App\Models\Payment;
use App\Models\Subscription;
use App\Models\SubscriptionEvent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MyMembershipTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_member_sees_only_their_own_records_without_internal_fields(): void
    {
        $member = Member::factory()->create();
        $mine = Subscription::factory()->active()->create(['member_id' => $member->id]);
        $payment = Payment::factory()->create(['subscription_id' => $mine->id, 'note' => 'Ghi chú nội bộ']);
        SubscriptionEvent::create([
            'subscription_id' => $mine->id, 'action' => 'cancelled', 'reason' => 'Lý do nội bộ',
            'performed_by' => User::factory()->admin()->create()->id,
        ]);
        Payment::factory()->create(); // của hội viên khác
        $this->actingAs($member->user);

        // Tham số trên URL không đổi được chủ sở hữu.
        $this->getJson(route('api.my.payments', ['member' => 999, 'member_id' => 999]))->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $payment->id)
            ->assertJsonMissingPath('data.0.note')
            ->assertJsonMissingPath('data.0.confirmed_by');

        $this->getJson(route('api.my.subscriptions'))->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('summary.active.0.id', $mine->id)
            ->assertJsonMissingPath('data.0.cancellation.reason')
            ->assertJsonMissingPath('data.0.cancellation.by')
            ->assertJsonMissingPath('data.0.can_cancel')
            ->assertJsonMissingPath('data.0.payments.0.note');
    }

    public function test_member_cannot_manage_packages_or_payments(): void
    {
        $payment = Payment::factory()->create();
        $this->actingAs($payment->member->user);

        $this->postJson(route('api.admin.payments.confirm', $payment))->assertForbidden();
        $this->assertSame('pending', $payment->refresh()->status->value);
    }

    public function test_other_roles_and_guests_cannot_use_member_endpoints(): void
    {
        $this->getJson(route('api.my.payments'))->assertUnauthorized();

        foreach ([User::factory()->admin()->create(), User::factory()->create(['role' => 'trainer'])] as $user) {
            $this->actingAs($user);
            $this->getJson(route('api.my.payments'))->assertForbidden();
            $this->getJson(route('api.my.subscriptions'))->assertForbidden();
        }
    }
}
