<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\MemberDashboardService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Số liệu của hội viên đang đăng nhập; không nhận ID từ trình duyệt. */
class MyDashboardController extends Controller
{
    public function __invoke(Request $request, MemberDashboardService $dashboard): JsonResponse
    {
        return response()->json(['data' => $dashboard->summary($request->user()->member ?? abort(404))]);
    }
}
