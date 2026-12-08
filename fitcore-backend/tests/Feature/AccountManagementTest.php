<?php

namespace Tests\Feature;

use App\Enums\AccountStatus;
use App\Models\ClassSession;
use App\Models\Member;
use App\Models\Trainer;
use App\Models\TrainerAssignment;
use App\Models\User;
use App\Services\AccountService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AccountManagementTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->admin()->create(['name' => 'Quản trị gốc', 'email' => 'goc@fitcore.test']);
    }

    private function newAccount(array $overrides = []): array
    {
        return $overrides + [
            'name' => 'Quản trị mới',
            'email' => 'moi@fitcore.test',
            'password' => 'MatKhauMoi1',
            'password_confirmation' => 'MatKhauMoi1',
        ];
    }

    public static function nonAdminRoles(): array
    {
        return ['trainer' => ['trainer'], 'member' => ['member']];
    }

    #[DataProvider('nonAdminRoles')]
    public function test_non_admin_roles_are_forbidden(string $role): void
    {
        $user = User::factory()->create(['role' => $role]);
        $this->actingAs($user);

        $this->getJson(route('api.admin.users.index'))->assertForbidden();
        $this->postJson(route('api.admin.users.store'), $this->newAccount())->assertForbidden();
        $this->putJson(route('api.admin.users.update', $this->admin), ['name' => 'Đổi'])->assertForbidden();
        $this->patchJson(route('api.admin.users.status', $this->admin), ['status' => 'inactive'])->assertForbidden();
        // Không để lộ bản ghi nào tồn tại.
        $this->putJson(route('api.admin.users.update', 999999), [])->assertForbidden();

        $this->assertDatabaseMissing('users', ['email' => 'moi@fitcore.test']);
        $this->assertTrue($this->admin->refresh()->isActive());
    }

    public function test_guest_gets_401(): void
    {
        $this->getJson(route('api.admin.users.index'))->assertUnauthorized();
    }

    public function test_list_can_be_searched_filtered_and_paginated(): void
    {
        User::factory()->count(12)->create();
        // Từ khóa không trùng được với tên, email ngẫu nhiên của Faker (vi_VN).
        User::factory()->trainer()->create(['name' => 'Huấn luyện Qwerty']);
        User::factory()->inactive()->create(['email' => 'khoa@fitcore.test']);
        $this->actingAs($this->admin);

        $this->getJson(route('api.admin.users.index'))
            ->assertOk()->assertJsonCount(10, 'data')->assertJsonPath('meta.total', 15);
        $this->getJson(route('api.admin.users.index', ['search' => 'Qwerty']))->assertJsonPath('meta.total', 1);
        $this->getJson(route('api.admin.users.index', ['role' => 'trainer']))->assertJsonPath('meta.total', 1);
        $this->getJson(route('api.admin.users.index', ['status' => 'inactive']))->assertJsonPath('data.0.email', 'khoa@fitcore.test');
        // Ký tự đại diện của LIKE được hiểu là chữ thường.
        $this->getJson(route('api.admin.users.index', ['search' => '%']))->assertJsonPath('meta.total', 0);
        $this->getJson(route('api.admin.users.index', ['role' => 'sieu-nhan']))->assertJsonValidationErrors(['role']);
    }

    public function test_admin_creates_another_admin_and_cannot_choose_the_role(): void
    {
        $this->actingAs($this->admin)
            ->postJson(route('api.admin.users.store'), $this->newAccount(['role' => 'member', 'status' => 'inactive']))
            ->assertCreated()
            ->assertJsonPath('data.role.value', 'admin')
            ->assertJsonPath('data.status.value', 'active');

        $this->assertTrue(Hash::check('MatKhauMoi1', User::where('email', 'moi@fitcore.test')->value('password')));
    }

    public function test_duplicate_email_and_weak_password_are_rejected(): void
    {
        $this->actingAs($this->admin)
            ->postJson(route('api.admin.users.store'), $this->newAccount([
                'email' => 'goc@fitcore.test', 'password' => '123', 'password_confirmation' => '123',
            ]))
            ->assertJsonValidationErrors(['email' => 'đã được sử dụng', 'password']);
    }

    public function test_admin_updates_an_account_but_not_its_role(): void
    {
        $member = User::factory()->create();

        $this->actingAs($this->admin)->putJson(route('api.admin.users.update', $member), [
            'name' => 'Tên mới', 'email' => $member->email, 'role' => 'admin',
        ])->assertOk();

        $this->assertSame('Tên mới', $member->refresh()->name);
        $this->assertSame('member', $member->role->value);
        $this->assertTrue(Hash::check('password', $member->password));
    }

    public function test_admin_cannot_change_own_password_here(): void
    {
        $this->actingAs($this->admin)->putJson(route('api.admin.users.update', $this->admin), [
            'name' => 'Quản trị gốc', 'email' => 'goc@fitcore.test',
            'password' => 'MatKhauMoi1', 'password_confirmation' => 'MatKhauMoi1',
        ])->assertJsonValidationErrors(['password']);
    }

    public function test_deactivating_revokes_sessions_and_can_be_undone(): void
    {
        config(['session.driver' => 'database']);
        $member = User::factory()->create();
        DB::table('sessions')->insert(['id' => 'phien-1', 'user_id' => $member->id, 'payload' => '', 'last_activity' => time()]);
        $this->actingAs($this->admin);

        $this->patchJson(route('api.admin.users.status', $member), ['status' => 'inactive'])
            ->assertOk()->assertJsonPath('data.status.value', 'inactive');
        $this->assertDatabaseMissing('sessions', ['id' => 'phien-1']);

        $this->patchJson(route('api.admin.users.status', $member), ['status' => 'active'])
            ->assertOk()->assertJsonPath('data.status.value', 'active');
    }

    public function test_admin_cannot_deactivate_themselves(): void
    {
        $this->actingAs($this->admin)
            ->patchJson(route('api.admin.users.status', $this->admin), ['status' => 'inactive'])
            ->assertForbidden();
    }

    public function test_last_active_admin_cannot_be_deactivated(): void
    {
        $this->expectException(ValidationException::class);

        app(AccountService::class)->changeStatus($this->admin, AccountStatus::Inactive);
    }

    public function test_trainer_with_assigned_members_cannot_be_deactivated(): void
    {
        $trainer = Trainer::factory()->create();
        $assignment = TrainerAssignment::create([
            'trainer_id' => $trainer->id,
            'member_id' => Member::factory()->create()->id,
            'assigned_by' => $this->admin->id,
            'started_at' => now(),
        ]);
        $this->actingAs($this->admin);

        $this->patchJson(route('api.admin.users.status', $trainer->user), ['status' => 'inactive'])
            ->assertJsonValidationErrors(['status' => 'còn hội viên']);

        $assignment->update(['ended_at' => now()]);

        $this->patchJson(route('api.admin.users.status', $trainer->user), ['status' => 'inactive'])->assertOk();
    }

    public function test_trainer_with_upcoming_classes_cannot_be_deactivated(): void
    {
        $session = ClassSession::factory()->create();

        $this->actingAs($this->admin)
            ->patchJson(route('api.admin.users.status', $session->trainer->user), ['status' => 'inactive'])
            ->assertJsonValidationErrors(['status' => 'buổi học']);
    }

    public function test_unknown_account_returns_404_for_admin(): void
    {
        $this->actingAs($this->admin)
            ->patchJson(route('api.admin.users.status', 999999), ['status' => 'inactive'])
            ->assertNotFound();
    }
}
