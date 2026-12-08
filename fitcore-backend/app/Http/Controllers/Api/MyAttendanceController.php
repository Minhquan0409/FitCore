<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\AttendanceResource;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/** Lịch sử điểm danh của chính hội viên đang đăng nhập; không nhận ID từ trình duyệt. */
class MyAttendanceController extends Controller
{
    public function __invoke(Request $request): AnonymousResourceCollection
    {
        $member = $request->user()->member ?? abort(404);

        return AttendanceResource::collection($member->attendances()
            ->orderByDesc('checked_in_at')
            ->orderByDesc('id')
            ->paginate(10)
            ->withQueryString());
    }
}
