<?php

namespace Tests\Feature;

use App\Enums\AccountStatus;
use App\Enums\Role;
use App\Models\Member;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Giống trình duyệt gọi từ giao diện, để Sanctum bật phiên cookie.
        $this->withHeader('Referer', 'http://localhost:5173/');
        config(['sanctum.stateful' => ['localhost:5173']]);
    }

    private function register(array $overrides = [])
    {
        return $this->postJson(route('api.auth.register'), [
            'name' => 'Trần Văn Mới',
            'email' => 'moi@fitcore.test',
            'phone' => '0901234567',
            'password' => 'MatKhau123',
            'password_confirmation' => 'MatKhau123',
            ...$overrides,
        ]);
    }

    public function test_guest_can_register_as_member_and_is_signed_in(): void
    {
        $this->register()
            ->assertCreated()
            ->assertJsonPath('data.email', 'moi@fitcore.test')
            ->assertJsonPath('data.role.value', 'member')
            ->assertJsonMissingPath('data.password');

        $user = User::query()->where('email', 'moi@fitcore.test')->sole();

        $this->assertSame(AccountStatus::Active, $user->status);
        $this->assertTrue(Hash::check('MatKhau123', $user->password));
        $this->assertSame(sprintf('HV%06d', $user->member->id), $user->member->member_code);
        $this->assertTrue($user->member->joined_at->isToday());
        $this->assertAuthenticatedAs($user, 'web');
        $this->getJson(route('api.auth.me'))->assertOk()->assertJsonPath('data.id', $user->id);
    }

    public function test_phone_is_optional(): void
    {
        $this->register(['phone' => ''])->assertCreated()->assertJsonPath('data.phone', null);
    }

    public function test_visitor_cannot_choose_role_status_or_profile_fields(): void
    {
        $this->register([
            'role' => 'admin',
            'status' => 'inactive',
            'member_code' => 'HV999999',
            'joined_at' => '2000-01-01',
        ])->assertCreated();

        $user = User::query()->sole();

        $this->assertSame(Role::Member, $user->role);
        $this->assertSame(AccountStatus::Active, $user->status);
        $this->assertNotSame('HV999999', $user->member->member_code);
        $this->assertTrue($user->member->joined_at->isToday());
    }

    public function test_invalid_input_creates_nothing(): void
    {
        User::factory()->create(['email' => 'moi@fitcore.test']);

        $this->register(['name' => '', 'phone' => 'abc', 'password_confirmation' => 'KhacHan123'])
            ->assertJsonValidationErrors(['name', 'phone', 'password', 'email' => 'đã được sử dụng']);
        $this->register(['email' => 'khac@fitcore.test', 'password' => 'ngan', 'password_confirmation' => 'ngan'])
            ->assertJsonValidationErrors(['password']);

        $this->assertSame(1, User::query()->count());
        $this->assertSame(0, Member::query()->count());
        $this->assertGuest('web');
    }

    public function test_registration_without_frontend_origin_creates_nothing(): void
    {
        config(['sanctum.stateful' => ['trang-khac.example']]);

        $this->register()->assertStatus(400);

        $this->assertSame(0, User::query()->count());
    }

    public function test_registration_is_rate_limited(): void
    {
        for ($i = 0; $i < 10; $i++) {
            $this->register(['name' => ''])->assertUnprocessable();
        }

        $this->register()->assertTooManyRequests();
        $this->assertSame(0, User::query()->count());
    }
}
