<?php

namespace Tests\Feature;

use App\Models\MembershipPlan;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MembershipPlanTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->admin()->create());
    }

    public function test_create_and_update_without_touching_past_subscriptions(): void
    {
        $id = $this->postJson(route('api.admin.plans.store'), [
            'name' => 'Gói 6 tháng', 'category' => 'gym', 'duration_days' => 180, 'price' => '2500000.50',
            'benefits' => "Phòng tập\nXông hơi", 'status' => 'inactive',
        ])->assertCreated()
            ->assertJsonPath('data.price', '2500000.50')
            ->assertJsonPath('data.status.value', 'active')
            ->json('data.id');

        $subscription = Subscription::factory()->create(['membership_plan_id' => $id, 'price' => 2500000.50]);

        $this->putJson(route('api.admin.plans.update', $id), ['name' => 'Gói 6 tháng', 'category' => 'gym', 'duration_days' => 200, 'price' => 2700000])
            ->assertOk()->assertJsonPath('data.price', '2700000.00')->assertJsonPath('data.duration_days', 200);

        $this->assertSame('2500000.50', $subscription->refresh()->price);
    }

    public function test_invalid_values_are_rejected(): void
    {
        MembershipPlan::factory()->create(['name' => 'Trùng tên']);

        $this->postJson(route('api.admin.plans.store'), ['name' => 'Trùng tên', 'category' => 'gym', 'duration_days' => 0, 'price' => -1])
            ->assertJsonValidationErrors(['name', 'duration_days', 'price']);
        $this->postJson(route('api.admin.plans.store'), ['name' => 'Lẻ', 'category' => 'gym', 'duration_days' => 30, 'price' => '10.999'])
            ->assertJsonValidationErrors(['price']);
        $this->postJson(route('api.admin.plans.store'), ['name' => 'Lớn', 'category' => 'gym', 'duration_days' => 4000, 'price' => 10000000000])
            ->assertJsonValidationErrors(['price', 'duration_days']);

        $this->assertDatabaseCount('membership_plans', 1);
    }

    public function test_status_can_be_toggled_and_filtered(): void
    {
        $plan = MembershipPlan::factory()->create(['name' => 'Gói tìm được']);
        MembershipPlan::factory()->create();

        $this->patchJson(route('api.admin.plans.status', $plan), ['status' => 'inactive'])
            ->assertOk()->assertJsonPath('data.status.value', 'inactive');
        $this->getJson(route('api.admin.plans.index', ['status' => 'inactive']))->assertJsonPath('meta.total', 1);
        $this->getJson(route('api.admin.plans.index', ['search' => 'tìm được']))->assertJsonPath('meta.total', 1);
        $this->patchJson(route('api.admin.plans.status', $plan), ['status' => 'xoa'])->assertJsonValidationErrors(['status']);
        $this->patchJson(route('api.admin.plans.status', 999999), ['status' => 'inactive'])->assertNotFound();
    }
}
