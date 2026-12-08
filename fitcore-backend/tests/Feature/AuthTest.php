<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Giống trình duyệt gọi từ giao diện, để Sanctum bật phiên cookie.
        $this->withHeader('Referer', 'http://localhost:5173/');
        config(['sanctum.stateful' => ['localhost:5173']]);
    }

    private function attempt(string $email, string $password = 'password')
    {
        return $this->postJson(route('api.auth.login'), compact('email', 'password'));
    }

    public function test_user_can_log_in_and_read_own_account(): void
    {
        $user = User::factory()->admin()->create();

        $this->attempt($user->email)
            ->assertOk()
            ->assertJsonPath('data.email', $user->email)
            ->assertJsonPath('data.role.value', 'admin')
            ->assertJsonMissingPath('data.password')
            ->assertJsonMissingPath('data.remember_token');

        $this->assertAuthenticatedAs($user, 'web');
        $this->getJson(route('api.auth.me'))->assertOk()->assertJsonPath('data.id', $user->id);
    }

    public function test_wrong_password_and_unknown_email_get_the_same_error(): void
    {
        $user = User::factory()->create();
        $message = 'Email hoặc mật khẩu không đúng.';

        $this->attempt($user->email, 'sai-mat-khau')->assertJsonValidationErrors(['email' => $message]);
        $this->attempt('khong-co@fitcore.test')->assertJsonValidationErrors(['email' => $message]);
        $this->assertGuest('web');
    }

    public function test_inactive_account_cannot_log_in(): void
    {
        $user = User::factory()->inactive()->create();

        $this->attempt($user->email)->assertJsonValidationErrors(['email' => 'bị khóa']);
        $this->attempt($user->email, 'sai-mat-khau')->assertJsonValidationErrors(['email' => 'không đúng']);
        $this->assertGuest('web');
    }

    public function test_login_is_rate_limited_after_five_failures(): void
    {
        $user = User::factory()->create();

        for ($i = 0; $i < 5; $i++) {
            $this->attempt($user->email, 'sai-mat-khau')->assertUnprocessable();
        }

        $this->attempt($user->email)->assertJsonValidationErrors(['email' => 'quá nhiều lần']);
        $this->assertGuest('web');
    }

    public function test_login_without_frontend_origin_is_refused(): void
    {
        $user = User::factory()->create();
        config(['sanctum.stateful' => ['trang-khac.example']]);

        $this->attempt($user->email)->assertStatus(400);
    }

    public function test_user_can_log_out(): void
    {
        $user = User::factory()->create();
        $this->attempt($user->email)->assertOk();

        $this->postJson(route('api.auth.logout'))->assertOk();

        $this->assertGuest('web');
    }

    public function test_guest_gets_401_even_without_json_header(): void
    {
        $this->getJson(route('api.auth.me'))->assertUnauthorized();
        $this->get('/api/auth/me')->assertUnauthorized()->assertHeader('content-type', 'application/json');
    }

    public function test_deactivated_account_loses_access_with_an_existing_session(): void
    {
        $user = User::factory()->create();
        $this->attempt($user->email)->assertOk();
        $user->forceFill(['status' => 'inactive'])->save();
        // Trình duyệt thật đọc lại tài khoản ở mỗi request; test phải bỏ bản đã nhớ trong guard.
        $this->app['auth']->forgetGuards();

        $this->getJson(route('api.auth.me'))->assertUnauthorized();
        $this->assertGuest('web');
    }
}
