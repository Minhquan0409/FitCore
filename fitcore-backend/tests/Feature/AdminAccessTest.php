<?php

namespace Tests\Feature;

use App\Models\Member;
use App\Models\MembershipPlan;
use App\Models\Payment;
use App\Models\Trainer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Mọi API quản trị phải đóng với khách, Trainer và Member. */
class AdminAccessTest extends TestCase
{
    use RefreshDatabase;

    private function endpoints(): array
    {
        $member = Member::factory()->create()->id;
        $trainer = Trainer::factory()->create()->id;
        $plan = MembershipPlan::factory()->create()->id;
        $payment = Payment::factory()->create();

        return [
            ['get', route('api.admin.members.subscriptions.index', $member)],
            ['post', route('api.admin.members.subscriptions.store', $member)],
            ['post', route('api.admin.subscriptions.cancel', $payment->subscription_id)],
            ['post', route('api.admin.subscriptions.payments.store', $payment->subscription_id)],
            ['get', route('api.admin.payments.index')],
            ['post', route('api.admin.payments.confirm', $payment)],
            ['post', route('api.admin.payments.close', $payment)],
            ['post', route('api.admin.payments.refund', $payment)],
            ['post', route('api.admin.subscriptions.suspend', $payment->subscription_id)],
            ['post', route('api.admin.subscriptions.resume', $payment->subscription_id)],
            ['get', route('api.admin.plans.options')],
            ['get', route('api.admin.dashboard')],
            ['get', route('api.admin.members.index')],
            ['post', route('api.admin.members.store')],
            ['get', route('api.admin.members.show', $member)],
            ['put', route('api.admin.members.update', $member)],
            ['post', route('api.admin.members.trainer.assign', $member)],
            ['delete', route('api.admin.members.trainer.end', $member)],
            ['get', route('api.admin.trainers.index')],
            ['get', route('api.admin.trainers.options')],
            ['post', route('api.admin.trainers.store')],
            ['get', route('api.admin.trainers.show', $trainer)],
            ['put', route('api.admin.trainers.update', $trainer)],
            ['get', route('api.admin.plans.index')],
            ['post', route('api.admin.plans.store')],
            ['put', route('api.admin.plans.update', $plan)],
            ['patch', route('api.admin.plans.status', $plan)],
            // Bản ghi không tồn tại cũng phải trả 403, không để lộ.
            ['get', route('api.admin.members.show', 999999)],
        ];
    }

    public function test_guests_get_401(): void
    {
        foreach ($this->endpoints() as [$method, $url]) {
            $this->json($method, $url)->assertUnauthorized();
        }
    }

    public static function nonAdminRoles(): array
    {
        return ['trainer' => ['trainer'], 'member' => ['member']];
    }

    #[DataProvider('nonAdminRoles')]
    public function test_non_admin_roles_get_403(string $role): void
    {
        $endpoints = $this->endpoints();
        $this->actingAs(User::factory()->create(['role' => $role]));

        foreach ($endpoints as [$method, $url]) {
            $this->json($method, $url)->assertForbidden();
        }
    }
}
