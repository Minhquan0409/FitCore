<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_cannot_update_profile(): void
    {
        $this->putJson(route('api.profile.update'), ['name' => 'An'])->assertUnauthorized();
        $this->putJson(route('api.profile.password'))->assertUnauthorized();
    }

    public function test_user_updates_only_allowed_fields_of_own_account(): void
    {
        $user = User::factory()->create(['email' => 'toi@fitcore.test']);
        $other = User::factory()->create(['name' => 'Người khác']);

        $this->actingAs($user)->putJson(route('api.profile.update'), [
            'id' => $other->id,
            'name' => 'Tên mới',
            'phone' => '0901234567',
            'email' => 'doi@fitcore.test',
            'role' => 'admin',
            'status' => 'inactive',
        ])->assertOk()->assertJsonPath('data.name', 'Tên mới');

        $user->refresh();
        $this->assertSame('toi@fitcore.test', $user->email);
        $this->assertSame('member', $user->role->value);
        $this->assertTrue($user->isActive());
        $this->assertSame('Người khác', $other->refresh()->name);
    }

    public function test_profile_is_validated(): void
    {
        $this->actingAs(User::factory()->create())
            ->putJson(route('api.profile.update'), ['name' => '', 'phone' => 'abc'])
            ->assertJsonValidationErrors(['name', 'phone']);
    }

    public function test_password_change_requires_the_current_password(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->putJson(route('api.profile.password'), [
            'current_password' => 'sai-mat-khau',
            'password' => 'MatKhauMoi1',
            'password_confirmation' => 'MatKhauMoi1',
        ])->assertJsonValidationErrors(['current_password']);

        $this->assertTrue(Hash::check('password', $user->refresh()->password));
    }

    public function test_password_change_revokes_other_sessions(): void
    {
        config(['session.driver' => 'database']);
        $user = User::factory()->create();
        DB::table('sessions')->insert(['id' => 'thiet-bi-khac', 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()]);

        $this->actingAs($user)->putJson(route('api.profile.password'), [
            'current_password' => 'password',
            'password' => 'MatKhauMoi1',
            'password_confirmation' => 'MatKhauMoi1',
        ])->assertOk();

        $this->assertTrue(Hash::check('MatKhauMoi1', $user->refresh()->password));
        $this->assertDatabaseMissing('sessions', ['id' => 'thiet-bi-khac']);
    }
}
