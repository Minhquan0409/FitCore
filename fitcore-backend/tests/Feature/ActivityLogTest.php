<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\ClassSession;
use App\Models\Member;
use App\Models\MembershipPlan;
use App\Models\ProgressRecord;
use App\Models\Subscription;
use App\Models\Trainer;
use App\Models\TrainerAssignment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class ActivityLogTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::parse('2026-12-10 10:00:00'));
        $this->admin = User::factory()->admin()->create(['name' => 'Quản Trị']);
        $this->actingAs($this->admin);
    }

    private function memberData(array $overrides = []): array
    {
        return [
            'name' => 'Nguyễn Văn An',
            'email' => 'an@fitcore.test',
            'phone' => '0901234567',
            'password' => 'matkhau123',
            'password_confirmation' => 'matkhau123',
            ...$overrides,
        ];
    }

    private function sole(string $action): ActivityLog
    {
        return ActivityLog::where('action', $action)->sole();
    }

    private function assertNoSecrets(): void
    {
        foreach (ActivityLog::all() as $log) {
            $json = json_encode($log->changes);
            $this->assertStringNotContainsString('matkhau', $json);
            $this->assertStringNotContainsString('$2y$', $json);
            $this->assertStringNotContainsString('password', $json);
        }
    }

    // ----- Ghi nhật ký -----

    public function test_creating_and_editing_a_member_records_only_what_changed(): void
    {
        $id = $this->postJson(route('api.admin.members.store'), $this->memberData())->assertCreated()->json('data.id');

        $created = $this->sole('user.created');
        $this->assertSame($this->admin->id, $created->user_id);
        $this->assertSame('member', $created->changes['after']['role']);
        $this->assertSame('127.0.0.1', $created->ip_address);

        $this->putJson(route('api.admin.members.update', $id), $this->memberData([
            'phone' => '0907654321', 'address' => '12 Lĩnh Nam', 'password' => 'matkhau456', 'password_confirmation' => 'matkhau456',
        ]))->assertOk();

        $this->assertSame(['before' => ['phone' => '0901234567'], 'after' => ['phone' => '0907654321']], $this->sole('user.updated')->changes);
        // Địa chỉ là dữ liệu nhạy cảm: chỉ biết là đã đổi.
        $this->assertSame(['address' => '(đã thay đổi)'], $this->sole('member.updated')->changes['after']);
        $this->assertStringNotContainsString('Lĩnh Nam', json_encode(ActivityLog::all()->pluck('changes'), JSON_UNESCAPED_UNICODE));
        $this->assertNull($this->sole('user.password_changed')->changes);
        $this->assertNoSecrets();
    }

    public function test_saving_without_changes_records_nothing(): void
    {
        $data = $this->memberData(['joined_at' => '2026-12-01']);
        $id = $this->postJson(route('api.admin.members.store'), $data)->assertCreated()->json('data.id');
        $before = ActivityLog::count();

        $this->putJson(route('api.admin.members.update', $id), [...$data, 'password' => null, 'password_confirmation' => null])->assertOk();

        $this->assertSame($before, ActivityLog::count());
    }

    public function test_a_failed_operation_records_nothing(): void
    {
        // Huấn luyện viên còn hội viên phụ trách thì không khóa được.
        $assignment = TrainerAssignment::create([
            'trainer_id' => Trainer::factory()->create()->id, 'member_id' => Member::factory()->create()->id,
            'assigned_by' => $this->admin->id, 'started_at' => now(),
        ]);

        $this->patchJson(route('api.admin.users.status', $assignment->trainer->user), ['status' => 'inactive'])->assertUnprocessable();

        $this->assertDatabaseCount('activity_logs', 0);
    }

    public function test_locking_a_member_also_records_the_ended_assignment(): void
    {
        $member = Member::factory()->create();
        $trainer = Trainer::factory()->create();
        $this->postJson(route('api.admin.members.trainer.assign', $member), ['trainer_id' => $trainer->id])->assertOk();

        $this->patchJson(route('api.admin.users.status', $member->user), ['status' => 'inactive'])->assertOk();

        $this->assertSame(['trainer' => $trainer->user->name], $this->sole('trainer.assigned')->changes['after']);
        $this->assertSame(['status' => 'inactive'], $this->sole('user.deactivated')->changes['after']);
        $this->assertSame($trainer->user->name, $this->sole('trainer.unassigned')->changes['before']['trainer']);
    }

    public function test_changing_the_price_of_a_plan_keeps_the_old_price(): void
    {
        $plan = MembershipPlan::factory()->create(['price' => 500000]);

        $this->putJson(route('api.admin.plans.update', $plan), [
            'code' => $plan->code, 'name' => $plan->name, 'category' => $plan->category->value, 'duration_days' => $plan->duration_days,
            'price' => 600000, 'benefits' => $plan->benefits, 'description' => $plan->description,
        ])->assertOk();

        $log = $this->sole('plan.updated');
        $this->assertSame('500000.00', $log->changes['before']['price']);
        $this->assertSame('600000.00', $log->changes['after']['price']);
    }

    public function test_cancelling_a_subscription_is_recorded_with_the_reason(): void
    {
        $subscription = Subscription::factory()->active()->create();

        $this->postJson(route('api.admin.subscriptions.cancel', $subscription), ['reason' => 'Hội viên chuyển nhà'])->assertOk();

        $this->assertSame('Hội viên chuyển nhà', $this->sole('subscription.cancelled')->changes['reason']);
    }

    // ----- Xem nhật ký -----

    public function test_the_list_shows_readable_rows_newest_first(): void
    {
        $plan = MembershipPlan::factory()->create(['name' => 'Gym 1 tháng', 'price' => 500000]);
        $this->patchJson(route('api.admin.plans.status', $plan), ['status' => 'inactive'])->assertOk();
        $this->travel(1)->minutes();
        $record = ProgressRecord::factory()->create();
        $label = $record->member->member_code.' · '.$record->member->user->name;
        $this->deleteJson(route('api.staff.progress.destroy', $record))->assertSuccessful();

        $response = $this->getJson(route('api.admin.activity-logs.index'))->assertOk();

        $response->assertJsonPath('data.0.action_label', 'Xóa số đo')
            ->assertJsonPath('data.0.subject', $label.' (đã xóa)')
            ->assertJsonPath('data.0.actor.name', 'Quản Trị')
            ->assertJsonPath('data.1.action_label', 'Đổi trạng thái gói tập')
            ->assertJsonPath('data.1.subject', 'Gym 1 tháng')
            ->assertJsonPath('data.1.changes.0', ['label' => 'Trạng thái', 'before' => 'Đang áp dụng', 'after' => 'Ngừng áp dụng'])
            ->assertJsonPath('meta.total', 2)
            ->assertJsonFragment(['value' => 'plan', 'label' => 'Gói tập']);
    }

    public function test_ids_and_times_are_shown_as_names_in_local_time(): void
    {
        $session = ClassSession::factory()->create();
        $trainer = Trainer::factory()->create();
        $values = ['trainer_id' => $session->trainer_id, 'starts_at' => '2026-12-12T02:00:00.000000Z', 'capacity' => 20];
        $session->logs()->create(['user_id' => $this->admin->id, 'action' => 'class_session.updated', 'changes' => [
            'before' => $values,
            'after' => [...$values, 'trainer_id' => $trainer->id, 'starts_at' => '2026-12-12T03:00:00.000000Z'],
        ]]);

        // Trường không đổi (sức chứa) không hiện.
        $this->getJson(route('api.admin.activity-logs.index'))->assertOk()->assertJsonPath('data.0.changes', [
            ['label' => 'Huấn luyện viên', 'before' => $session->trainer->user->name, 'after' => $trainer->user->name],
            ['label' => 'Bắt đầu', 'before' => '12/12/2026 09:00', 'after' => '12/12/2026 10:00'],
        ]);
    }

    public function test_an_old_row_without_new_values_is_not_shown_as_cleared(): void
    {
        ClassSession::factory()->create()->logs()->create([
            'user_id' => $this->admin->id, 'action' => 'class_session.updated', 'changes' => ['before' => ['room' => 'A1']],
        ]);

        $this->getJson(route('api.admin.activity-logs.index'))->assertOk()
            ->assertJsonPath('data.0.changes.0', ['label' => 'Phòng', 'before' => 'A1', 'after' => '(không lưu)']);
    }

    public function test_the_list_filters_by_date_group_and_actor(): void
    {
        $other = User::factory()->admin()->create(['name' => 'Người Khác']);
        $log = fn (string $action, User $user, string $at) => $this->travelTo(Carbon::parse($at), fn () => ActivityLog::create(['user_id' => $user->id, 'action' => $action]));

        $log('user.activated', $this->admin, '2026-12-01 23:59:59');
        $log('payment.confirmed', $this->admin, '2026-12-05 08:00:00');
        $log('payment.refunded', $other, '2026-12-06 08:00:00');

        $ids = fn (array $query) => $this->getJson(route('api.admin.activity-logs.index', $query))->assertOk()->json('data.*.action');

        $this->assertSame(['payment.refunded', 'payment.confirmed'], $ids(['from' => '2026-12-02']));
        $this->assertSame(['user.activated'], $ids(['to' => '2026-12-01']));
        $this->assertSame(['payment.refunded', 'payment.confirmed'], $ids(['group' => 'payment']));
        $this->assertSame(['payment.refunded'], $ids(['search' => 'Người Khác']));
        $this->getJson(route('api.admin.activity-logs.index', ['group' => 'khong-co']))->assertUnprocessable();
    }

    public function test_only_admins_can_read_the_log(): void
    {
        foreach ([Trainer::factory()->create()->user, Member::factory()->create()->user] as $user) {
            $this->actingAs($user)->getJson(route('api.admin.activity-logs.index'))->assertForbidden();
        }
    }
}
