<?php

namespace App\Http\Controllers\Api\Admin;

use App\Enums\AccountStatus;
use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreUserRequest;
use App\Http\Requests\Admin\UpdateUserRequest;
use App\Http\Requests\Admin\UpdateUserStatusRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\AccountService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class UserController extends Controller
{
    private const PER_PAGE = 10;

    public function __construct(private AccountService $accounts) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', User::class);

        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'role' => ['nullable', Rule::enum(Role::class)],
            'status' => ['nullable', Rule::enum(AccountStatus::class)],
        ]);

        $users = User::query()
            ->when($filters['search'] ?? null, fn ($query, string $search) => $query->search($search))
            ->when($filters['role'] ?? null, fn ($query, $role) => $query->where('role', $role))
            ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        return UserResource::collection($users);
    }

    public function store(StoreUserRequest $request): UserResource
    {
        // Resource tự trả 201 cho bản ghi vừa tạo.
        return new UserResource($this->accounts->create($request->validated(), Role::Admin));
    }

    public function update(UpdateUserRequest $request, User $user): UserResource
    {
        return new UserResource($this->accounts->update($user, $request->validated()));
    }

    public function updateStatus(UpdateUserStatusRequest $request, User $user): UserResource
    {
        $status = AccountStatus::from($request->validated('status'));

        return new UserResource($this->accounts->changeStatus($user, $status));
    }
}
