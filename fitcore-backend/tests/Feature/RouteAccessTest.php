<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Http\Middleware\EnsureAccountIsActive;
use App\Http\Middleware\EnsureUserHasRole;
use App\Models\Member;
use App\Models\Trainer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Route as RouteFacade;
use Tests\TestCase;

/**
 * Rà soát phân quyền theo từng route thật của ứng dụng: thêm route mới mà quên khóa vai trò
 * hoặc quên kiểm tra tài khoản đang hoạt động thì test này sẽ báo lỗi.
 */
class RouteAccessTest extends TestCase
{
    use RefreshDatabase;

    /** Route chỉ cần đăng nhập, dành cho mọi vai trò; dữ liệu bị giới hạn ở chính người dùng trong code. */
    private const ANY_ROLE = [
        'api.auth.logout', 'api.auth.me',
        'api.profile.update', 'api.profile.password',
        'api.notifications.index', 'api.notifications.unread-count', 'api.notifications.read-all', 'api.notifications.read',
    ];

    /** Route không cần đăng nhập. */
    private const PUBLIC = [
        'api.meta', 'api.home', 'api.auth.login', 'api.auth.register', 'api.auth.forgot', 'api.auth.reset',
    ];

    /** @return Collection<int, Route> */
    private function apiRoutes(): Collection
    {
        return collect(RouteFacade::getRoutes()->getRoutes())
            ->filter(fn (Route $route) => str_starts_with($route->uri(), 'api/') && ! str_starts_with($route->uri(), 'api/ui/'));
    }

    /** Middleware đã resolve bí danh (role, active) thành tên class. */
    private function middlewareOf(Route $route): array
    {
        return array_map(
            fn ($middleware) => is_string($middleware) ? $middleware : 'closure',
            $this->app['router']->resolveMiddleware($route->gatherMiddleware(), $route->excludedMiddleware()),
        );
    }

    /** @return list<string>|null vai trò được phép, null nếu route không khóa vai trò */
    private function allowedRoles(Route $route): ?array
    {
        foreach ($this->middlewareOf($route) as $middleware) {
            if (str_starts_with($middleware, EnsureUserHasRole::class.':')) {
                return explode(',', substr($middleware, strlen(EnsureUserHasRole::class) + 1));
            }
        }

        return null;
    }

    private function isProtected(Route $route): bool
    {
        return in_array('Illuminate\Auth\Middleware\Authenticate:sanctum', $this->middlewareOf($route), true);
    }

    private function hit(Route $route, ?User $user)
    {
        $uri = '/'.preg_replace('/\{[^}]+\}/', '1', $route->uri());
        $method = collect($route->methods())->first(fn ($method) => ! in_array($method, ['HEAD', 'OPTIONS']));

        $this->app['auth']->forgetGuards();
        $user ? $this->actingAs($user) : $this->app['auth']->guard('sanctum')->forgetUser();

        return $this->json($method, $uri);
    }

    public function test_every_api_route_is_either_public_or_requires_login_and_an_active_account(): void
    {
        $public = [];

        foreach ($this->apiRoutes() as $route) {
            if (! $this->isProtected($route)) {
                $public[] = $route->getName();

                continue;
            }

            // Đăng xuất chỉ cần phiên hợp lệ để tài khoản đã khóa vẫn thoát được.
            if ($route->getName() !== 'api.auth.logout') {
                $this->assertContains(EnsureAccountIsActive::class, $this->middlewareOf($route), "{$route->getName()} thiếu kiểm tra tài khoản hoạt động.");
            }
        }

        sort($public);
        $expected = self::PUBLIC;
        sort($expected);
        $this->assertSame($expected, $public, 'Có route công khai ngoài danh sách đã duyệt.');
    }

    public function test_every_protected_route_has_a_role_guard_unless_it_is_explicitly_for_any_role(): void
    {
        foreach ($this->apiRoutes()->filter(fn (Route $route) => $this->isProtected($route)) as $route) {
            if (in_array($route->getName(), self::ANY_ROLE, true)) {
                $this->assertNull($this->allowedRoles($route), "{$route->getName()} nằm trong danh sách mọi vai trò nhưng lại khóa vai trò.");

                continue;
            }

            $this->assertNotNull($this->allowedRoles($route), "{$route->getName()} chưa khóa theo vai trò.");
        }
    }

    public function test_guests_get_401_everywhere_that_needs_login(): void
    {
        foreach ($this->apiRoutes()->filter(fn (Route $route) => $this->isProtected($route)) as $route) {
            $this->hit($route, null)->assertUnauthorized("{$route->getName()} cho khách truy cập.");
        }
    }

    public function test_roles_outside_the_guard_get_403_on_every_route(): void
    {
        $users = [
            Role::Admin->value => User::factory()->admin()->create(),
            Role::Trainer->value => Trainer::factory()->create()->user,
            Role::Member->value => Member::factory()->create()->user,
        ];
        $checked = 0;

        foreach ($this->apiRoutes()->filter(fn (Route $route) => $this->isProtected($route)) as $route) {
            $allowed = $this->allowedRoles($route);

            if ($allowed === null) {
                continue;
            }

            foreach ($users as $role => $user) {
                if (! in_array($role, $allowed, true)) {
                    $this->hit($route, $user)->assertForbidden("{$route->getName()} cho vai trò {$role} truy cập.");
                    $checked++;
                }
            }
        }

        $this->assertGreaterThan(100, $checked);
    }
}
