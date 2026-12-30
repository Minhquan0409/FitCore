<?php

namespace App\Http\Controllers\Api\Admin;

use App\Enums\ClassSessionStatus;
use App\Http\Controllers\Api\Concerns\QueriesClassSessions;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SaveClassSessionRequest;
use App\Http\Resources\ClassSessionResource;
use App\Models\ClassSession;
use App\Services\ClassSessionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class ClassSessionController extends Controller
{
    use QueriesClassSessions;

    public function __construct(private ClassSessionService $sessions) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', ClassSession::class);

        $filters = $request->validate([
            ...$this->rangeRules(),
            'gym_class_id' => ['nullable', 'integer', 'min:1'],
            'trainer_id' => ['nullable', 'integer', 'min:1'],
            'status' => ['nullable', Rule::enum(ClassSessionStatus::class)],
        ]);

        $query = $this->sessionQuery()
            ->when($filters['gym_class_id'] ?? null, fn ($query, $id) => $query->where('gym_class_id', $id))
            ->when($filters['trainer_id'] ?? null, fn ($query, $id) => $query->where('trainer_id', $id))
            ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('status', $status));

        return ClassSessionResource::collection($this->inRange($query, $filters)->orderBy('starts_at')->paginate(10)->withQueryString());
    }

    public function store(SaveClassSessionRequest $request): JsonResponse
    {
        $session = $this->sessions->create($request->schedule(), $request->user());

        return (new ClassSessionResource($this->fresh($session)))->response()->setStatusCode(201);
    }

    public function update(SaveClassSessionRequest $request, ClassSession $session): ClassSessionResource
    {
        $session = $this->sessions->update($session, $request->schedule(), $request->user());

        return new ClassSessionResource($this->fresh($session));
    }

    public function cancel(Request $request, ClassSession $session): ClassSessionResource
    {
        Gate::authorize('update', $session);

        $data = $request->validate(['reason' => ['required', 'string', 'max:255']], attributes: ['reason' => 'lý do']);

        return new ClassSessionResource($this->fresh($this->sessions->cancel($session, $data['reason'], $request->user())));
    }

    public function markPay(Request $request, ClassSession $session): ClassSessionResource
    {
        Gate::authorize('update', $session);

        $data = $request->validate([
            'trainer_late' => ['required', 'boolean'],
            'pay_excluded_reason' => ['nullable', 'string', 'max:255'],
        ], attributes: ['trainer_late' => 'đến muộn', 'pay_excluded_reason' => 'lý do không tính lương']);

        $session = $this->sessions->markPay($session, [
            'trainer_late' => (bool) $data['trainer_late'],
            'pay_excluded_reason' => $data['pay_excluded_reason'] ?? null,
        ], $request->user());

        return new ClassSessionResource($this->fresh($session));
    }

    private function fresh(ClassSession $session): ClassSession
    {
        return $this->sessionQuery()->findOrFail($session->id);
    }
}
