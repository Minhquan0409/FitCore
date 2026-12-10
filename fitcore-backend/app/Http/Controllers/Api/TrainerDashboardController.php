<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\TrainerDashboardService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Số liệu của huấn luyện viên đang đăng nhập; không nhận ID từ trình duyệt. */
class TrainerDashboardController extends Controller
{
    public function __invoke(Request $request, TrainerDashboardService $dashboard): JsonResponse
    {
        return response()->json(['data' => $dashboard->summary($request->user()->trainer ?? abort(404))]);
    }
}
