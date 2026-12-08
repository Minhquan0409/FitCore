<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Member;
use App\Models\Trainer;
use App\Models\TrainerAssignment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class MemberManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->admin()->create());
    }

    private function payload(array $overrides = []): array
    {
        return $overrides + [
            'name' => 'Nguyễn Hội Viên',
            'email' => 'hv@fitcore.test',
            'phone' => '0901234567',
            'password' => 'MatKhauMoi1',
            'password_confirmation' => 'MatKhauMoi1',
            'gender' => 'female',
            'date_of_birth' => '2000-05-20',
            'address' => '12 Lê Lợi',
        ];
    }

    public function test_creating_a_member_creates_the_account_and_profile_together(): void
    {
        $response = $this->postJson(route('api.admin.members.store'), $this->payload(['role' => 'admin', 'member_code' => 'TU-CHON']))
            ->assertCreated()
            ->assertJsonPath('data.gender.value', 'female')
            ->assertJsonPath('data.joined_at', today()->toDateString())
            ->assertJsonPath('data.trainer', null);

        $member = Member::findOrFail($response->json('data.id'));
        $this->assertSame(sprintf('HV%06d', $member->id), $member->member_code);
        $this->assertSame(Role::Member, $member->user->role);
        $this->assertTrue(Hash::check('MatKhauMoi1', $member->user->password));
    }

    public function test_invalid_data_creates_nothing(): void
    {
        User::factory()->create(['email' => 'hv@fitcore.test']);

        $this->postJson(route('api.admin.members.store'), $this->payload([
            'date_of_birth' => today()->addDay()->toDateString(),
            'joined_at' => today()->addDay()->toDateString(),
            'gender' => 'khong-ro',
            'password_confirmation' => 'khac',
        ]))->assertJsonValidationErrors(['email', 'date_of_birth', 'joined_at', 'gender', 'password']);

        $this->assertDatabaseCount('members', 0);
        $this->assertDatabaseCount('users', 2);
    }

    public function test_update_changes_account_and_profile_and_keeps_blank_password(): void
    {
        $member = Member::factory()->create(['joined_at' => '2025-01-10']);
        $code = $member->member_code;

        $this->putJson(route('api.admin.members.update', $member), [
            'name' => 'Tên mới', 'email' => $member->user->email, 'phone' => null,
            'address' => 'Địa chỉ mới', 'gender' => null, 'joined_at' => null, 'member_code' => 'DOI-MA',
        ])->assertOk()->assertJsonPath('data.name', 'Tên mới')->assertJsonPath('data.gender', null);

        $member->refresh();
        $this->assertSame('Địa chỉ mới', $member->address);
        $this->assertSame($code, $member->member_code);
        $this->assertSame('2025-01-10', $member->joined_at->toDateString());
        $this->assertTrue(Hash::check('password', $member->user->password));
    }

    public function test_list_can_be_searched_and_filtered(): void
    {
        Member::factory()->count(11)->create();
        $special = Member::factory()->create(['member_code' => 'HVTIM001']);
        $locked = Member::factory()->for(User::factory()->inactive()->create(['name' => 'Trần Bị Khóa']))->create();
        $trainer = Trainer::factory()->create();
        TrainerAssignment::create(['trainer_id' => $trainer->id, 'member_id' => $special->id, 'assigned_by' => auth()->id(), 'started_at' => now()]);

        $list = fn (array $query = []) => $this->getJson(route('api.admin.members.index', $query))->assertOk();

        $list()->assertJsonCount(10, 'data')->assertJsonPath('meta.total', 13);
        $list(['search' => 'HVTIM'])->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.trainer.id', $trainer->id);
        $list(['search' => 'Bị Khóa'])->assertJsonPath('data.0.id', $locked->id);
        $list(['search' => '%'])->assertJsonPath('meta.total', 0);
        $list(['status' => 'inactive'])->assertJsonPath('meta.total', 1);
        $list(['trainer' => $trainer->id])->assertJsonPath('meta.total', 1);
        $list(['trainer' => 'none'])->assertJsonPath('meta.total', 12);
        $this->getJson(route('api.admin.members.index', ['trainer' => 'abc']))->assertJsonValidationErrors(['trainer']);
    }

    public function test_unknown_member_returns_404(): void
    {
        $this->getJson(route('api.admin.members.show', 999999))->assertNotFound();
    }

    public function test_deactivating_a_member_ends_the_assignment_but_keeps_history(): void
    {
        $member = Member::factory()->create();
        $assignment = TrainerAssignment::create(['trainer_id' => Trainer::factory()->create()->id, 'member_id' => $member->id, 'assigned_by' => auth()->id(), 'started_at' => now()]);

        $this->patchJson(route('api.admin.users.status', $member->user), ['status' => 'inactive'])->assertOk();

        $this->assertNotNull($assignment->refresh()->ended_at);
        $this->assertDatabaseCount('trainer_assignments', 1);
    }
}
