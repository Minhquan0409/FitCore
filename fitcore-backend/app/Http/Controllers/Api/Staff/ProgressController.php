<?php

namespace App\Http\Controllers\Api\Staff;

use App\Http\Controllers\Api\Concerns\ListsProgress;
use App\Http\Controllers\Controller;
use App\Http\Requests\Staff\SaveProgressRecordRequest;
use App\Http\Resources\ProgressRecordResource;
use App\Models\Member;
use App\Models\ProgressRecord;
use App\Services\ProgressService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class ProgressController extends Controller
{
    use ListsProgress;

    public function __construct(private ProgressService $progress) {}

    public function index(Member $member): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', [ProgressRecord::class, $member]);

        return $this->progressHistory($member);
    }

    public function store(SaveProgressRecordRequest $request, Member $member): JsonResponse
    {
        $record = $this->progress->record($member, $request->user(), $request->validated());

        return (new ProgressRecordResource($record->load('recorder')))->response()->setStatusCode(201);
    }

    public function update(SaveProgressRecordRequest $request, ProgressRecord $progressRecord): ProgressRecordResource
    {
        $record = $this->progress->update($progressRecord, $request->user(), $request->validated());

        return new ProgressRecordResource($record->load('recorder'));
    }

    public function destroy(Request $request, ProgressRecord $progressRecord): Response
    {
        Gate::authorize('delete', $progressRecord);

        $this->progress->delete($progressRecord, $request->user());

        return response()->noContent();
    }
}
