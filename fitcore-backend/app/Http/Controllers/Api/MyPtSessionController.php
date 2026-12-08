<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Api\Concerns\ListsPtSessions;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/** Buổi PT của chính hội viên đang đăng nhập; không nhận ID từ trình duyệt. */
class MyPtSessionController extends Controller
{
    use ListsPtSessions;

    public function __invoke(Request $request): AnonymousResourceCollection
    {
        return $this->ptHistory($request->user()->member ?? abort(404));
    }
}
