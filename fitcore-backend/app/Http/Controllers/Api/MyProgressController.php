<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Api\Concerns\ListsProgress;
use App\Http\Controllers\Controller;
use App\Http\Requests\Staff\SaveProgressRecordRequest;
use App\Http\Resources\ProgressRecordResource;
use App\Services\ProgressService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Số đo của chính hội viên đang đăng nhập; không nhận ID từ trình duyệt. Hội viên chỉ xem và thêm
 * số đo mới; sửa hoặc xóa là việc của Admin và huấn luyện viên phụ trách.
 */
class MyProgressController extends Controller
{
    use ListsProgress;

    public function __construct(private ProgressService $progress) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        return $this->progressHistory($request->user()->member ?? abort(404));
    }

    public function store(SaveProgressRecordRequest $request): JsonResponse
    {
        $record = $this->progress->record($request->user()->member ?? abort(404), $request->user(), $request->validated());

        return (new ProgressRecordResource($record->load('recorder')))->response()->setStatusCode(201);
    }
}
