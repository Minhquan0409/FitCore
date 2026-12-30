<?php

namespace Tests\Feature;

use App\Models\Member;
use App\Models\MembershipPlan;
use App\Models\PtAppointment;
use App\Models\PtSessionRecord;
use App\Models\Trainer;
use App\Models\User;
use App\Services\TrainerAssignmentService;
use Database\Seeders\PlanCatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** Dạy thay: Admin đổi người dạy một buổi; quyền, hoa hồng và thông báo đi theo người dạy. */
class PtSubstituteTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Member $member;

    private Trainer $main;

    private Trainer $stand;

    private int $appointment;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::parse('2026-12-10 08:00:00'));
        $this->seed(PlanCatalogSeeder::class);

        $this->admin = User::factory()->admin()->create();
        $this->member = Member::factory()->create();
        $this->main = Trainer::factory()->create();
        $this->stand = Trainer::factory()->create();
        $this->actingAs($this->admin);
        app(TrainerAssignmentService::class)->assign($this->member, $this->main, $this->admin);
        $this->buy($this->member);
        $this->appointment = $this->book('2026-12-11T09:00')->assertCreated()->json('data.id');
    }

    private function buy(Member $member): void
    {
        $this->actingAs($this->admin);
        $plan = MembershipPlan::where('code', 'PT15')->firstOrFail();
        $id = $this->postJson(route('api.admin.members.subscriptions.store', $member), ['membership_plan_id' => $plan->id])
            ->assertCreated()->json('data.id');
        $payment = $this->postJson(route('api.admin.subscriptions.payments.store', $id), ['method' => 'cash', 'idempotency_key' => 'buy-key-000000-'.$id])
            ->assertCreated()->json('data.id');
        $this->postJson(route('api.admin.payments.confirm', $payment))->assertOk();
    }

    private function book(string $startsAt, ?Member $member = null): TestResponse
    {
        return $this->actingAs($this->admin)->postJson(route('api.staff.pt-appointments.store'), [
            'member_id' => ($member ?? $this->member)->id, 'starts_at' => $startsAt, 'duration_minutes' => 60,
        ]);
    }

    private function substitute(Trainer $trainer, ?User $actor = null, string $reason = 'HLV chính bị ốm'): TestResponse
    {
        return $this->actingAs($actor ?? $this->admin)
            ->postJson(route('api.admin.pt-appointments.substitute', $this->appointment), ['trainer_id' => $trainer->id, 'reason' => $reason]);
    }

    private function listAs(Trainer $trainer): TestResponse
    {
        return $this->actingAs($trainer->user)->getJson(route('api.staff.pt-appointments.index'))->assertOk();
    }

    private function titles(User $user): array
    {
        return $user->notifications()->get()->pluck('data.title')->all();
    }

    public function test_the_substitute_teaches_and_earns_while_the_main_trainer_only_watches(): void
    {
        $this->substitute($this->stand)->assertOk()->assertJsonPath('data.substitute_for', $this->main->user->name);

        $this->listAs($this->stand)
            ->assertJsonPath('data.0.id', $this->appointment)
            ->assertJsonPath('data.0.can_cancel', true)
            ->assertJsonPath('data.0.can_view_member', false);
        $this->listAs($this->main)
            ->assertJsonPath('data.0.trainer_name', $this->stand->user->name)
            ->assertJsonPath('data.0.can_cancel', false);
        $this->assertContains('Bạn được phân dạy thay', $this->titles($this->stand->user));
        $this->assertContains('Buổi PT có người dạy thay', $this->titles($this->main->user));
        $this->assertContains('Đổi huấn luyện viên buổi PT', $this->titles($this->member->user));
        // Dạy thay không mở hồ sơ hội viên.
        $this->actingAs($this->stand->user)->getJson(route('api.staff.members.show', $this->member))->assertForbidden();

        $this->travelTo('2026-12-11 09:30:00');
        $this->actingAs($this->main->user)->postJson(route('api.staff.pt-appointments.complete', $this->appointment))->assertForbidden();
        $this->actingAs($this->stand->user)->postJson(route('api.staff.pt-appointments.complete', $this->appointment))->assertOk();

        $this->assertSame($this->stand->id, PtSessionRecord::sole()->trainer_id);
    }

    public function test_a_reason_is_required_and_only_staff_see_it(): void
    {
        $this->substitute($this->stand, reason: '')->assertJsonValidationErrors('reason');
        $this->substitute($this->stand)->assertOk()->assertJsonPath('data.substitute_reason', 'HLV chính bị ốm');

        $this->listAs($this->stand)->assertJsonPath('data.0.substitute_reason', 'HLV chính bị ốm');
        $this->actingAs($this->member->user)->getJson(route('api.my.pt-appointments'))->assertJsonMissingPath('data.0.substitute_reason');
        $bodies = fn (User $user) => $user->notifications()->get()->pluck('data.body')->implode(' ');
        $this->assertStringContainsString('HLV chính bị ốm', $bodies($this->stand->user));
        $this->assertStringNotContainsString('HLV chính bị ốm', $bodies($this->member->user));

        // Trả buổi về thì không còn lý do dạy thay.
        $this->substitute($this->main)->assertOk()->assertJsonPath('data.substitute_reason', null);
    }

    public function test_only_the_admin_picks_a_free_and_different_trainer(): void
    {
        $this->substitute($this->stand, $this->main->user)->assertForbidden();
        $this->substitute($this->main)->assertJsonValidationErrors('trainer_id');

        $other = Member::factory()->create();
        app(TrainerAssignmentService::class)->assign($other, $this->stand, $this->admin);
        $this->buy($other);
        $this->book('2026-12-11T09:30', $other)->assertCreated();

        $this->substitute($this->stand)->assertJsonValidationErrors(['trainer_id' => 'trùng giờ']);
        $this->assertSame($this->main->id, PtAppointment::findOrFail($this->appointment)->trainer_id);
    }

    public function test_giving_the_session_back_ends_the_substitution(): void
    {
        $this->substitute($this->stand)->assertOk();
        $this->substitute($this->main)->assertOk()->assertJsonPath('data.substitute_for', null);

        $this->assertNull(PtAppointment::findOrFail($this->appointment)->original_trainer_id);
        $this->listAs($this->stand)->assertJsonCount(0, 'data');
        $this->assertContains('Bạn không còn dạy thay', $this->titles($this->stand->user));
    }

    public function test_both_trainers_hear_about_an_absence_and_only_the_main_one_books_the_makeup(): void
    {
        $this->substitute($this->stand)->assertOk();
        $this->actingAs($this->member->user)->postJson(route('api.my.pt-appointments.report-absence', $this->appointment))->assertOk();

        $this->assertContains('Hội viên báo nghỉ', $this->titles($this->main->user));
        $this->assertContains('Hội viên báo nghỉ', $this->titles($this->stand->user));
        $this->listAs($this->main)->assertJsonPath('makeup_count', 1)->assertJsonPath('data.0.can_schedule_makeup', true);
        $this->listAs($this->stand)->assertJsonPath('makeup_count', 0)->assertJsonPath('data.0.can_schedule_makeup', false);
    }

    public function test_the_substitute_is_told_when_the_session_is_cancelled(): void
    {
        $this->substitute($this->stand)->assertOk();
        app(TrainerAssignmentService::class)->assign($this->member, Trainer::factory()->create(), $this->admin);

        $this->assertContains('Buổi dạy thay bị hủy', $this->titles($this->stand->user));
    }
}
